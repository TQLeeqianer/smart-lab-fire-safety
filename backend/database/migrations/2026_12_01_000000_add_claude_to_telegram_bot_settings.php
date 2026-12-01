<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_bot_settings', function (Blueprint $table): void {
            $table->string('ai_provider', 20)->default('claude')->after('gemini_model');
            $table->text('anthropic_api_key')->nullable()->after('ai_provider');
            $table->string('claude_model')->default('claude-opus-5-5')->after('anthropic_api_key');
        });
    }

    public function down(): void
    {
        Schema::table('telegram_bot_settings', fn (Blueprint $table) => $table->dropColumn(['ai_provider', 'anthropic_api_key', 'claude_model']));
    }
};
