<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Tests\Feature\Http;

use AsimCreative\HealthEndpoint\CheckResult;
use AsimCreative\HealthEndpoint\HealthChecker;
use AsimCreative\HealthEndpoint\Tests\TestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

final class DetailsProtectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_details_are_hidden_when_nothing_is_configured(): void
    {
        $response = $this->getJson('/health')->assertOk()->assertJsonMissingPath('checks');

        $this->assertSame(['status', 'group', 'checked_at'], array_keys($response->json()));
    }

    public function test_details_can_be_made_public_on_purpose(): void
    {
        $this->app['config']->set('health.details.public', true);

        $this->getJson('/health')->assertOk()->assertJsonStructure(['checks']);
    }

    public function test_a_gate_ability_can_allow_details(): void
    {
        $this->app['config']->set('health.details.gate', 'viewHealthDetails');
        Gate::define('viewHealthDetails', fn ($user) => $user->name === 'admin');

        $this->getJson('/health')->assertJsonMissingPath('checks');

        $this->actingAs((new User())->forceFill(['id' => 1, 'name' => 'guest']))
            ->getJson('/health')->assertJsonMissingPath('checks');

        $this->actingAs((new User())->forceFill(['id' => 2, 'name' => 'admin']))
            ->getJson('/health')->assertJsonStructure(['checks']);
    }

    public function test_token_hides_details_from_anonymous_requests(): void
    {
        $this->app['config']->set('health.details.token', 's3cret-token');

        $response = $this->getJson('/health')->assertOk();

        $this->assertSame(['status', 'group', 'checked_at'], array_keys($response->json()));
    }

    public function test_status_code_is_still_503_without_details(): void
    {
        $this->app['config']->set('health.details.token', 's3cret-token');
        $this->app->make(HealthChecker::class)->register('payments', fn () => CheckResult::failed('down'));

        $this->getJson('/health')->assertStatus(503)->assertJsonMissingPath('checks');
    }

    public function test_token_can_be_sent_as_header_bearer_or_query(): void
    {
        $this->app['config']->set('health.details.token', 's3cret-token');

        $this->getJson('/health', ['X-Health-Token' => 's3cret-token'])->assertJsonStructure(['checks']);
        $this->getJson('/health', ['Authorization' => 'Bearer s3cret-token'])->assertJsonStructure(['checks']);
        $this->getJson('/health?token=s3cret-token')->assertJsonStructure(['checks']);
    }

    public function test_wrong_token_is_rejected(): void
    {
        $this->app['config']->set('health.details.token', 's3cret-token');

        $this->getJson('/health', ['X-Health-Token' => 's3cret-tokem'])->assertJsonMissingPath('checks');
        $this->getJson('/health?token=')->assertJsonMissingPath('checks');
    }

    public function test_allowed_ip_and_cidr_ranges_see_details(): void
    {
        $this->app['config']->set('health.details.allowed_ips', ['10.0.0.0/8', '192.168.1.5']);

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])
            ->getJson('/health')->assertJsonStructure(['checks']);

        $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.5'])
            ->getJson('/health')->assertJsonStructure(['checks']);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->getJson('/health')->assertJsonMissingPath('checks');
    }

    public function test_allowed_ips_accept_a_comma_separated_string(): void
    {
        $this->app['config']->set('health.details.allowed_ips', '127.0.0.1, 10.0.0.0/8');

        $this->withServerVariables(['REMOTE_ADDR' => '10.1.1.1'])
            ->getJson('/health')->assertJsonStructure(['checks']);
    }

    public function test_token_or_ip_is_enough(): void
    {
        $this->app['config']->set('health.details.token', 's3cret-token');
        $this->app['config']->set('health.details.allowed_ips', ['10.0.0.0/8']);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->getJson('/health', ['X-Health-Token' => 's3cret-token'])->assertJsonStructure(['checks']);
    }

    public function test_details_can_be_disabled_entirely(): void
    {
        $this->app['config']->set('health.details.enabled', false);

        $this->getJson('/health?token=anything')->assertOk()->assertJsonMissingPath('checks');
    }
}
