<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LiveChatConversation extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'guest_token',
        'visitor_name',
        'visitor_email',
        'visitor_phone',
        'status',
        'assigned_admin_id',
        'last_message_at',
        'unread_for_admin',
        'unread_for_user',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'unread_for_admin' => 'integer',
            'unread_for_user' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_admin_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(LiveChatMessage::class, 'conversation_id')->orderBy('id');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(LiveChatMessage::class, 'conversation_id')->latestOfMany('id');
    }
}
