<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The association's general assemblies. `held_at` is an instant in the storage zone; the place, the
 * link of an online one (at least one of them) and the agenda are plain text. The notice is a
 * document of the archive: deleting it leaves the assembly without one. `schedule_sequence` counts
 * the changes of date, time and place, so personal calendars that import it again take it as updated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transparency_assemblies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 20);
            $table->dateTime('held_at');
            $table->string('place', 200)->nullable();
            $table->string('online_url', 500)->nullable();
            // A JSON list of plain lines (the model's `array` cast), in a plain text column
            $table->text('agenda');
            $table->foreignUuid('notice_document_id')->nullable()->constrained('transparency_documents')->nullOnDelete();
            $table->string('status', 20);
            $table->unsignedInteger('schedule_sequence')->default(0);
            $table->timestamps();

            $table->index(['status', 'held_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transparency_assemblies');
    }
};
