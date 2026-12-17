<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contribution_installments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contribution_plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->unsignedInteger('amount_kobo');
            $table->date('due_on');
            $table->timestamp('paid_at')->nullable();
            // Set once a reminder for this stage has gone out, so the daily job never repeats itself.
            $table->timestamp('due_soon_notified_at')->nullable();
            $table->timestamp('overdue_notified_at')->nullable();
            $table->timestamps();

            $table->unique(['contribution_plan_id', 'number']);
            $table->index(['paid_at', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contribution_installments');
    }
};
