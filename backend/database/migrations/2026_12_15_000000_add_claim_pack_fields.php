<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a Malaysian fire insurer asks for with a claim, kept with the claim so it can be sent in one go:
 * the police report, the Bomba fire report (SLKK), when the insurer was told, the cause, and the papers
 * (reports, invoices, quotations). The policy also keeps the full value of what it covers, for the average clause.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('insurance_policies', function (Blueprint $table) {
            $table->string('insured_name', 160)->nullable()->after('insurer');
            $table->decimal('property_value', 14, 2)->nullable()->after('sum_insured');
        });
        Schema::table('loss_claims', function (Blueprint $table) {
            $table->string('cause', 160)->nullable()->after('what_happened');
            $table->boolean('premises_occupied')->nullable()->after('cause');
            $table->string('police_station', 120)->nullable();
            $table->string('police_report_no', 60)->nullable();
            $table->string('bomba_station', 120)->nullable();
            $table->string('bomba_report_no', 60)->nullable();
            $table->date('insurer_notified_on')->nullable();
            $table->string('insurer_claim_no', 60)->nullable();
            $table->string('other_insurance', 255)->nullable();
        });
        Schema::create('loss_claim_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loss_claim_id')->constrained('loss_claims')->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('path');
            $table->string('original_name', 255);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loss_claim_documents');
        Schema::table('loss_claims', function (Blueprint $table) {
            $table->dropColumn(['cause', 'premises_occupied', 'police_station', 'police_report_no', 'bomba_station', 'bomba_report_no', 'insurer_notified_on', 'insurer_claim_no', 'other_insurance']);
        });
        Schema::table('insurance_policies', function (Blueprint $table) {
            $table->dropColumn(['insured_name', 'property_value']);
        });
    }
};
