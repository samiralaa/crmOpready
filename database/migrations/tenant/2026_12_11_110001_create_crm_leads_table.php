<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lead (عميل محتمل) — columns follow modules/CRM/DocTypes/lead.json.
 * Every DocType table has the same fixed columns: id, number, owner_id,
 * custom (JSONB), created_by, updated_by, timestamps and soft deletes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_leads', function (Blueprint $table): void {
            $table->id();
            $table->string('number')->unique();

            $table->string('full_name');
            $table->string('mobile', 32)->nullable()->unique();
            $table->string('email')->nullable();
            $table->string('company_name')->nullable();
            $table->string('source')->nullable()->index();
            $table->string('status')->default('new')->index();
            $table->text('notes')->nullable();

            $table->foreignId('owner_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->jsonb('custom')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // GIN (JSON search) indexes exist on PostgreSQL only.
            if (Schema::getConnection()->getDriverName() === 'pgsql') {
                $table->index('custom', 'crm_leads_custom_gin', 'gin');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_leads');
    }
};
