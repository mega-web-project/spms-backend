<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tests wipe the database. A cached config (php artisan config:cache or optimize)
     * makes Laravel ignore phpunit.xml and use the real one, so refuse to run then.
     */
    protected function refreshApplication()
    {
        parent::refreshApplication();

        $connection = $this->app['config']->get('database.default');

        if ($this->app['config']->get("database.connections.{$connection}.database") !== ':memory:') {
            throw new RuntimeException(
                "Tests would run against the real \"{$connection}\" database. Run \"php artisan config:clear\" first."
            );
        }
    }
}
