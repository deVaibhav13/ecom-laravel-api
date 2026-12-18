<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class HealthPageTest extends TestCase
{
    public function test_stateless_homepage_and_health_api_agree(): void
    {
        $this->get('/')->assertOk()->assertHeaderMissing('Set-Cookie')
            ->assertSee(config('app.name'))->assertSee('All systems operational')
            ->assertSee('Connected')->assertSee('/api/v1/health');

        $this->getJson('/api/v1/health')->assertOk()
            ->assertJsonPath('status', 'healthy')->assertJsonPath('database', 'connected');
    }

    public function test_database_failure_returns_a_safe_degraded_page_and_json(): void
    {
        DB::shouldReceive('connection')->twice()->andThrow(new RuntimeException('private details'));
        $this->get('/')->assertStatus(503)->assertSee('Disconnected')
            ->assertSee('Database connection unavailable')->assertDontSee('private details');
        $this->getJson('/api/v1/health')->assertStatus(503)->assertJsonPath('status', 'degraded')
            ->assertJsonPath('database', 'disconnected')->assertDontSee('private details');
    }
}
