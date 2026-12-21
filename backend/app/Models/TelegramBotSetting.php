<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class TelegramBotSetting extends Model
{
    protected $fillable = ['name', 'bot_token', 'webhook_secret', 'gemini_api_key', 'gemini_model', 'ai_provider', 'anthropic_api_key', 'claude_model', 'groq_api_key', 'default_chat_id', 'brigade_chat_id', 'brigade_name', 'is_active', 'tested_at', 'updated_by'];

    protected $hidden = ['bot_token', 'webhook_secret', 'gemini_api_key', 'anthropic_api_key', 'groq_api_key'];

    protected function casts(): array
    {
        return [
            'bot_token' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'gemini_api_key' => 'encrypted',
            'anthropic_api_key' => 'encrypted',
            'groq_api_key' => 'encrypted',
            'is_active' => 'boolean',
            'tested_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
