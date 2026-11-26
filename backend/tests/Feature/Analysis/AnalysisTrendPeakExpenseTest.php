<?php

namespace Tests\Feature\Analysis;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AnalysisTrendPeakExpenseTest extends TestCase
{
    // No wrapping transaction so SQLite/MySQL foreign keys can be disabled
    // long enough to simulate a category row that no longer exists.
    use DatabaseMigrations;

    public function test_peak_expense_is_safe_when_its_category_no_longer_exists(): void
    {
        $this->travelTo(
            CarbonImmutable::parse('2026-11-25 10:00', 'Asia/Jakarta')
        );

        $user = User::create([
            'name' => 'Test User',
            'email' => 'owner@example.com',
            'password' => 'StrongPassword2026!',
        ]);

        $category = $user->categories()->create([
            'name' => 'Deleted Category',
            'type' => 'expense',
            'icon' => 'tag',
            'is_active' => true,
        ]);

        $user->transactions()->create([
            'category_id' => $category->id,
            'savings_goal_id' => null,
            'type' => 'expense',
            'saving_action' => null,
            'amount' => 100000,
            'transaction_date' => '2026-11-10',
            'description' => 'Orphan expense',
            'notes' => null,
        ]);

        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
        } else {
            DB::statement('PRAGMA foreign_keys = OFF');
        }

        DB::table('categories')->where('id', $category->id)->delete();

        if ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        } else {
            DB::statement('PRAGMA foreign_keys = ON');
        }

        $this->actingAs($user)
            ->getJson('/api/analysis/trends')
            ->assertOk()
            ->assertJsonPath('data.metrics.peak_expense.amount', '100000')
            ->assertJsonPath('data.metrics.peak_expense.description', 'Orphan expense')
            ->assertJsonPath('data.metrics.peak_expense.category', null);
    }
}
