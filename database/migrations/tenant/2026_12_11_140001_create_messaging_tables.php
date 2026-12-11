<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp: the company's number(s), conversations with customers, messages
 * and the message templates approved by Meta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messaging_channels', function (Blueprint $table): void {
            $table->id();
            $table->string('type')->default('whatsapp');
            $table->string('name');
            $table->string('driver')->default('fake');          // fake (demo) | meta (Cloud API)
            $table->string('phone_number_id')->nullable()->unique();
            $table->string('display_phone')->nullable();
            $table->string('waba_id')->nullable();
            $table->text('access_token')->nullable();           // encrypted
            $table->text('app_secret')->nullable();             // encrypted
            $table->string('default_country_code', 4)->default('966');
            $table->boolean('auto_create_lead')->default(true);
            $table->foreignId('default_owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('channel_id')->constrained('messaging_channels')->cascadeOnDelete();
            $table->string('wa_id', 32);                         // customer number, digits only
            $table->string('contact_name')->nullable();
            $table->foreignId('lead_id')->nullable()->constrained('crm_leads')->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('status')->default('open')->index();  // open | closed
            $table->unsignedInteger('unread_count')->default(0);
            $table->text('last_message_preview')->nullable();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamp('last_inbound_at')->nullable();
            $table->timestamps();

            $table->unique(['channel_id', 'wa_id']);
        });

        Schema::create('messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 3);                      // in | out
            $table->string('type')->default('text');             // text, template, image, document, audio, video, location, ...
            $table->text('body')->nullable();
            $table->string('media_id')->nullable();
            $table->string('media_mime')->nullable();
            $table->string('media_name')->nullable();
            $table->string('template_name')->nullable();
            $table->string('external_id')->nullable()->unique(); // wamid
            $table->string('status')->default('queued');         // queued, sent, delivered, read, failed, received
            $table->text('error')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
        });

        Schema::create('whatsapp_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('channel_id')->constrained('messaging_channels')->cascadeOnDelete();
            $table->string('name');
            $table->string('language', 16);
            $table->string('category')->nullable();
            $table->string('status')->default('APPROVED');
            $table->text('body')->nullable();
            $table->unsignedSmallInteger('variables')->default(0);
            $table->timestamps();

            $table->unique(['channel_id', 'name', 'language']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_templates');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('messaging_channels');
    }
};
