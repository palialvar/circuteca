<?php

namespace App\Services\Admin;

use App\Models\BookRequest;
use App\Models\Activity;
use App\Models\Circulation;
use App\Models\LibraryItem;
use App\Models\User;
use App\Models\WishlistItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Calcula los indicadores globales que consulta el panel administrativo.
 */
class DashboardService
{
    /**
     * Agrupa la evolución por día, semana o mes, incluyendo intervalos sin actividad.
     * Las incorporaciones provienen del historial; los movimientos usan su fecha efectiva.
     *
     * @return array<string, mixed>
     */
    public function evolution(string $period): array
    {
        $end = CarbonImmutable::now()->endOfDay();
        $start = match ($period) {
            '90' => $end->subDays(89)->startOfDay(),
            'year' => $end->startOfYear(),
            default => $end->subDays(29)->startOfDay(),
        };
        $interval = match ($period) { '90' => 'week', 'year' => 'month', default => 'day' };
        $buckets = [];
        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            $key = $this->bucketKey($date, $interval);
            $buckets[$key] ??= ['date' => $date->toDateString(), 'users' => 0,
                'books' => 0, 'loans' => 0, 'returns' => 0, 'gifts' => 0];
        }
        $queries = [
            ['users', User::query(), 'created_at'],
            ['books', Activity::where('type', 'library.book_added'), 'created_at'],
            ['loans', Circulation::where('type', 'loan'), 'started_on'],
            ['returns', Circulation::where('type', 'loan')->where('status', 'returned'), 'completed_on'],
            ['gifts', Circulation::where('type', 'gift')->where('status', 'delivered'), 'completed_on'],
        ];
        foreach ($queries as [$metric, $query, $column]) {
            foreach ($this->dailyCounts($query, $column, $start, $end) as $row) {
                $key = $this->bucketKey(CarbonImmutable::parse($row->event_date), $interval);
                $buckets[$key][$metric] += (int) $row->total;
            }
        }

        return ['period' => $period, 'interval' => $interval,
            'from' => $start->toDateString(), 'to' => $end->toDateString(),
            'points' => array_values($buckets)];
    }

    /** Devuelve conteos diarios agregados en SQL sin cargar los registros individuales. */
    private function dailyCounts(Builder $query, string $column, CarbonImmutable $start, CarbonImmutable $end): \Illuminate\Support\Collection
    {
        $bounds = str_ends_with($column, '_on')
            ? [$start->toDateString(), $end->toDateString()]
            : [$start->toDateTimeString(), $end->toDateTimeString()];

        return $query->whereBetween($column, $bounds)
            ->selectRaw("DATE($column) as event_date, COUNT(*) as total")
            ->groupByRaw("DATE($column)")->orderBy('event_date')->get();
    }

    /** Identifica el intervalo al que pertenece una fecha. */
    private function bucketKey(CarbonImmutable $date, string $interval): string
    {
        return match ($interval) {
            'week' => $date->startOfWeek()->toDateString(),
            'month' => $date->startOfMonth()->toDateString(),
            default => $date->toDateString(),
        };
    }

    /**
     * Cuenta usuarios, colecciones, préstamos, regalos y reservas según su estado actual.
     *
     * @return array<string, int> Contadores globales por indicador.
     */
    public function statistics(): array
    {
        return [
            'users' => User::count(),
            'active_users' => User::where('is_active', true)->count(),
            'inactive_users' => User::where('is_active', false)->count(),
            'administrators' => User::where('is_admin', true)->where('is_active', true)->count(),
            'library_items' => LibraryItem::count(),
            'wishlist_items' => WishlistItem::count(),
            'active_loans' => Circulation::where('type', 'loan')->where('status', 'loaned')->count(),
            'returned_loans' => Circulation::where('type', 'loan')->where('status', 'returned')->count(),
            'delivered_gifts' => Circulation::where('type', 'gift')->where('status', 'delivered')->count(),
            'public_gifts' => LibraryItem::publicGifts()->count(),
            'reservations' => BookRequest::where('status', 'reserved')->count(),
        ];
    }
}
