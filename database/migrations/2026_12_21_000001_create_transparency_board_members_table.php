<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The board of directors, one row per position held: the written name is always kept (the board
 * is a record of the association, not a piece of anybody's profile), the account is optional and
 * is dropped when it is erased. Start and end are calendar days, not instants.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transparency_board_members', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('position', 80);
            $table->string('display_name', 120);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['ends_on', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transparency_board_members');
    }
};
