<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /**
     * The admin tools set a time limit, which would count for all tests after them.
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        set_time_limit(0);
    }
}
