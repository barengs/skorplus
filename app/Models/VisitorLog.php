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
        'agent_type',
        'agent_name',
        'device_type',
        'os_name',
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
     * Detect visitor agent classification (human browser, AI agent, or bot/crawler), device, and OS.
     *
     * @return array{agent_type: string, agent_name: string, device_type: string, os_name: string}
     */
    public static function detectAgent(?string $userAgent): array
    {
        $ua = trim((string) $userAgent);

        if ($ua === '') {
            return [
                'agent_type' => 'bot',
                'agent_name' => 'Unknown Bot',
                'device_type' => 'bot',
                'os_name' => 'Automated',
            ];
        }

        $aiAgents = [
            'GPTBot' => 'GPTBot',
            'ChatGPT-User' => 'ChatGPT-User',
            'OAI-SearchBot' => 'OAI-SearchBot',
            'ClaudeBot' => 'ClaudeBot',
            'Claude-Web' => 'Claude-Web',
            'Anthropic-AI' => 'Anthropic-AI',
            'PerplexityBot' => 'PerplexityBot',
            'Google-Extended' => 'Google-Extended',
            'Gemini' => 'Gemini',
            'CCBot' => 'CCBot',
            'Bytespider' => 'Bytespider',
            'Meta-ExternalAgent' => 'Meta-ExternalAgent',
            'Amazonbot' => 'Amazonbot',
            'Cohere-AI' => 'Cohere-AI',
            'YouBot' => 'YouBot',
            'Diffbot' => 'Diffbot',
            'DeepSeek' => 'DeepSeek',
        ];

        foreach ($aiAgents as $needle => $label) {
            if (stripos($ua, $needle) !== false) {
                return [
                    'agent_type' => 'ai_agent',
                    'agent_name' => $label,
                    'device_type' => 'bot',
                    'os_name' => 'Automated',
                ];
            }
        }

        $bots = [
            'Googlebot' => 'Googlebot',
            'Bingbot' => 'Bingbot',
            'DuckDuckBot' => 'DuckDuckBot',
            'Baiduspider' => 'Baiduspider',
            'YandexBot' => 'YandexBot',
            'WhatsApp' => 'WhatsApp',
            'TelegramBot' => 'TelegramBot',
            'HeadlessChrome' => 'HeadlessChrome',
            'Puppeteer' => 'Puppeteer',
            'Playwright' => 'Playwright',
            'Selenium' => 'Selenium',
            'curl' => 'cURL',
            'Wget' => 'Wget',
            'python-requests' => 'Python Requests',
            'Scrapy' => 'Scrapy',
            'Postman' => 'Postman',
        ];

        foreach ($bots as $needle => $label) {
            if (stripos($ua, $needle) !== false) {
                return [
                    'agent_type' => 'bot',
                    'agent_name' => $label,
                    'device_type' => 'bot',
                    'os_name' => 'Automated',
                ];
            }
        }

        if (preg_match('/bot|crawler|spider|scraper|headless/i', $ua)) {
            return [
                'agent_type' => 'bot',
                'agent_name' => 'Other Bot',
                'device_type' => 'bot',
                'os_name' => 'Automated',
            ];
        }

        $deviceType = 'desktop';
        if (preg_match('/ipad|tablet|playbook|silk|(android(?!.*mobi))/i', $ua)) {
            $deviceType = 'tablet';
        } elseif (preg_match('/mobile|iphone|ipod|android.*mobi|windows phone|blackberry/i', $ua)) {
            $deviceType = 'mobile';
        }

        $osName = 'Other';
        if (preg_match('/iphone|ipad|ipod/i', $ua)) {
            $osName = 'iOS';
        } elseif (stripos($ua, 'android') !== false) {
            $osName = 'Android';
        } elseif (stripos($ua, 'windows') !== false) {
            $osName = 'Windows';
        } elseif (preg_match('/macintosh|mac os x/i', $ua)) {
            $osName = 'macOS';
        } elseif (stripos($ua, 'linux') !== false) {
            $osName = 'Linux';
        }

        $agentName = 'Browser';
        if (preg_match('/edg\/|edge/i', $ua)) {
            $agentName = 'Edge';
        } elseif (preg_match('/opr\/|opera/i', $ua)) {
            $agentName = 'Opera';
        } elseif (stripos($ua, 'SamsungBrowser') !== false) {
            $agentName = 'Samsung Internet';
        } elseif (preg_match('/firefox|fxios/i', $ua)) {
            $agentName = 'Firefox';
        } elseif (preg_match('/chrome|crios/i', $ua)) {
            $agentName = 'Chrome';
        } elseif (stripos($ua, 'Safari') !== false) {
            $agentName = 'Safari';
        }

        return [
            'agent_type' => 'human',
            'agent_name' => $agentName,
            'device_type' => $deviceType,
            'os_name' => $osName,
        ];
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
            $agentInfo = self::detectAgent($userAgent);

            return self::create([
                'visitor_hash' => $visitorHash,
                'visit_type' => $visitType,
                'page_key' => $pageKey,
                'path' => substr($path, 0, 255),
                'title' => $title !== null ? substr($title, 0, 255) : null,
                'course_id' => $courseId,
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'agent_type' => $agentInfo['agent_type'],
                'agent_name' => $agentInfo['agent_name'],
                'device_type' => $agentInfo['device_type'],
                'os_name' => $agentInfo['os_name'],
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
     *     human_visits: int,
     *     ai_agent_visits: int,
     *     bot_visits: int,
     *     automated_visits: int,
     *     top_agents: array<int, array<string, mixed>>,
     *     device_breakdown: array<string, int>,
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

            $humanVisits = self::where('agent_type', 'human')->count();
            $aiAgentVisits = self::where('agent_type', 'ai_agent')->count();
            $botVisits = self::where('agent_type', 'bot')->count();

            $topAgents = self::query()
                ->select(
                    'agent_type',
                    DB::raw("COALESCE(agent_name, 'Browser') as agent_name"),
                    DB::raw('COUNT(*) as visits_count'),
                    DB::raw('COUNT(DISTINCT visitor_hash) as unique_visitors')
                )
                ->groupBy('agent_type', 'agent_name')
                ->orderByDesc('visits_count')
                ->take(6)
                ->get()
                ->map(fn ($row): array => [
                    'agent_type' => $row->agent_type,
                    'agent_name' => $row->agent_name,
                    'visits_count' => (int) $row->visits_count,
                    'unique_visitors' => (int) $row->unique_visitors,
                ])
                ->values()
                ->all();

            $deviceCounts = self::query()
                ->select('device_type', DB::raw('COUNT(*) as count'))
                ->groupBy('device_type')
                ->pluck('count', 'device_type');

            $deviceBreakdown = [
                'desktop' => (int) ($deviceCounts['desktop'] ?? 0),
                'mobile' => (int) ($deviceCounts['mobile'] ?? 0),
                'tablet' => (int) ($deviceCounts['tablet'] ?? 0),
                'bot' => (int) ($deviceCounts['bot'] ?? 0),
            ];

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
                ->get([
                    'id',
                    'visit_type',
                    'page_key',
                    'path',
                    'title',
                    'course_id',
                    'agent_type',
                    'agent_name',
                    'device_type',
                    'os_name',
                    'visited_date',
                    'created_at',
                ])
                ->map(fn (self $log): array => [
                    'id' => $log->id,
                    'visit_type' => $log->visit_type,
                    'page_key' => $log->page_key,
                    'path' => $log->path,
                    'title' => $log->title,
                    'course_id' => $log->course_id,
                    'agent_type' => $log->agent_type,
                    'agent_name' => $log->agent_name,
                    'device_type' => $log->device_type,
                    'os_name' => $log->os_name,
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
                'human_visits' => $humanVisits,
                'ai_agent_visits' => $aiAgentVisits,
                'bot_visits' => $botVisits,
                'automated_visits' => $aiAgentVisits + $botVisits,
                'top_agents' => $topAgents,
                'device_breakdown' => $deviceBreakdown,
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
                'human_visits' => 0,
                'ai_agent_visits' => 0,
                'bot_visits' => 0,
                'automated_visits' => 0,
                'top_agents' => [],
                'device_breakdown' => [
                    'desktop' => 0,
                    'mobile' => 0,
                    'tablet' => 0,
                    'bot' => 0,
                ],
                'top_viewed_courses' => [],
                'recent_visits' => [],
            ];
        }
    }
}
