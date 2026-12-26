<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Stop before RefreshDatabase can wipe a database that isn't for tests.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$connection}.database");

        if (! str_ends_with((string) $database, '_test')) {
            throw new RuntimeException(
                "Refusing to run tests against the \"{$database}\" database. Its name must end in \"_test\"."
            );
        }

        return $app;
    }
}
