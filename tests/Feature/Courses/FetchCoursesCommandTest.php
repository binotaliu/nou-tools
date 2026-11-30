<?php

use App\Enums\CourseClassType;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\CourseClass;
use Illuminate\Support\Facades\Http;

it('fails with invalid term format', function () {
    $this->artisan('course:fetch', ['term' => 'invalid'])
        ->assertFailed();
});

it('fails with missing semester letter', function () {
    $this->artisan('course:fetch', ['term' => '2025'])
        ->assertFailed();
});

it('fetches and stores courses from HTML pages', function () {
    $vc1Html = file_get_contents(__DIR__.'/../../fixtures/vc1_sample.html');
    $vc3Html = file_get_contents(__DIR__.'/../../fixtures/vc3_sample.html');
    $vc4Html = file_get_contents(__DIR__.'/../../fixtures/vc4_sample.html');

    Http::fake([
        'vc.nou.edu.tw/vc1/*' => Http::response($vc1Html, 200),
        'vc.nou.edu.tw/vc2/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc3/*' => Http::response($vc3Html, 200),
        'vc.nou.edu.tw/vc4/*' => Http::response($vc4Html, 200),
        'vc.nou.edu.tw/vc5/*' => Http::response('<html><body></body></html>', 200),
    ]);

    $this->artisan('course:fetch', ['term' => '2025B'])
        ->assertSuccessful();

    expect(Course::query()->count())->toBeGreaterThan(0);
    expect(CourseClass::query()->count())->toBeGreaterThan(0);
    expect(ClassSchedule::query()->count())->toBeGreaterThan(0);

    $course = Course::query()->where('name', '做伙唱歌學台語')->first();
    expect($course)->not->toBeNull();
    expect($course->term)->toBe('2025B');

    $morningClasses = $course->classes()->where('type', CourseClassType::Morning)->get();
    expect($morningClasses)->toHaveCount(1);
    expect($morningClasses->first()->code)->toBe('ZZZ201');
    expect($morningClasses->first()->teacher_name)->toBe('蔡惠名老師');

    $eveningClasses = $course->classes()->where('type', CourseClassType::Evening)->get();
    expect($eveningClasses)->toHaveCount(3);
});

it('creates schedules with correct dates for B semester', function () {
    $vc1Html = file_get_contents(__DIR__.'/../../fixtures/vc1_sample.html');

    Http::fake([
        'vc.nou.edu.tw/vc1/*' => Http::response($vc1Html, 200),
        'vc.nou.edu.tw/vc2/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc3/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc4/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc5/*' => Http::response('<html><body></body></html>', 200),
    ]);

    $this->artisan('course:fetch', ['term' => '2025B'])
        ->assertSuccessful();

    $courseClass = CourseClass::query()->first();
    $schedules = $courseClass->schedules()->orderBy('date')->get();

    expect($schedules)->toHaveCount(4);
    expect($schedules[0]->date->format('Y-m-d'))->toBe('2026-03-09');
    expect($schedules[1]->date->format('Y-m-d'))->toBe('2026-03-30');
    expect($schedules[2]->date->format('Y-m-d'))->toBe('2026-05-11');
    expect($schedules[3]->date->format('Y-m-d'))->toBe('2026-06-08');
});

it('creates schedules with correct dates for A semester', function () {
    $vc1Html = file_get_contents(__DIR__.'/../../fixtures/vc1_sample.html');

    Http::fake([
        'vc.nou.edu.tw/vc1/*' => Http::response($vc1Html, 200),
        'vc.nou.edu.tw/vc2/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc3/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc4/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc5/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc5/*' => Http::response('<html><body></body></html>', 200),
    ]);

    $this->artisan('course:fetch', ['term' => '2025A'])
        ->assertSuccessful();

    $courseClass = CourseClass::query()->first();
    $schedules = $courseClass->schedules()->orderBy('date')->get();

    expect($schedules)->toHaveCount(4);
    expect($schedules[0]->date->format('Y'))->toBe('2025');
});

