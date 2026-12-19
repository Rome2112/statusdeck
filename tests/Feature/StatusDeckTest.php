<?php

namespace Tests\Feature;

use App\Models\Check;
use App\Models\Incident;
use App\Models\Monitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StatusDeckTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_loads_without_an_authentication_wall(): void
    {
        $this->seed();

        $this->get('/')
            ->assertOk()
            ->assertSee('StatusDeck')
            ->assertSee('Awaiting First Checks')
            ->assertSee('Add monitor');
    }

    public function test_monitor_can_be_created_updated_and_deleted(): void
    {
        $payload = [
            'name' => 'Public API',
            'url' => 'https://1.1.1.1/health',
            'check_interval' => 45,
            'timeout' => 7,
            'expected_status' => 204,
        ];

        $this->postJson('/monitors', $payload)
            ->assertCreated()
            ->assertJsonPath('name', 'Public API');

        $monitor = Monitor::query()->firstOrFail();
        $this->assertSame(45, $monitor->check_interval);

        $this->patchJson("/monitors/{$monitor->id}", array_merge($payload, [
            'name' => 'Public API v2',
        ]))->assertOk()->assertJsonPath('name', 'Public API v2');

        $this->deleteJson("/monitors/{$monitor->id}")
            ->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertDatabaseMissing('monitors', ['id' => $monitor->id]);
    }

    public function test_status_api_returns_summary_and_monitor_details(): void
    {
        $monitor = $this->createMonitor([
            'current_status' => 'up',
            'last_status_code' => 200,
            'last_latency_ms' => 42,
            'last_checked_at' => now(),
        ]);
        Check::query()->create([
            'monitor_id' => $monitor->id,
            'is_up' => true,
            'status_code' => 200,
            'latency_ms' => 42,
            'checked_at' => now(),
        ]);

        $this->getJson('/api/status')
            ->assertOk()
            ->assertJsonPath('status', 'operational')
            ->assertJsonPath('total_monitors', 1)
            ->assertJsonPath('monitors.0.name', $monitor->name)
            ->assertJsonPath('monitors.0.status_code', 200);
    }

    public function test_svg_badge_is_served_for_a_monitor(): void
    {
        $monitor = $this->createMonitor(['current_status' => 'up']);

        $this->get("/badge/{$monitor->id}.svg")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=utf-8')
            ->assertSee('Example service: Operational', false);
    }

    public function test_mocked_checks_record_incident_open_and_recovery(): void
    {
        $monitor = $this->createMonitor();
        Http::fake([
            $monitor->url => Http::sequence()
                ->push('unavailable', 503)
                ->push('healthy', 200),
        ]);

        $this->artisan('statusdeck:check', ['--all' => true])->assertSuccessful();

        $this->assertDatabaseHas('checks', [
            'monitor_id' => $monitor->id,
            'is_up' => false,
            'status_code' => 503,
        ]);
        $incident = Incident::query()->where('monitor_id', $monitor->id)->firstOrFail();
        $this->assertNull($incident->resolved_at);

        $this->artisan('statusdeck:check', ['--all' => true])->assertSuccessful();

        $this->assertNotNull($incident->fresh()->resolved_at);
        $this->assertSame(2, Check::query()->where('monitor_id', $monitor->id)->count());
        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'HEAD');
    }

    public function test_due_check_command_skips_monitors_that_are_not_due(): void
    {
        $monitor = $this->createMonitor(['next_check_at' => now()->addHour()]);
        Http::fake();

        $this->artisan('statusdeck:check')->assertSuccessful();

        $this->assertDatabaseCount('checks', 0);
        Http::assertNothingSent();
        $this->assertNull($monitor->fresh()->last_checked_at);
    }

    public function test_run_checks_now_route_checks_all_monitors(): void
    {
        $monitor = $this->createMonitor(['next_check_at' => now()->addHour()]);
        Http::fake([$monitor->url => Http::response('healthy', 200)]);

        $this->postJson('/monitors/check')
            ->assertOk()
            ->assertJsonPath('status', 'operational')
            ->assertJsonPath('monitors.0.status', 'up');

        $this->assertDatabaseHas('checks', [
            'monitor_id' => $monitor->id,
            'is_up' => true,
            'status_code' => 200,
        ]);
    }

    public function test_redirects_to_private_addresses_are_blocked(): void
    {
        $monitor = $this->createMonitor();
        Http::fake([
            $monitor->url => Http::response('', 302, ['Location' => 'http://127.0.0.1/admin']),
        ]);

        $this->artisan('statusdeck:check', ['--all' => true])->assertSuccessful();

        $this->assertDatabaseHas('checks', [
            'monitor_id' => $monitor->id,
            'is_up' => false,
            'status_code' => null,
            'error' => 'Private and reserved network addresses cannot be checked.',
        ]);
        Http::assertSentCount(1);
    }

    private function createMonitor(array $overrides = []): Monitor
    {
        return Monitor::query()->create(array_merge([
            'name' => 'Example service',
            'url' => 'https://1.1.1.1/health',
            'check_interval' => 60,
            'timeout' => 5,
            'expected_status' => 200,
            'next_check_at' => now(),
        ], $overrides));
    }
}
