<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CourseClassType;
use App\Models\Course;
use App\Models\CourseClass;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use NouTools\Domains\Courses\Actions\ParseNouCourses;
use NouTools\Domains\Courses\Actions\ResolveClassDate;

final class FetchCoursesCommand extends Command
{
    protected $signature = 'course:fetch {term : The term to fetch (e.g. 2025B)}';

    protected $description = 'Fetch course data from NOU website and save to database';

    public function handle(ParseNouCourses $parseNouCourses, ResolveClassDate $resolveClassDate): int
    {
        $term = $this->argument('term');

        if (! is_string($term) || ! preg_match('/^\d{4}[ABC]$/', $term)) {
            $this->error('Invalid term format. Expected format: 2025B (year + A/B/C)');

            return self::FAILURE;
        }

        $this->info("Fetching courses for term: {$term}");

        $totalCourses = 0;
        $totalClasses = 0;

        /** @var array<string, string|null> */
        $htmlCache = [];

        /** @var array<int, list<string>> */
        $datesByClassId = [];

        foreach ($this->sourcesForTerm($term) as $url => $type) {
            // Strip fragment identifiers for actual HTTP fetching
            $fetchUrl = preg_replace('/#.*$/', '', $url) ?? $url;

            $this->info("Fetching {$type->label()} from {$fetchUrl}...");

            if (! isset($htmlCache[$fetchUrl])) {
                $htmlCache[$fetchUrl] = $this->fetchHtml($fetchUrl);
            }

            $html = $htmlCache[$fetchUrl];

            if ($html === null) {
                $this->warn("Failed to fetch {$fetchUrl}, skipping...");

                continue;
            }

            $courses = $parseNouCourses($html, $type);

            foreach ($courses as $courseData) {
                $course = Course::query()
                    ->where('term', $term)
                    ->whereNameMatches($courseData['name'])
                    ->orderBy('id')
                    ->first()
                    ?? Course::query()->create(['name' => $courseData['name'], 'term' => $term]);

                if ($course->is_special_program_only) {
                    $course->update(['is_special_program_only' => false]);
                }

                foreach ($courseData['classes'] as $classData) {
                    $code = $this->normalizeClassCode($classData['code'], $term);
                    $type = $classData['type']->value;

                    $courseClass = CourseClass::query()->firstOrCreate(
                        [
                            'course_id' => $course->id,
                            'code' => $code,
                        ],
                        [
                            'type' => $type,
                            'start_time' => $classData['start_time'],
                            'end_time' => $classData['end_time'],
                            'teacher_name' => $classData['teacher_name'],
                            'link' => $classData['link'],
                            'backup_classroom_url' => $classData['backup_classroom_url'],
                        ],
                    );

                    // Update existing record with latest data
                    $courseClass->update([
                        'start_time' => $classData['start_time'],
                        'end_time' => $classData['end_time'],
                        'teacher_name' => $classData['teacher_name'],
                        'link' => $classData['link'],
                        'backup_classroom_url' => $classData['backup_classroom_url'],
                    ]);

                    foreach ($classData['dates'] as $index => $dateString) {
                        $date = $resolveClassDate($dateString, $term);

                        if ($date !== null) {
                            $dateStr = $date->format('Y-m-d');
                            $datesByClassId[$courseClass->id][] = $dateStr;
                            $sessionNumber = $index + 1;
                            $override = $classData['schedule_time_overrides'][$sessionNumber] ?? null;

                            DB::table('class_schedules')->upsert(
                                [
                                    'class_id' => $courseClass->id,
                                    'date' => $dateStr,
                                    'start_time' => $override['start_time'] ?? null,
                                    'end_time' => $override['end_time'] ?? null,
                                    'created_at' => Date::now(),
                                    'updated_at' => Date::now(),
                                ],
                                ['class_id', 'date'],
                                ['start_time', 'end_time', 'updated_at'],
                            );
                        }
                    }

                    $totalClasses++;
                }

                $totalCourses++;
            }

            $this->info('  Parsed '.count($courses).' courses');
        }

        $removedDates = $this->removeVanishedDates($datesByClassId);

        if ($removedDates > 0) {
            $this->info("Removed {$removedDates} class dates no longer listed");
        }

        $this->info("Done! Total: {$totalCourses} course entries, {$totalClasses} classes");

        return self::SUCCESS;
    }

    /**
     * Delete the dates of every fetched class that the pages no longer list,
     * e.g. a session moved from 12/14 to 12/22. Dates are collected over the
     * whole run because one class can be built from several cards (summer
     * terms fold every card of a course into 不分班). Classes that were not
     * on any fetched page, or whose dates could not be read, are left alone.
     *
     * @param  array<int, list<string>>  $datesByClassId
     */
    private function removeVanishedDates(array $datesByClassId): int
    {
        $removed = 0;

        foreach ($datesByClassId as $classId => $dates) {
            $removed += DB::table('class_schedules')
                ->where('class_id', $classId)
                ->whereNotIn('date', array_values(array_unique($dates)))
                ->delete();
        }

        return $removed;
    }

    /**
     * @return array<string, CourseClassType>
     */
    private function sourcesForTerm(string $term): array
    {
        if ($this->isSummerTerm($term)) {
            return [
                'https://vc.nou.edu.tw/vc0/' => CourseClassType::Evening,
            ];
        }

        return [
            'https://vc.nou.edu.tw/vc1/' => CourseClassType::Morning,
            'https://vc.nou.edu.tw/vc2/' => CourseClassType::Afternoon,
            'https://vc.nou.edu.tw/vc3/' => CourseClassType::Evening,
            'https://vc.nou.edu.tw/vc4/' => CourseClassType::FullRemote,
            'https://vc.nou.edu.tw/vc4/#micro' => CourseClassType::MicroCredit,
            'https://vc.nou.edu.tw/vc5/' => CourseClassType::ComputerLab,
        ];
    }

    /**
     * Fetch HTML content from a URL.
     */
    private function fetchHtml(string $url): ?string
    {
        $response = Http::timeout(30)->get($url);

        if (! $response->successful()) {
            return null;
        }

        return $response->body();
    }

    private function isSummerTerm(string $term): bool
    {
        return substr($term, 4, 1) === 'C';
    }

    private function normalizeClassCode(string $code, string $term): string
    {
        if ($this->isSummerTerm($term)) {
            return '不分班';
        }

        return strtoupper($code);
    }
}
