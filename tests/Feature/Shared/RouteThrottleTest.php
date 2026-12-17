<?php

it('counts each throttled route separately for the same visitor', function () {
    foreach (range(1, 5) as $attempt) {
        $this->getJson(route('study-room.state'))->assertSuccessful();
    }

    expect($this->postJson(route('study-room.profile.update'))->status())->not->toBe(429);
});

it('still limits a route once its own allowance is used up', function () {
    foreach (range(1, 5) as $attempt) {
        $this->postJson(route('study-room.profile.update'));
    }

    $this->postJson(route('study-room.profile.update'))->assertTooManyRequests();
});
