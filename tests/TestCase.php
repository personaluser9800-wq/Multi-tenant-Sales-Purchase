<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        $this->forceSafeTestingDatabase($app);

        return $app;
    }

    protected function forceSafeTestingDatabase($app): void
    {
        $config = $app->make('config');
        $originalDefaultConnection = (string) $config->get('database.default');

        $config->set('database.default', 'sqlite');
        $config->set('database.connections.sqlite.database', ':memory:');
        $config->set('database.connections.sqlite.foreign_key_constraints', true);

        $databaseManager = $app->make('db');

        if ($originalDefaultConnection !== '') {
            $databaseManager->purge($originalDefaultConnection);
        }

        $databaseManager->purge('sqlite');
        $databaseManager->setDefaultConnection('sqlite');

        if (
            $config->get('database.default') !== 'sqlite'
            || $config->get('database.connections.sqlite.database') !== ':memory:'
        ) {
            throw new RuntimeException('Unsafe testing database configuration detected. PHPUnit must run against sqlite :memory:.');
        }
    }
}
