<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /**
     * A moon would be formed by chance, only its own test has to see that.
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['game.moon.max_chance' => 0]);
    }

    /**
     * The admin tools set a time limit, which would count for all tests after them.
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        set_time_limit(0);
    }
}
