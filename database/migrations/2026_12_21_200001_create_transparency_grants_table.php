<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Public grants and aid the association received. Amounts are whole euro cents (no currency per
 * row: the association's accounts are in euros), so nothing is ever added up as a float. The
 * resolution is a document of the archive; deleting that document only drops the link.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transparency_grants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('grantor', 150);
            $table->string('purpose', 250);
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('awarded_cents');
            $table->unsignedBigInteger('received_cents')->nullable();
            $table->foreignUuid('resolution_document_id')->nullable()->constrained('transparency_documents')->nullOnDelete();
            $table->timestamps();

            $table->index(['year', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transparency_grants');
    }
};
