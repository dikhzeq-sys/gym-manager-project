<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $connection = $app->make('db')->connection();
        $database = $connection->getDatabaseName();
        if ($database !== ':memory:' && ! str_ends_with($database, '_test')) {
            throw new RuntimeException('Run tests against SQLite memory or a dedicated database ending in _test.');
        }

        return $app;
    }
}
