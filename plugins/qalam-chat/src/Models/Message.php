<?php

namespace QalamChat\Models;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'qalam_chat_messages';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sources' => 'array'];
    }

    public function toClient(): array
    {
        return ['id' => $this->id, 'role' => $this->role, 'body' => $this->body, 'sources' => (array) $this->sources];
    }
}
