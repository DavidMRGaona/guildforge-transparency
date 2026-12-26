<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A grant of the portal may follow one kept by another module, which says its amounts (core#1026).
 * Its id there goes with the module that gave it, and is in the portal once at most. What was given
 * back is new for the ones written by hand too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transparency_grants', function (Blueprint $table): void {
            $table->unsignedBigInteger('returned_cents')->nullable();
            $table->string('source_module', 100)->nullable();
            $table->string('source_grant_id', 191)->nullable();
            // What was received is said here, and not by the source
            $table->boolean('received_by_hand')->default(false);
            // When its amounts were last read, though they were the same
            $table->timestamp('source_read_at')->nullable();
            // Since when the source says it is not awarded any more: out of the portal, and kept
            $table->timestamp('source_withdrawn_at')->nullable();

            $table->unique(['source_module', 'source_grant_id'], 'transparency_grants_source_unique');
        });
    }

    public function down(): void
    {
        Schema::table('transparency_grants', function (Blueprint $table): void {
            $table->dropUnique('transparency_grants_source_unique');
        });
        Schema::table('transparency_grants', function (Blueprint $table): void {
            $table->dropColumn(['returned_cents', 'source_module', 'source_grant_id', 'received_by_hand', 'source_read_at', 'source_withdrawn_at']);
        });
    }
};
