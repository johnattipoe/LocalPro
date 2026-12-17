<?php

namespace App\Http\Controllers\Admin\AdminDashboardController;

use App\Http\Controllers\Controller\Controller;
use App\Models\Booking;
use App\Models\ProviderProfile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AdminDashboardController extends Controller
{
    public function index()
    {
        $now = now();
        $monthStart = $now->copy()->subDays(29)->startOfDay();
        $previousMonthStart = $now->copy()->subDays(59)->startOfDay();
        $previousMonthEnd = $monthStart->copy()->subSecond();
        $userId = auth()->id();

        $totals = DB::selectOne(
            "SELECT
                (SELECT COUNT(*) FROM users) AS users_total,
                (SELECT COUNT(*) FROM users WHERE created_at >= ?) AS users_current,
                (SELECT COUNT(*) FROM users WHERE created_at BETWEEN ? AND ?) AS users_previous,
                (SELECT COUNT(*) FROM provider_profiles WHERE verification_status = 'approved') AS providers_total,
                (SELECT COUNT(*) FROM provider_profiles WHERE verification_status = 'approved' AND created_at >= ?) AS providers_current,
                (SELECT COUNT(*) FROM provider_profiles WHERE verification_status = 'approved' AND created_at BETWEEN ? AND ?) AS providers_previous,
                (SELECT COUNT(*) FROM provider_profiles WHERE verification_status = 'pending') AS pending_verifications,
                (SELECT COUNT(*) FROM bookings) AS bookings_total,
                (SELECT COUNT(*) FROM bookings WHERE created_at >= ?) AS bookings_current,
                (SELECT COUNT(*) FROM bookings WHERE created_at BETWEEN ? AND ?) AS bookings_previous,
                (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'paid') AS revenue_total,
                (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'paid' AND created_at >= ?) AS revenue_current,
                (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'paid' AND created_at BETWEEN ? AND ?) AS revenue_previous,
                (SELECT COUNT(*) FROM support_tickets WHERE status IN ('open', 'in_progress')) AS open_disputes,
                (SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL) AS unread_notifications",
            [
                $monthStart, $previousMonthStart, $previousMonthEnd,
                $monthStart, $previousMonthStart, $previousMonthEnd,
                $monthStart, $previousMonthStart, $previousMonthEnd,
                $monthStart, $previousMonthStart, $previousMonthEnd,
                $userId ?? 0,
            ]
        );

        $stats = [
            'users' => (int) ($totals->users_total ?? 0),
            'verified' => (int) ($totals->providers_total ?? 0),
            'bookings' => (int) ($totals->bookings_total ?? 0),
            'revenue' => (float) ($totals->revenue_total ?? 0),
            'pending_verifications' => (int) ($totals->pending_verifications ?? 0),
            'open_disputes' => (int) ($totals->open_disputes ?? 0),
            'users_change' => $this->changePercent((float) ($totals->users_current ?? 0), (float) ($totals->users_previous ?? 0)),
            'providers_change' => $this->changePercent((float) ($totals->providers_current ?? 0), (float) ($totals->providers_previous ?? 0)),
            'bookings_change' => $this->changePercent((float) ($totals->bookings_current ?? 0), (float) ($totals->bookings_previous ?? 0)),
            'revenue_change' => $this->changePercent((float) ($totals->revenue_current ?? 0), (float) ($totals->revenue_previous ?? 0)),
        ];

        $chartBookings = Booking::selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->where('created_at', '>=', $now->copy()->subDays(6)->startOfDay())
            ->groupBy('day')->orderBy('day')->pluck('total', 'day');
        $chart = collect(range(6, 0))->map(function ($daysAgo) use ($now, $chartBookings) {
            $date = $now->copy()->subDays($daysAgo)->startOfDay();
            return ['label' => $date->format('M j'), 'value' => (int) $chartBookings->get($date->toDateString(), 0)];
        });
        $chartMax = max(1, (int) $chart->max('value'));
        $chartPoints = $chart->values()->map(function ($point, $index) use ($chartMax) {
            $x = 30 + ($index * 105);
            $y = 150 - (105 * $point['value'] / $chartMax);
            return ['x' => $x, 'y' => round($y, 1), 'label' => $point['label'], 'value' => $point['value']];
        });

        $categoryCounts = DB::table('service_requests')
            ->leftJoin('service_categories', 'service_categories.id', '=', 'service_requests.service_category_id')
            ->selectRaw("COALESCE(service_categories.name, 'Uncategorized') as category_name, COUNT(*) as total")
            ->groupBy('service_requests.service_category_id', 'service_categories.name')
            ->orderByDesc('total')
            ->limit(7)
            ->get();
        $categoryTotal = max(1, (int) $categoryCounts->sum('total'));
        $categoryColors = ['#07977c', '#2786e8', '#f4aa24', '#8652dc', '#ed5357', '#22a8c4', '#8394a7'];
        $categories = $categoryCounts->values()->map(function ($row, $index) use ($categoryTotal, $categoryColors) {
            return [
                'name' => $row->category_name ?: 'Uncategorized',
                'total' => (int) $row->total,
                'percent' => (int) round($row->total * 100 / $categoryTotal),
                'color' => $categoryColors[$index % count($categoryColors)],
            ];
        });
        $donutStops = [];
        $cursor = 0;
        foreach ($categories as $category) {
            $end = $cursor + ($category['total'] * 100 / $categoryTotal);
            $donutStops[] = $category['color'] . ' ' . $cursor . '% ' . $end . '%';
            $cursor = $end;
        }
        $donutBackground = $donutStops ? 'conic-gradient(' . implode(', ', $donutStops) . ')' : 'conic-gradient(#e8edf1 0% 100%)';

        $pendingProviders = $stats['pending_verifications'] > 0
            ? ProviderProfile::with(['user', 'verifications'])
                ->where('verification_status', 'pending')->latest()->limit(5)->get()
                ->each(function (ProviderProfile $provider) {
                    $provider->setAttribute('safe_photo_url', $this->resolvePhotoUrl($provider->profile_photo_path, $provider->profile_photo_disk));
                })
            : collect();
        $recentBookings = $stats['bookings'] > 0
            ? Booking::query()
                ->leftJoin('users as customers', 'customers.id', '=', 'bookings.customer_id')
                ->leftJoin('service_requests', 'service_requests.id', '=', 'bookings.service_request_id')
                ->leftJoin('service_categories', 'service_categories.id', '=', 'service_requests.service_category_id')
                ->select([
                    'bookings.id',
                    'bookings.status',
                    'bookings.scheduled_at',
                    'bookings.created_at',
                    'customers.name as customer_name',
                    'service_categories.name as category_name',
                    'service_requests.description as request_description',
                ])
                ->orderByDesc('bookings.created_at')
                ->orderByDesc('bookings.id')
                ->limit(5)
                ->get()
            : collect();
        $activities = $this->recentActivity();

        $adminPendingCount = $stats['pending_verifications'];
        $adminOpenTicketsCount = $stats['open_disputes'];
        $adminUnreadCount = (int) ($totals->unread_notifications ?? 0);

        return view('admin.dashboard', compact(
            'stats', 'chart', 'chartPoints', 'chartMax', 'categories', 'categoryTotal', 'donutBackground',
            'pendingProviders', 'recentBookings', 'activities',
            'adminPendingCount', 'adminOpenTicketsCount', 'adminUnreadCount'
        ));
    }

    private function resolvePhotoUrl(?string $path, ?string $disk): ?string
    {
        if (! $path) {
            return null;
        }

        $targetDisk = $disk ?: 'public';
        if (! config("filesystems.disks.{$targetDisk}")) {
            return null;
        }

        try {
            return Storage::disk($targetDisk)->url($path);
        } catch (\Throwable) {
            return null;
        }
    }

    private function changePercent(float $current, float $previous): int
    {
        if ($previous <= 0) return $current > 0 ? 100 : 0;
        return (int) round((($current - $previous) / $previous) * 100);
    }

    private function recentActivity(): Collection
    {
        $rows = DB::select(
            "SELECT * FROM (SELECT 'provider' AS kind, COALESCE(u.name, 'Deleted account') AS label, COALESCE(p.profession, '') AS detail, 0.00 AS amount, 0 AS rating, p.created_at AS sort_at FROM provider_profiles p LEFT JOIN users u ON u.id = p.user_id WHERE p.verification_status = 'pending' ORDER BY p.created_at DESC LIMIT 3) AS a1
            UNION ALL
            SELECT * FROM (SELECT 'customer' AS kind, COALESCE(u.name, '') AS label, '' AS detail, 0.00 AS amount, 0 AS rating, u.created_at AS sort_at FROM users u WHERE u.role = 'customer' ORDER BY u.created_at DESC LIMIT 3) AS a2
            UNION ALL
            SELECT * FROM (SELECT 'request' AS kind, COALESCE(c.name, 'Local service') AS label, COALESCE(sr.city, '') AS detail, 0.00 AS amount, 0 AS rating, sr.created_at AS sort_at FROM service_requests sr LEFT JOIN service_categories c ON c.id = sr.service_category_id ORDER BY sr.created_at DESC LIMIT 3) AS a3
            UNION ALL
            SELECT * FROM (SELECT 'payment' AS kind, '' AS label, '' AS detail, COALESCE(pay.amount, 0.00) AS amount, 0 AS rating, COALESCE(pay.paid_at, pay.created_at) AS sort_at FROM payments pay WHERE pay.status = 'paid' ORDER BY pay.created_at DESC LIMIT 2) AS a4
            UNION ALL
            SELECT * FROM (SELECT 'review' AS kind, COALESCE(u.name, 'Professional') AS label, '' AS detail, 0.00 AS amount, COALESCE(r.rating, 0) AS rating, r.created_at AS sort_at FROM reviews r LEFT JOIN provider_profiles pp ON pp.id = r.provider_profile_id LEFT JOIN users u ON u.id = pp.user_id ORDER BY r.created_at DESC LIMIT 2) AS a5
            UNION ALL
            SELECT * FROM (SELECT 'ticket' AS kind, COALESCE(t.topic, '') AS label, '' AS detail, 0.00 AS amount, 0 AS rating, t.created_at AS sort_at FROM support_tickets t WHERE t.status IN ('open', 'in_progress') ORDER BY t.created_at DESC LIMIT 2) AS a6"
        );

        return collect($rows)->map(function ($row) {
            $at = $row->sort_at ? Carbon::parse($row->sort_at) : null;

            return match ($row->kind) {
                'provider' => [
                    'icon' => 'shield-check',
                    'kind' => 'success',
                    'title' => 'Provider verification',
                    'detail' => ($row->label ?: 'Deleted account') . ' (' . $row->detail . ')',
                    'at' => $at,
                    'url' => route('admin.providers.index', ['status' => 'pending']),
                ],
                'customer' => [
                    'icon' => 'user-round',
                    'kind' => 'blue',
                    'title' => 'New customer registered',
                    'detail' => $row->label . ' · Customer',
                    'at' => $at,
                    'url' => route('admin.users.index'),
                ],
                'request' => [
                    'icon' => 'clipboard-list',
                    'kind' => 'amber',
                    'title' => 'New booking request',
                    'detail' => ($row->label ?: 'Local service') . ' · ' . $row->detail,
                    'at' => $at,
                    'url' => route('admin.bookings.index'),
                ],
                'payment' => [
                    'icon' => 'credit-card',
                    'kind' => 'purple',
                    'title' => 'Payment received',
                    'detail' => 'GH₵ ' . number_format((float) $row->amount, 2),
                    'at' => $at,
                    'url' => route('admin.payments.index'),
                ],
                'review' => [
                    'icon' => 'star',
                    'kind' => 'amber',
                    'title' => 'New customer review',
                    'detail' => $row->rating . ' stars · ' . ($row->label ?: 'Professional'),
                    'at' => $at,
                    'url' => route('admin.reports.index'),
                ],
                default => [
                    'icon' => 'circle-alert',
                    'kind' => 'red',
                    'title' => 'Open support issue',
                    'detail' => $row->label ?: 'Customer support request',
                    'at' => $at,
                    'url' => route('admin.support.index'),
                ],
            };
        })->sortByDesc(fn ($item) => $item['at']?->getTimestamp() ?? 0)->take(6)->values();
    }
}
