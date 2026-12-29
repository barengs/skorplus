<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class News extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    protected $fillable = [
        'author_id',
        'title',
        'slug',
        'excerpt',
        'content',
        'cover_image',
        'status',
        'published_at',
    ];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * Scope query to publicly visible published news items.
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    /**
     * Scope query to latest published news items ordered by publish date.
     */
    public function scopeLatestPublished(Builder $query): Builder
    {
        return $query->published()
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    /**
     * Generate a unique URL-safe slug from a custom slug or title.
     */
    public static function resolveUniqueSlug(string $title, ?string $customSlug = null, ?int $ignoreId = null): string
    {
        $source = ($customSlug !== null && trim($customSlug) !== '') ? $customSlug : $title;
        $base = Str::slug($source);

        if ($base === '') {
            $base = 'berita';
        }

        $slug = $base;
        $counter = 2;

        while (
            self::query()
                ->where('slug', $slug)
                ->when($ignoreId !== null, fn (Builder $q): Builder => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
