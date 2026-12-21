<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Minutes are pending until `approved_on` (a calendar day) is set; other documents never get one.
 * Minutes may name the assembly they record and the assembly that approved them: deleting either
 * assembly only unlinks it, and the approval keeps its day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transparency_documents', function (Blueprint $table): void {
            $table->date('approved_on')->nullable();
            $table->foreignUuid('assembly_id')->nullable()->index()->constrained('transparency_assemblies')->nullOnDelete();
            $table->foreignUuid('approving_assembly_id')->nullable()->index()->constrained('transparency_assemblies')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transparency_documents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('approving_assembly_id');
            $table->dropConstrainedForeignId('assembly_id');
            $table->dropColumn('approved_on');
        });
    }
};