it('rolls January dates into the following calendar year for A semester', function () {
    $html = <<<'HTML'
    <!DOCTYPE html>
    <html>
      <body>
        <div class="container">
          <div class="row">
            <div class="col-xl-4 col-lg-6 mb-3">
              <span class="anchor" id="01"></span>
              <div class="card h-100">
                <div class="card-body">
                  <h4 class="card-title">01.測試課程</h4>
                  <h6 class="card-subtitle mb-2">時間：09:00-10:50</h6>
                </div>
                <div class="card-footer">
                  <class_icon><a href="https://example.com/class" target="_self"><img src="images/zzz201.png" width="90" height="60" alt="zzz201班按我進入教室" /></a></class_icon>
                  <h5><c1text>測試老師</c1text></h5>
                  <h6>
                    <c2text>僅限上課時間<br />轉分機：5181</c2text><br /><c3text>09/07、11/09、12/07、01/11</c3text>
                  </h6>
                </div>
              </div>
            </div>
          </div>
        </div>
      </body>
    </html>
    HTML;

    Http::fake([
        'vc.nou.edu.tw/vc1/*' => Http::response($html, 200),
        'vc.nou.edu.tw/vc2/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc3/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc4/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc5/*' => Http::response('<html><body></body></html>', 200),
    ]);

    $this->artisan('course:fetch', ['term' => '2026A'])
        ->assertSuccessful();

    $courseClass = CourseClass::query()->first();
    $schedules = $courseClass->schedules()->orderBy('date')->get();

    expect($schedules)->toHaveCount(4);
    expect($schedules[0]->date->format('Y-m-d'))->toBe('2026-09-07');
    expect($schedules[1]->date->format('Y-m-d'))->toBe('2026-11-09');
    expect($schedules[2]->date->format('Y-m-d'))->toBe('2026-12-07');
    expect($schedules[3]->date->format('Y-m-d'))->toBe('2027-01-11');
});

it('does not duplicate courses on re-run', function () {
    $vc1Html = file_get_contents(__DIR__.'/../../fixtures/vc1_sample.html');

    Http::fake([
        'vc.nou.edu.tw/vc1/*' => Http::response($vc1Html, 200),
        'vc.nou.edu.tw/vc2/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc3/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc4/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc5/*' => Http::response('<html><body></body></html>', 200),
    ]);

    $this->artisan('course:fetch', ['term' => '2025B'])->assertSuccessful();
    $firstCount = Course::query()->count();

    $this->artisan('course:fetch', ['term' => '2025B'])->assertSuccessful();
    $secondCount = Course::query()->count();

    expect($secondCount)->toBe($firstCount);
});

it('does not duplicate course classes on re-run and preserves IDs', function () {
    $vc1Html = file_get_contents(__DIR__.'/../../fixtures/vc1_sample.html');

    Http::fake([
        'vc.nou.edu.tw/vc1/*' => Http::response($vc1Html, 200),
        'vc.nou.edu.tw/vc2/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc3/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc4/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc5/*' => Http::response('<html><body></body></html>', 200),
    ]);

    // First run
    $this->artisan('course:fetch', ['term' => '2025B'])->assertSuccessful();
    $firstClassCount = CourseClass::query()->count();
    $firstScheduleCount = ClassSchedule::query()->count();

    $firstClassIds = CourseClass::query()->orderBy('id')->pluck('id')->toArray();
    $firstScheduleIds = ClassSchedule::query()->orderBy('id')->pluck('id')->toArray();

    // Second run should not create new records
    $this->artisan('course:fetch', ['term' => '2025B'])->assertSuccessful();
    $secondClassCount = CourseClass::query()->count();
    $secondScheduleCount = ClassSchedule::query()->count();

    expect($secondClassCount)->toBe($firstClassCount);
    expect($secondScheduleCount)->toBe($firstScheduleCount);

    $secondClassIds = CourseClass::query()->orderBy('id')->pluck('id')->toArray();
    $secondScheduleIds = ClassSchedule::query()->orderBy('id')->pluck('id')->toArray();

    expect($secondClassIds)->toBe($firstClassIds);
    expect($secondScheduleIds)->toBe($firstScheduleIds);
});

it('handles HTTP failures gracefully', function () {
    Http::fake([
        'vc.nou.edu.tw/vc1/*' => Http::response('', 500),
        'vc.nou.edu.tw/vc2/*' => Http::response('', 500),
        'vc.nou.edu.tw/vc3/*' => Http::response('', 500),
        'vc.nou.edu.tw/vc4/*' => Http::response('', 500),
        'vc.nou.edu.tw/vc5/*' => Http::response('', 500),
    ]);

    $this->artisan('course:fetch', ['term' => '2025B'])
        ->assertSuccessful();

    expect(Course::query()->count())->toBe(0);
});

