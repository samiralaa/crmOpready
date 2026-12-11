<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which company owns each WhatsApp phone number, so the one platform webhook
 * can hand every incoming message to the right tenant database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messaging_routes', function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id');
            $table->string('channel_type')->default('whatsapp');
            $table->string('external_id')->unique(); // WhatsApp phone_number_id
            $table->text('app_secret')->nullable();   // encrypted; verifies webhook signatures
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnUpdate()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messaging_routes');
    }
};
