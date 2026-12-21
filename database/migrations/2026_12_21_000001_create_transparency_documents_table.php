<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The association's documents for its members. The file lives in the core's private store: only
 * its path (folder and random id), the kind read from its bytes and its size are kept, never the
 * uploaded name nor any address of the store. `document_date` is a calendar day; `fiscal_year` is
 * set only for accounts, budgets and activity reports.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transparency_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title', 200);
            $table->string('type', 30);
            $table->date('document_date');
            $table->unsignedSmallInteger('fiscal_year')->nullable();
            $table->string('description', 300)->nullable();
            $table->string('status', 20);
            $table->string('file_path');
            $table->string('file_kind', 10);
            $table->unsignedInteger('file_bytes');
            $table->timestamps();

            $table->index(['status', 'type']);
            $table->index('fiscal_year');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transparency_documents');
    }
};