it('stores full remote courses with custom time slots', function () {
    $vc4Html = file_get_contents(__DIR__.'/../../fixtures/vc4_sample.html');

    Http::fake([
        'vc.nou.edu.tw/vc1/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc2/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc3/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc4/*' => Http::response($vc4Html, 200),
        'vc.nou.edu.tw/vc5/*' => Http::response('<html><body></body></html>', 200),
    ]);

    $this->artisan('course:fetch', ['term' => '2025B'])
        ->assertSuccessful();

    $familyCourse = Course::query()->where('name', '家族史與數位人文實作')->first();
    expect($familyCourse)->not->toBeNull();

    $class = $familyCourse->classes()->first();
    expect($class->type)->toBe(CourseClassType::FullRemote);
    expect($class->start_time)->toBe('18:30');
    expect($class->end_time)->toBe('21:10');

    $schedules = $class->schedules;
    expect($schedules)->toHaveCount(6);
});

it('stores micro-credit courses separately from full remote', function () {
    $html = file_get_contents(__DIR__.'/../../fixtures/vc4_micro_sample.html');

    Http::fake([
        'vc.nou.edu.tw/vc1/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc2/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc3/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc4/*' => Http::response($html, 200),
        'vc.nou.edu.tw/vc5/*' => Http::response('<html><body></body></html>', 200),
    ]);

    $this->artisan('course:fetch', ['term' => '2025B'])
        ->assertSuccessful();

    $fullRemoteClasses = CourseClass::query()->where('type', CourseClassType::FullRemote)->count();
    $microCreditClasses = CourseClass::query()->where('type', CourseClassType::MicroCredit)->count();

    expect($fullRemoteClasses)->toBe(1);
    expect($microCreditClasses)->toBeGreaterThan(0);
});

it('stores schedule time overrides for courses with irregular times', function () {
    $html = file_get_contents(__DIR__.'/../../fixtures/vc4_micro_sample.html');

    Http::fake([
        'vc.nou.edu.tw/vc1/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc2/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc3/*' => Http::response('<html><body></body></html>', 200),
        'vc.nou.edu.tw/vc4/*' => Http::response($html, 200),
        'vc.nou.edu.tw/vc5/*' => Http::response('<html><body></body></html>', 200),
    ]);

    $this->artisan('course:fetch', ['term' => '2025B'])
        ->assertSuccessful();

    $germanLaw = Course::query()->where('name', '法學德文（三）')->first();
    expect($germanLaw)->not->toBeNull();

    $class = $germanLaw->classes()->first();
    expect($class->type)->toBe(CourseClassType::MicroCredit);
    expect($class->start_time)->toBe('09:10');
    expect($class->end_time)->toBe('12:00');

    $schedules = $class->schedules()->orderBy('date')->get();
    expect($schedules)->toHaveCount(5);

    // Sessions 1 and 2 (02/24, 03/03) should have time overrides
    expect($schedules[0]->date->format('Y-m-d'))->toBe('2026-02-24');
    expect($schedules[0]->start_time)->toBe('18:30');
    expect($schedules[0]->end_time)->toBe('21:00');

    expect($schedules[1]->date->format('Y-m-d'))->toBe('2026-03-03');
    expect($schedules[1]->start_time)->toBe('18:30');
    expect($schedules[1]->end_time)->toBe('21:00');

    // Sessions 3, 4, 5 should have no time overrides (use class defaults)
    expect($schedules[2]->start_time)->toBeNull();
    expect($schedules[2]->end_time)->toBeNull();
    expect($schedules[3]->start_time)->toBeNull();
    expect($schedules[3]->end_time)->toBeNull();
    expect($schedules[4]->start_time)->toBeNull();
    expect($schedules[4]->end_time)->toBeNull();
});

it('fetches summer courses from vc0 and keeps backup classrooms on the same class', function () {
    $vc0Html = file_get_contents(__DIR__.'/../../fixtures/vc0_sample.html');

    Http::fake([
        'vc.nou.edu.tw/vc0/*' => Http::response($vc0Html, 200),
        'vc.nou.edu.tw/*' => Http::response('<html><body></body></html>', 200),
    ]);

    $this->artisan('course:fetch', ['term' => '2026C'])
        ->assertSuccessful();

    expect(Course::query()->count())->toBe(4);
    expect(CourseClass::query()->count())->toBe(4);

    $summerCourse = Course::query()->where('name', '暑假科學探索')->first();

    expect($summerCourse)->not->toBeNull();
    expect($summerCourse->term)->toBe('2026C');
    expect($summerCourse->classes()->first()->code)->toBe('不分班');

    $summerSchedules = $summerCourse->classes()->first()->schedules()->orderBy('date')->get();

    expect($summerSchedules)->toHaveCount(2);
    expect($summerSchedules[0]->date->format('Y-m-d'))->toBe('2026-07-13');
    expect($summerSchedules[1]->date->format('Y-m-d'))->toBe('2026-08-03');

    $lifestyleCourse = Course::query()->where('name', '生活品味專題')->first();

    expect($lifestyleCourse)->not->toBeNull();
    expect($lifestyleCourse->classes)->toHaveCount(1);

    $lifestyleClass = $lifestyleCourse->classes->first();
    expect($lifestyleClass->code)->toBe('不分班');
    expect($lifestyleClass->link)->toBe('https://example.com/class/04');
    expect($lifestyleClass->backup_classroom_url)->toBe('https://example.com/class/04-b');

    $lifestyleSchedules = $lifestyleClass->schedules()->orderBy('date')->get();
    expect($lifestyleSchedules)->toHaveCount(2);
    expect($lifestyleSchedules[0]->date->format('Y-m-d'))->toBe('2026-07-14');
    expect($lifestyleSchedules[1]->date->format('Y-m-d'))->toBe('2026-08-04');
});

