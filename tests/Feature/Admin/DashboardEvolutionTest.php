<?php

namespace Tests\Feature\Admin;

use App\Models\Activity;
use App\Models\Circulation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Comprueba intervalos, límites de fechas y privacidad de las estadísticas. */
class DashboardEvolutionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 4)->setTime(12, 0));
        $admin = User::factory()->create(['created_at' => '2025-01-01 00:00:00']);
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);
    }

    public function test_daily_evolution_counts_historical_additions_and_effective_movement_dates(): void
    {
        $owner = User::factory()->create(['created_at' => '2026-11-05 00:00:00']);
        User::factory()->create(['created_at' => '2026-11-04 23:59:59']);
        User::factory()->create(['created_at' => '2026-12-05 00:00:00']);
        foreach (['2026-11-05 00:00:00', '2026-12-04 23:59:59', '2026-11-04 23:59:59'] as $date) {
            $activity = Activity::create(['user_id' => $owner->id, 'type' => 'library.book_added',
                'description' => 'Alta histórica sin ejemplar actual']);
            $activity->forceFill(['created_at' => $date])->save();
        }
        Activity::create(['user_id' => $owner->id, 'type' => 'wishlist.book_added',
            'description' => 'No es un alta de biblioteca']);
        Circulation::create(['user_id' => $owner->id, 'recipient_name' => 'Dato privado',
            'book_title' => 'Libro privado', 'type' => 'loan', 'status' => 'returned',
            'started_on' => '2026-11-05', 'completed_on' => '2026-12-04']);
        Circulation::create(['user_id' => $owner->id, 'recipient_name' => 'Dato privado',
            'book_title' => 'Regalo', 'type' => 'gift', 'status' => 'delivered',
            'started_on' => '2026-11-01', 'completed_on' => '2026-12-04']);
        Circulation::create(['user_id' => $owner->id, 'recipient_name' => 'Dato privado',
            'book_title' => 'Pendiente', 'type' => 'gift', 'status' => 'pending_delivery',
            'started_on' => '2026-12-04']);

        $response = $this->getJson('/api/admin/dashboard?period=30')->assertOk()
            ->assertJsonCount(30, 'evolution.points')
            ->assertJsonPath('statistics.library_items', 0)
            ->assertJsonPath('evolution.points.0.users', 1)
            ->assertJsonPath('evolution.points.0.books', 1)
            ->assertJsonPath('evolution.points.0.loans', 1)
            ->assertJsonPath('evolution.points.29.books', 1)
            ->assertJsonPath('evolution.points.29.returns', 1)
            ->assertJsonPath('evolution.points.29.gifts', 1);
        $points = collect($response->json('evolution.points'));
        $this->assertSame(1, $points->sum('users'));
        $this->assertSame(2, $points->sum('books'));
        $this->assertStringNotContainsString('Dato privado', $response->getContent());
        $this->assertStringNotContainsString($owner->email, $response->getContent());
    }

    public function test_empty_intervals_weekly_and_monthly_grouping_and_invalid_periods(): void
    {
        $this->getJson('/api/admin/dashboard')->assertOk()
            ->assertJsonPath('evolution.interval', 'day')->assertJsonCount(30, 'evolution.points')
            ->assertJsonPath('evolution.points.0.books', 0);
        User::factory()->create(['created_at' => '2026-12-01 00:00:00']);
        User::factory()->create(['created_at' => '2026-12-03 00:00:00']);
        $weekly = $this->getJson('/api/admin/dashboard?period=90')->assertOk()
            ->assertJsonPath('evolution.interval', 'week')->json('evolution.points');
        $this->assertSame(2, collect($weekly)->last()['users']);
        $year = $this->getJson('/api/admin/dashboard?period=year')->assertOk()
            ->assertJsonPath('evolution.interval', 'month')->assertJsonCount(12, 'evolution.points')
            ->json('evolution.points');
        $this->assertSame(2, $year[11]['users']);
        foreach (['all', '0', '', '30 OR 1=1'] as $period) {
            $this->getJson('/api/admin/dashboard?'.http_build_query(['period' => $period]))
                ->assertUnprocessable()->assertJsonValidationErrors('period');
        }
    }
}
