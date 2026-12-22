<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The second call of an assembly, an instant after the first one; null when it has none. The notices
 * keep the one members last heard of beside the rest. Those already there stay null in both tables,
 * so nothing has changed for anybody and nobody is told.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transparency_assemblies', function (Blueprint $table): void {
            $table->dateTime('second_call_at')->nullable();
        });

        Schema::table('transparency_assembly_notices', function (Blueprint $table): void {
            $table->dateTime('announced_second_call_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transparency_assembly_notices', function (Blueprint $table): void {
            $table->dropColumn('announced_second_call_at');
        });

        Schema::table('transparency_assemblies', function (Blueprint $table): void {
            $table->dropColumn('second_call_at');
        });
    }
};
