<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Items members propose to the board for an agenda, with its written answer. The assembly each one
 * was sent for, if any, is kept twice: linked while it exists, and by its kind, date and
 * status, so a proposal still says which it was once the assembly is deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transparency_agenda_proposals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Whose it is: anonymizing the account deletes its proposals, and so does deleting it for good
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            // As long as an item of the agenda
            $table->string('point', 300);
            $table->text('reason');
            $table->foreignUuid('assembly_id')->nullable()->index()->constrained('transparency_assemblies')->nullOnDelete();
            $table->string('assembly_kind', 20)->nullable();
            $table->dateTime('assembly_held_at')->nullable();
            $table->string('assembly_status', 20)->nullable();
            $table->string('status', 16)->default('pending');
            $table->text('response')->nullable();
            // Who closed it: kept as an id only, read as a public name when shown
            $table->foreignUuid('closed_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transparency_agenda_proposals');
    }
};
