<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notices to the members.
 *
 * `transparency_announcements`: every document and version of the rules members were told of or
 * are about to be (`announced_at` null while it waits), so each one is announced once; `notice_id`
 * is the notice it went in, to forget that notice with it. `transparency_notice_waits`: the wait
 * running now, one row per kind of notice; its `wait_id` changes every time it starts again, so only
 * the job of the last one sends. `transparency_assembly_notices`: each assembly as members last
 * heard of it; without a foreign key, since a deleted one still has to be told as cancelled.
 * `transparency_notice_deliveries`: the notices on their way out, what each one tells (ids and what
 * members knew, never a title nor a link) and the last account it got to; the row goes when the
 * notice is out, or after two days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transparency_announcements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('subject_type', 20);
            $table->uuid('subject_id');
            $table->uuid('notice_id')->nullable();
            $table->dateTime('announced_at')->nullable();
            $table->timestamps();

            $table->unique(['subject_type', 'subject_id']);
            $table->index('announced_at');
        });

        Schema::create('transparency_notice_waits', function (Blueprint $table): void {
            $table->string('name', 40)->primary();
            $table->uuid('wait_id')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('due_at')->nullable();
            $table->timestamps();
        });

        Schema::create('transparency_assembly_notices', function (Blueprint $table): void {
            $table->uuid('assembly_id')->primary();
            $table->string('announced_status', 20)->nullable();
            $table->string('announced_kind', 20)->nullable();
            $table->dateTime('announced_held_at')->nullable();
            $table->string('announced_place', 200)->nullable();
            $table->string('announced_online_url', 500)->nullable();
            // Members got the notice of its cancellation (not when it was cancelled silently)
            $table->boolean('cancellation_told')->default(false);
            $table->uuid('wait_id')->nullable();
            $table->dateTime('due_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('transparency_notice_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 20);
            // JSON (the model's `array` cast), in a plain text column
            $table->text('content');
            $table->uuid('delivered_through')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transparency_notice_deliveries');
        Schema::dropIfExists('transparency_assembly_notices');
        Schema::dropIfExists('transparency_notice_waits');
        Schema::dropIfExists('transparency_announcements');
    }
};