it('reuses a course whose name differs only in spacing', function () {
    $existing = Course::factory()->create(['name' => '測試 課程乙', 'term' => '2025B']);

    $vc1Html = <<<'HTML'
    <html><body><div class="row">
        <div class="card h-100">
            <div class="card-body">
                <h4 class="card-title">01.測試課程乙</h4>
                <h6 class="card-subtitle mb-2">時間：09:00~10:50</h6>
            </div>
            <div class="card-footer">
                <class_icon><a href="https://example.test/room"><img src="images/zzz101.png" alt="zzz101" /></a></class_icon>
                <h5><c1text>測試教師甲老師</c1text></h5>
                <h6><c3text>09/19、10/17</c3text></h6>
            </div>
        </div>
    </div></body></html>
    HTML;

    Http::fake([
        'vc.nou.edu.tw/vc1/*' => Http::response($vc1Html, 200),
        'vc.nou.edu.tw/*' => Http::response('<html><body></body></html>', 200),
    ]);

    $this->artisan('course:fetch', ['term' => '2025B'])->assertSuccessful();

    expect(Course::query()->where('term', '2025B')->count())->toBe(1)
        ->and($existing->classes()->count())->toBe(1);
});

it('removes class dates that were moved or dropped on re-run', function () {
    $page = fn (string $dates): string => <<<HTML
    <html><body><div class="row">
        <div class="card h-100">
            <div class="card-body">
                <h4 class="card-title">01.測試課程丙</h4>
                <h6 class="card-subtitle mb-2">時間：09:00~10:50</h6>
            </div>
            <div class="card-footer">
                <class_icon><a href="https://example.test/room"><img src="images/zzz001.png" alt="zzz001" /></a></class_icon>
                <h5><c1text>測試教師乙老師</c1text></h5>
                <h6><c3text>{$dates}</c3text></h6>
            </div>
        </div>
    </div></body></html>
    HTML;

    Http::fakeSequence('vc.nou.edu.tw/vc1/*')
        ->push($page('09/21、10/19、11/23、12/14'))
        ->push($page('09/21、10/19、11/23、12/22'));
    Http::fake(['vc.nou.edu.tw/*' => Http::response('<html><body></body></html>', 200)]);

    $this->artisan('course:fetch', ['term' => '2026A'])->assertSuccessful();

    $class = CourseClass::query()->sole();
    $untouchedId = $class->schedules()->where('date', '2026-09-21')->value('id');

    $this->artisan('course:fetch', ['term' => '2026A'])->assertSuccessful();

    expect($class->schedules()->orderBy('date')->pluck('date')->map->format('Y-m-d')->all())
        ->toBe(['2026-09-21', '2026-10-19', '2026-11-23', '2026-12-22'])
        ->and($class->schedules()->where('date', '2026-09-21')->value('id'))->toBe($untouchedId);
});

it('keeps class dates when the class page cannot be fetched', function () {
    $vc1Html = file_get_contents(__DIR__.'/../../fixtures/vc1_sample.html');

    Http::fakeSequence('vc.nou.edu.tw/vc1/*')
        ->push($vc1Html)
        ->push('', 500);
    Http::fake(['vc.nou.edu.tw/*' => Http::response('<html><body></body></html>', 200)]);

    $this->artisan('course:fetch', ['term' => '2025B'])->assertSuccessful();
    $count = ClassSchedule::query()->count();

    $this->artisan('course:fetch', ['term' => '2025B'])->assertSuccessful();

    expect(ClassSchedule::query()->count())->toBe($count);
});
