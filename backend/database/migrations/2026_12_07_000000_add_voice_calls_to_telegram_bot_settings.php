<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The AI call (the same idea as BossBuddy's /call): a Groq key for speech to text and a natural English voice,
 * and the fire brigade contact the "Call Bomba" button rings through Telegram.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_bot_settings', function (Blueprint $table): void {
            $table->text('groq_api_key')->nullable()->after('claude_model');
            $table->string('brigade_chat_id', 100)->nullable()->after('default_chat_id');
            $table->string('brigade_name', 120)->nullable()->after('brigade_chat_id');
        });
    }

    public function down(): void
    {
        Schema::table('telegram_bot_settings', fn (Blueprint $table) => $table->dropColumn(['groq_api_key', 'brigade_chat_id', 'brigade_name']));
    }
};
