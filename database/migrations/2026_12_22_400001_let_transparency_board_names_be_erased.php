<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The name of a position whose linked account was erased is kept only for some time after the
 * position ends: `name_erasure_pending` remembers that it has to go, never whose it was, and a null
 * `display_name` is a name already erased (the position and its dates stay).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transparency_board_members', function (Blueprint $table): void {
            $table->string('display_name', 120)->nullable()->change();
            $table->boolean('name_erasure_pending')->default(false);
        });
    }

    public function down(): void
    {
        DB::table('transparency_board_members')->whereNull('display_name')->update(['display_name' => '']);

        Schema::table('transparency_board_members', function (Blueprint $table): void {
            $table->dropColumn('name_erasure_pending');
            $table->string('display_name', 120)->nullable(false)->change();
        });
    }
};
