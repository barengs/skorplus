<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\News;
use App\Models\VisitorLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NewsController extends Controller
{
    /**
     * Return paginated list of published news articles.
     */
    public function index(Request $request): JsonResponse
    {
        VisitorLog::recordGuestVisit($request, 'page', 'news', '/berita', 'Semua Berita');

        $perPage = min(max((int) $request->query('per_page', 9), 1), 50);
        $query = News::latestPublished()
            ->with('author:id,name')
            ->select([
                'id',
                'author_id',
                'title',
                'slug',
                'excerpt',
                'cover_image',
                'status',
                'published_at',
                'created_at',
            ]);

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());
            $query->where(function ($q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('excerpt', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%");
            });
        }

        return response()->json($query->paginate($perPage));
    }

    /**
     * Return a single published news article by slug with related articles.
     */
    public function show(Request $request, string $slug): JsonResponse
    {
        $news = News::published()
            ->with('author:id,name')
            ->where('slug', $slug)
            ->firstOrFail();

        VisitorLog::recordGuestVisit($request, 'page', 'news_detail', '/berita/'.$news->slug, $news->title);

        $related = News::latestPublished()
            ->with('author:id,name')
            ->where('id', '!=', $news->id)
            ->select([
                'id',
                'author_id',
                'title',
                'slug',
                'excerpt',
                'cover_image',
                'status',
                'published_at',
                'created_at',
            ])
            ->take(3)
            ->get();

        return response()->json([
            'news' => $news,
            'related' => $related,
        ]);
    }
}
