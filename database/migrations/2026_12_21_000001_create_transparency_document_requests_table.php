<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transparency_document_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // The account that asks. Anonymizing it deletes its requests (the listener); deleting
            // the account for good takes them with it
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('document', 200);
            $table->text('purpose');
            $table->string('status', 16)->default('pending');
            $table->text('response')->nullable();
            // Who closed it: kept as an id only, read as a public name when shown
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transparency_document_requests');
    }
};
