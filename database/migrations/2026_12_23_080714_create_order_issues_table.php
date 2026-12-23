<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_issues', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reason');
            $table->string('description', 1000);
            $table->string('status')->default('open')->index();
            // Money sent back for this report; 0 unless it was resolved with a refund.
            $table->unsignedInteger('refund_kobo')->default(0);
            // How much of that went to store credit rather than being sent as money.
            $table->unsignedInteger('refund_credit_kobo')->default(0);
            $table->string('refund_preference')->default('money');
            $table->string('resolution_note', 500)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('order_issue_item', function (Blueprint $table): void {
            $table->foreignId('order_issue_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();

            $table->primary(['order_issue_id', 'order_item_id']);
        });

        // Photos live in the database (base64) so they survive deploys on a host
        // without a persistent disk. Kept apart so listing reports never loads them.
        Schema::create('order_issue_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_issue_id')->constrained()->cascadeOnDelete();
            $table->string('mime', 50);
            $table->longText('data');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_issue_photos');
        Schema::dropIfExists('order_issue_item');
        Schema::dropIfExists('order_issues');
    }
};
