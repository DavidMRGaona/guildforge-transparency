<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The association's general assemblies. `held_at` is an instant in the storage zone; the place, the
 * link of an online one (at least one of them) and the agenda are plain text. The notice is a
 * document of the archive: deleting it leaves the assembly without one.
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
            // A JSON list of plain lines, kept as text so both databases search it alike
            $table->text('agenda');
            $table->foreignUuid('notice_document_id')->nullable()->constrained('transparency_documents')->nullOnDelete();
            $table->string('status', 20);
            $table->timestamps();

            $table->index(['status', 'held_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transparency_assemblies');
    }
};
