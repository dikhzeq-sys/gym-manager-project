<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_readiness_requires_the_backend_schema_and_hides_diagnostics(): void
    {
        $this->getJson('/ready')->assertOk()->assertExactJson(['status' => 'ready']);

        $original = DB::getDefaultConnection();
        config(['database.connections.probe_empty' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::setDefaultConnection('probe_empty');
        try {
            $this->getJson('/ready')->assertServiceUnavailable()->assertExactJson(['status' => 'not_ready']);
        } finally {
            DB::purge('probe_empty');
            DB::setDefaultConnection($original);
        }
    }
}
