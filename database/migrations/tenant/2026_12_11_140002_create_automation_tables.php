<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Automation rules ("when X happens and Y is true, do Z") and their run log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automation_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->string('doctype')->nullable();       // null for WhatsApp triggers
            $table->string('trigger');                   // created | updated | status_changed | whatsapp_received
            $table->string('trigger_value')->nullable(); // e.g. the status a record changed to
            $table->json('conditions')->nullable();
            $table->json('actions');
            $table->json('state')->nullable();           // e.g. round-robin position
            $table->unsignedInteger('run_count')->default(0);
            $table->timestamp('last_run_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'trigger']);
        });

        Schema::create('automation_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rule_id')->constrained('automation_rules')->cascadeOnDelete();
            $table->string('doctype')->nullable();
            $table->unsignedBigInteger('record_id')->nullable();
            $table->string('status');                    // done | skipped | failed
            $table->text('message')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['rule_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_runs');
        Schema::dropIfExists('automation_rules');
    }
};
