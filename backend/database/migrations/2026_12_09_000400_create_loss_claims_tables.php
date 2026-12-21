<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * After a fire: the insurance policy, and one claim per incident with every item in the room checked one by one
 * (destroyed, repairable, fine or used up). Values are copied when the claim starts, so later edits to the
 * equipment list do not change a claim already sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insurance_policies', function (Blueprint $table) {
            $table->id();
            $table->string('insurer', 160);
            $table->string('policy_number', 80);
            $table->decimal('sum_insured', 14, 2)->default(0);
            $table->decimal('excess', 12, 2)->default(0);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('contact', 160)->nullable();
            $table->timestamps();
        });

        Schema::create('loss_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_event_id')->nullable()->constrained('alert_events')->nullOnDelete();
            $table->foreignId('area_id')->nullable()->constrained('areas')->nullOnDelete();
            $table->foreignId('insurance_policy_id')->nullable()->constrained('insurance_policies')->nullOnDelete();
            $table->string('status', 20)->default('Checking');
            $table->dateTime('incident_at')->nullable();
            $table->text('what_happened')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('submitted_at')->nullable();
            $table->decimal('settled_amount', 14, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('loss_claim_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loss_claim_id')->constrained('loss_claims')->cascadeOnDelete();
            $table->foreignId('asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->string('name', 255);
            $table->string('kind', 160)->nullable();
            $table->string('asset_code', 60)->nullable();
            $table->text('contents')->nullable();
            $table->date('purchase_date')->nullable();
            $table->decimal('value', 14, 2)->default(0);
            $table->string('condition', 20)->default('unchecked');
            $table->decimal('repair_cost', 14, 2)->nullable();
            $table->string('note', 255)->nullable();
            $table->string('photo_path')->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('checked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loss_claim_items');
        Schema::dropIfExists('loss_claims');
        Schema::dropIfExists('insurance_policies');
    }
};
