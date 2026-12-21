<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The articles of each version, in order: written again whenever the version's text changes.
 * `headings` are the titles and chapters the article belongs to, outermost first; `anchor` is the
 * fragment of its address, unique in its version.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transparency_rule_articles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('version_id')->constrained('transparency_rule_versions')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->json('headings');
            $table->string('label', 120);
            $table->string('number', 60)->nullable();
            $table->string('title', 200)->nullable();
            $table->text('body');
            $table->string('anchor', 150);
            $table->timestamps();

            $table->unique(['version_id', 'anchor']);
            $table->index(['version_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transparency_rule_articles');
    }
};
