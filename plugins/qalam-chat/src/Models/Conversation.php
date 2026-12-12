<?php

namespace QalamChat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Conversation extends Model
{
    protected $table = 'qalam_chat_conversations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (Conversation $c) => $c->token ??= Str::random(40));
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    public static function statuses(): array
    {
        return collect(['bot', 'waiting', 'answered', 'closed'])->mapWithKeys(fn ($s) => [$s => __('qalam-chat::messages.status_'.$s)])->all();
    }

    public function add(string $role, string $body, array $sources = [], ?int $userId = null): Message
    {
        $message = $this->messages()->create(['role' => $role, 'body' => $body, 'sources' => $sources ?: null, 'user_id' => $userId, 'created_at' => now()]);
        $this->forceFill(['last_message_at' => now()])->save();

        return $message;
    }
}
