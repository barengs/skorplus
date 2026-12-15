<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LandingPromo extends Model
{
    protected $guarded = ['id'];

    protected $appends = ['remaining_seconds'];

    protected function casts(): array
    {
        return [
            'countdown_seconds' => 'integer',
            'is_active' => 'boolean',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * Ensure active countdown promos have a persisted expiration timestamp.
     */
    public function ensureEndsAtInitialized(): self
    {
        if ($this->exists && (int) $this->countdown_seconds > 0 && $this->ends_at === null) {
            $this->ends_at = now()->addSeconds((int) $this->countdown_seconds);
            $this->saveQuietly();
        }

        return $this;
    }

    public function getRemainingSecondsAttribute(): int
    {
        if ((int) $this->countdown_seconds <= 0) {
            return 0;
        }

        if ($this->ends_at !== null) {
            return (int) max(0, $this->ends_at->getTimestamp() - now()->getTimestamp());
        }

        return (int) $this->countdown_seconds;
    }
}
