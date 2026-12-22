<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The last calendar day, included, on which members' proposals for the agenda go to this assembly;
 * null when the board set none, and they do until it starts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transparency_assemblies', function (Blueprint $table): void {
            $table->date('proposals_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transparency_assemblies', function (Blueprint $table): void {
            $table->dropColumn('proposals_until');
        });
    }
};
