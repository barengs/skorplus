<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VisitorLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'visitor_hash',
        'visit_type',
        'page_key',
        'path',
        'title',
        'course_id',
        'ip_address',
        'user_agent',
        'visited_date',
    ];

    protected function casts(): array
    {
        return [
            'visited_date' => 'date',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * Record a page or course view only for unregistered (guest) visitors.
     */
    public static function recordGuestVisit(
        Request $request,
        string $visitType,
        string $pageKey,
        string $path,
        ?string $title = null,
        ?int $courseId = null,
    ): ?self {
        if (auth('api')->user() !== null || $request->user() !== null) {
            return null;
        }

        try {
            $ip = $request->ip() ?? '0.0.0.0';
            $userAgent = substr((string) $request->userAgent(), 0, 500);
            $visitorHash = hash('sha256', $ip.'|'.substr($userAgent, 0, 250));

            return self::create([
                'visitor_hash' => $visitorHash,
                'visit_type' => $visitType,
                'page_key' => $pageKey,
                'path' => substr($path, 0, 255),
                'title' => $title !== null ? substr($title, 0, 255) : null,
                'course_id' => $courseId,
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'visited_date' => now()->toDateString(),
            ]);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Build guest visitor analytics summary for the Admin Dashboard.
     *
     * @return array{
     *     total_visits: int,
     *     unique_visitors: int,
     *     page_views: int,
     *     course_views: int,
     *     today_visits: int,
     *     today_unique_visitors: int,
     *     top_viewed_courses: array<int, array<string, mixed>>,
     *     recent_visits: array<int, array<string, mixed>>
     * }
     */
    public static function getAdminSummary(): array
    {
        try {
            $today = now()->toDateString();

            $totalVisits = self::count();
            $uniqueVisitors = (int) self::query()->distinct()->count('visitor_hash');
            $pageViews = self::where('visit_type', 'page')->count();
            $courseViews = self::where('visit_type', 'course')->count();
            $todayVisits = self::whereDate('visited_date', $today)->count();
            $todayUniqueVisitors = (int) self::whereDate('visited_date', $today)
                ->distinct()
                ->count('visitor_hash');

            $topViewedCourses = self::query()
                ->select(
                    'course_id',
                    DB::raw('MAX(title) as title'),
                    DB::raw('MAX(path) as path'),
                    DB::raw('COUNT(*) as views_count'),
                    DB::raw('COUNT(DISTINCT visitor_hash) as unique_visitors')
                )
                ->where('visit_type', 'course')
                ->whereNotNull('course_id')
                ->groupBy('course_id')
                ->orderByDesc('views_count')
                ->take(5)
                ->get()
                ->map(fn ($row): array => [
                    'course_id' => (int) $row->course_id,
                    'title' => $row->title ?? 'Kursus',
                    'path' => $row->path,
                    'views_count' => (int) $row->views_count,
                    'unique_visitors' => (int) $row->unique_visitors,
                ])
                ->values()
                ->all();

            $recentVisits = self::query()
                ->latest('id')
                ->take(8)
                ->get(['id', 'visit_type', 'page_key', 'path', 'title', 'course_id', 'visited_date', 'created_at'])
                ->map(fn (self $log): array => [
                    'id' => $log->id,
                    'visit_type' => $log->visit_type,
                    'page_key' => $log->page_key,
                    'path' => $log->path,
                    'title' => $log->title,
                    'course_id' => $log->course_id,
                    'visited_date' => $log->visited_date?->format('Y-m-d'),
                    'created_at' => $log->created_at?->toIso8601String(),
                ])
                ->values()
                ->all();

            return [
                'total_visits' => $totalVisits,
                'unique_visitors' => $uniqueVisitors,
                'page_views' => $pageViews,
                'course_views' => $courseViews,
                'today_visits' => $todayVisits,
                'today_unique_visitors' => $todayUniqueVisitors,
                'top_viewed_courses' => $topViewedCourses,
                'recent_visits' => $recentVisits,
            ];
        } catch (\Throwable) {
            return [
                'total_visits' => 0,
                'unique_visitors' => 0,
                'page_views' => 0,
                'course_views' => 0,
                'today_visits' => 0,
                'today_unique_visitors' => 0,
                'top_viewed_courses' => [],
                'recent_visits' => [],
            ];
        }
    }
}
