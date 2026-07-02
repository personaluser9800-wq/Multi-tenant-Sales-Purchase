<?php

namespace Tests\Feature;

use Tests\TestCase;

class TestingDatabaseSafetyTest extends TestCase
{
    public function test_phpunit_forces_an_in_memory_sqlite_database(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertTrue((bool) config('database.connections.sqlite.foreign_key_constraints'));
    }
}
