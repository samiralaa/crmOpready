<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a qualified lead went: its organization, contact and deal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_leads', function (Blueprint $table): void {
            $table->foreignId('organization_id')->nullable()->index()->constrained('organizations')->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->index()->constrained('contacts')->nullOnDelete();
            $table->foreignId('deal_id')->nullable()->index()->constrained('crm_deals')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('crm_leads', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('deal_id');
            $table->dropConstrainedForeignId('contact_id');
            $table->dropConstrainedForeignId('organization_id');
        });
    }
};
