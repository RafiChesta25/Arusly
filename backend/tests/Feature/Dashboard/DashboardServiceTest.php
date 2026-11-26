<?php

namespace Tests\Feature\Dashboard;

use App\Models\User;
use App\Services\DashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_month_end_comparison_clamps_to_last_day_of_previous_month(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-31 10:00', 'Asia/Jakarta'));
        $user = User::create([
            'name' => 'Kafka Aulia',
            'email' => 'owner@example.com',
            'password' => 'StrongPassword2026!',
        ]);

        $payload = app(DashboardService::class)->build($user, '7d');

        $this->assertSame('2026-03-31', $payload['meta']['today']);
        $this->assertSame('2026-02-28', $payload['data']['balances']['comparison']['previous_as_of_date']);
        $this->assertSame('2026-02-28', $payload['data']['monthly_summary']['comparison_period']['end_date']);
    }
}
