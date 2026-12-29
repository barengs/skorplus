<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\News;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminNewsController extends Controller
{
    /**
     * List all news articles (draft and published) for admin CMS.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdmin();

        $query = News::with('author:id,name')
            ->orderByRaw('COALESCE(published_at, created_at) DESC')
            ->orderByDesc('id');

        if ($request->filled('status') && in_array($request->string('status')->toString(), [News::STATUS_DRAFT, News::STATUS_PUBLISHED], true)) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());
            $query->where(function ($q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('excerpt', 'like', "%{$search}%");
            });
        }

        return response()->json($query->get());
    }

    /**
     * Store a new news article.
     */
    public function store(Request $request): JsonResponse
    {
        $admin = $this->authorizeAdmin();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'content' => ['required', 'string'],
            'cover_image' => [
                'nullable',
                'string',
                'max:2048',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== null && $value !== '' && ! $this->isSafeImageUrl((string) $value)) {
                        $fail('URL gambar sampul harus berupa path relatif (/) atau URL http/https yang valid.');
                    }
                },
            ],
            'status' => ['required', Rule::in([News::STATUS_DRAFT, News::STATUS_PUBLISHED])],
            'published_at' => ['nullable', 'date'],
        ]);

        $status = $validated['status'];
        $publishedAt = $validated['published_at'] ?? null;

        if ($status === News::STATUS_PUBLISHED && empty($publishedAt)) {
            $publishedAt = now();
        }

        $news = News::create([
            'author_id' => $admin->id,
            'title' => trim($validated['title']),
            'slug' => News::resolveUniqueSlug($validated['title'], $validated['slug'] ?? null),
            'excerpt' => isset($validated['excerpt']) ? trim($validated['excerpt']) : null,
            'content' => $validated['content'],
            'cover_image' => ! empty($validated['cover_image']) ? trim($validated['cover_image']) : null,
            'status' => $status,
            'published_at' => $publishedAt,
        ]);

        AuditLog::record(
            'CREATE_NEWS',
            "Menambahkan berita '{$news->title}' ({$news->status}).",
            'news',
            $news
        );

        return response()->json([
            'message' => 'Berita berhasil ditambahkan.',
            'news' => $news->load('author:id,name'),
        ], 201);
    }

    /**
     * Show a single news article for editing in admin CMS.
     */
    public function show(News $news): JsonResponse
    {
        $this->authorizeAdmin();

        return response()->json($news->load('author:id,name'));
    }

    /**
     * Update an existing news article.
     */
    public function update(Request $request, News $news): JsonResponse
    {
        $this->authorizeAdmin();

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'content' => ['sometimes', 'required', 'string'],
            'cover_image' => [
                'nullable',
                'string',
                'max:2048',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== null && $value !== '' && ! $this->isSafeImageUrl((string) $value)) {
                        $fail('URL gambar sampul harus berupa path relatif (/) atau URL http/https yang valid.');
                    }
                },
            ],
            'status' => ['sometimes', 'required', Rule::in([News::STATUS_DRAFT, News::STATUS_PUBLISHED])],
            'published_at' => ['nullable', 'date'],
        ]);

        $title = isset($validated['title']) ? trim($validated['title']) : $news->title;
        $status = $validated['status'] ?? $news->status;

        $slug = $news->slug;
        if (array_key_exists('slug', $validated) && $validated['slug'] !== null && trim($validated['slug']) !== '') {
            if (trim($validated['slug']) !== $news->slug) {
                $slug = News::resolveUniqueSlug($title, $validated['slug'], $news->id);
            }
        } elseif ($title !== $news->title) {
            $slug = News::resolveUniqueSlug($title, null, $news->id);
        }

        $publishedAt = array_key_exists('published_at', $validated)
            ? $validated['published_at']
            : $news->published_at;

        if ($status === News::STATUS_PUBLISHED && empty($publishedAt)) {
            $publishedAt = now();
        }

        $news->update([
            'title' => $title,
            'slug' => $slug,
            'excerpt' => array_key_exists('excerpt', $validated)
                ? ($validated['excerpt'] !== null ? trim($validated['excerpt']) : null)
                : $news->excerpt,
            'content' => $validated['content'] ?? $news->content,
            'cover_image' => array_key_exists('cover_image', $validated)
                ? (! empty($validated['cover_image']) ? trim($validated['cover_image']) : null)
                : $news->cover_image,
            'status' => $status,
            'published_at' => $publishedAt,
        ]);

        AuditLog::record(
            'UPDATE_NEWS',
            "Memperbarui berita '{$news->title}' ({$news->status}).",
            'news',
            $news
        );

        return response()->json([
            'message' => 'Berita berhasil diperbarui.',
            'news' => $news->fresh()->load('author:id,name'),
        ]);
    }

    /**
     * Delete a news article.
     */
    public function destroy(News $news): JsonResponse
    {
        $this->authorizeAdmin();

        $title = $news->title;
        $news->delete();

        AuditLog::record(
            'DELETE_NEWS',
            "Menghapus berita '{$title}'.",
            'news'
        );

        return response()->json([
            'message' => 'Berita berhasil dihapus.',
        ]);
    }

    /**
     * Ensure the authenticated user has the admin role.
     */
    private function authorizeAdmin(): User
    {
        $user = auth('api')->user();
        if (! $user || ! $user->hasRole('admin')) {
            abort(403, 'Hanya Admin yang dapat mengelola berita.');
        }

        return $user;
    }

    /**
     * Allow only root-relative paths or http/https URLs for cover images.
     */
    private function isSafeImageUrl(string $url): bool
    {
        $trimmed = trim($url);

        if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) {
            return true;
        }

        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) && filter_var($trimmed, FILTER_VALIDATE_URL) !== false;
    }
}
