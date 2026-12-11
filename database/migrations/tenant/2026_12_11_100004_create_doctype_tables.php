<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables used by the DocType engine inside every tenant database.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Last number issued per naming-series prefix (e.g. "LEAD-2026-").
        Schema::create('naming_series', function (Blueprint $table): void {
            $table->string('prefix')->primary();
            $table->unsignedBigInteger('current')->default(0);
            $table->timestamps();
        });

        // The customer's changes layered on top of our shipped definitions
        // (a new label, a hidden field...). Our updates never overwrite them.
        Schema::create('doctype_customizations', function (Blueprint $table): void {
            $table->id();
            $table->string('doctype');
            $table->string('field')->nullable();
            $table->string('property');
            $table->json('value')->nullable();
            $table->timestamps();

            $table->unique(['doctype', 'field', 'property']);
        });

        // Fields the customer adds; values are stored in the record's `custom` JSONB column.
        Schema::create('custom_fields', function (Blueprint $table): void {
            $table->id();
            $table->string('doctype');
            $table->string('name');
            $table->string('type');
            $table->json('label');
            $table->json('options')->nullable();
            $table->boolean('required')->default(false);
            $table->boolean('in_list')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['doctype', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_fields');
        Schema::dropIfExists('doctype_customizations');
        Schema::dropIfExists('naming_series');
    }
};
