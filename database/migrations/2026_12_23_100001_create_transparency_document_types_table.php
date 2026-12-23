<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The association's own types of document and, of the platform's, only what was changed: a null name,
 * place or way of sorting is the platform's. Without rows the archive is as it always was, and
 * `transparency_documents.type` keeps its key as it is.
 */
return new class extends Migration
{
    /** The types the version before this one can read */
    private const array PLATFORM = ['minutes', 'notices', 'annual_accounts', 'budget', 'activity_report', 'other'];

    public function up(): void
    {
        Schema::create('transparency_document_types', function (Blueprint $table): void {
            $table->string('key', 30)->primary();
            $table->string('name', 60)->nullable();
            $table->string('group_name', 60)->nullable();
            $table->boolean('by_fiscal_year')->nullable();
            $table->unsignedSmallInteger('position')->nullable();
            $table->boolean('in_use')->default(true);
            $table->timestamps();
        });
    }

    /** The version before fails on a type it does not know: those documents become «Otro documento» */
    public function down(): void
    {
        DB::table('transparency_documents')
            ->whereNotIn('type', self::PLATFORM)
            ->update(['type' => 'other', 'fiscal_year' => null]);

        Schema::dropIfExists('transparency_document_types');
    }
};
