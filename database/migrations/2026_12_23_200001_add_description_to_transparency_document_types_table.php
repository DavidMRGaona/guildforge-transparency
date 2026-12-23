<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What one of the association's own types is for, in its words, for whoever uploads documents. Types
 * saved before have none, and taking it back loses only what was written in it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transparency_document_types', function (Blueprint $table): void {
            $table->string('description', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transparency_document_types', function (Blueprint $table): void {
            $table->dropColumn('description');
        });
    }
};
