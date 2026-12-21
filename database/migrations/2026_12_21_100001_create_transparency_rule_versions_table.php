<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versions of the statutes and the internal rules. `in_force_kind` and `proposed_kind` hold the
 * kind only while the version is in force or proposed, and are unique: the table itself keeps one
 * of each per kind (several nulls are allowed by PostgreSQL and SQLite alike). Names are unique per
 * kind, so the panel and the portal tell versions apart by them. Dates are calendar
 * days; the pasted text is kept as written so it can be edited again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transparency_rule_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 20);
            $table->string('status', 20);
            $table->string('name', 120);
            $table->text('source_text');
            $table->string('in_force_kind', 20)->nullable()->unique();
            $table->string('proposed_kind', 20)->nullable()->unique();
            $table->date('assembly_on')->nullable();
            $table->date('approved_on')->nullable();
            $table->date('registered_on')->nullable();
            $table->date('repealed_on')->nullable();
            $table->timestamps();

            $table->index(['kind', 'status']);
            $table->unique(['kind', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transparency_rule_versions');
    }
};
