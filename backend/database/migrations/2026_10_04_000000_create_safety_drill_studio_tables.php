<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('floor_plan_zones', function (Blueprint $table): void {
            $table->string('zone_type')->default('Operational')->index();
        });

        Schema::create('safety_drills', function (Blueprint $table): void {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('area_id')->constrained()->restrictOnDelete();
            $table->foreignId('floor_plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('alert_event_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('scenario');
            $table->string('status')->default('Draft');
            $table->string('source')->default('simulation');
            $table->json('scenario_snapshot');
            $table->json('training_profile_snapshot');
            $table->json('scorecard_snapshot')->nullable();
            $table->unsignedTinyInteger('demo_rating')->nullable();
            $table->text('resolution_outcome')->nullable();
            $table->text('resolution_remarks')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['area_id', 'status']);
        });

        Schema::create('safety_drill_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('safety_drill_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('code');
            $table->string('title');
            $table->text('safety_note')->nullable();
            $table->boolean('required')->default(true);
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status')->default('Pending');
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('outcome_note')->nullable();
            $table->timestamps();
            $table->unique(['safety_drill_id', 'code']);
            $table->index(['safety_drill_id', 'status']);
            $table->index(['assigned_to', 'status']);
        });

        Schema::create('safety_drill_task_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('safety_drill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('safety_drill_task_id')->constrained()->cascadeOnDelete();
            $table->string('previous_status')->nullable();
            $table->string('new_status');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at');
            $table->text('note_snapshot')->nullable();
            $table->timestamps();
            $table->index(['safety_drill_id', 'occurred_at']);
            $table->index(['safety_drill_task_id', 'occurred_at']);
        });

        foreach (['drill.view', 'drill.respond', 'drill.manage'] as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission],
                ['created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')
            ->whereIn('name', ['drill.view', 'drill.respond', 'drill.manage'])
            ->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();

        Schema::dropIfExists('safety_drill_task_events');
        Schema::dropIfExists('safety_drill_tasks');
        Schema::dropIfExists('safety_drills');
        Schema::table('floor_plan_zones', fn (Blueprint $table) => $table->dropColumn('zone_type'));
    }
};
