<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the AI assistant concluded from a WhatsApp conversation, kept so the
 * same messages are not analysed (and paid for) twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation_insights', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('last_message_id')->nullable();
            $table->text('summary');
            $table->json('key_points')->nullable();
            $table->string('intent', 30)->nullable();
            $table->string('sentiment', 20)->nullable();
            $table->unsignedTinyInteger('score');
            $table->string('temperature', 10);
            $table->json('reasons')->nullable();
            $table->text('next_step')->nullable();
            $table->json('replies')->nullable();
            $table->string('language', 40)->nullable();
            $table->string('model', 80);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_insights');
    }
};
