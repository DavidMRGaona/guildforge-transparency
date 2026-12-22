<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When what members read of each record last changed: the portal's «Actualizado el …»
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transparency_documents', function (Blueprint $table): void {
            $table->timestamp('visible_changed_at')->nullable();
        });
        Schema::table('transparency_rule_versions', function (Blueprint $table): void {
            $table->timestamp('visible_changed_at')->nullable();
        });
        Schema::table('transparency_board_members', function (Blueprint $table): void {
            $table->timestamp('visible_changed_at')->nullable();
        });
        Schema::table('transparency_assemblies', function (Blueprint $table): void {
            $table->timestamp('visible_changed_at')->nullable();
        });
        Schema::table('transparency_grants', function (Blueprint $table): void {
            $table->timestamp('visible_changed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transparency_documents', function (Blueprint $table): void {
            $table->dropColumn('visible_changed_at');
        });
        Schema::table('transparency_rule_versions', function (Blueprint $table): void {
            $table->dropColumn('visible_changed_at');
        });
        Schema::table('transparency_board_members', function (Blueprint $table): void {
            $table->dropColumn('visible_changed_at');
        });
        Schema::table('transparency_assemblies', function (Blueprint $table): void {
            $table->dropColumn('visible_changed_at');
        });
        Schema::table('transparency_grants', function (Blueprint $table): void {
            $table->dropColumn('visible_changed_at');
        });
    }
};
