<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The optional PDF of a version's certified or registered copy: only its path in the core's
 * private store and its size, never its name nor an address of the store.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transparency_rule_versions', function (Blueprint $table): void {
            $table->string('copy_path', 255)->nullable();
            $table->unsignedInteger('copy_bytes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transparency_rule_versions', function (Blueprint $table): void {
            $table->dropColumn(['copy_path', 'copy_bytes']);
        });
    }
};
