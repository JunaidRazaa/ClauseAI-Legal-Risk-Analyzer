<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_obligations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('contracts')->cascadeOnDelete();
            $table->string('title');
            $table->text('description');
            $table->enum('obligation_type', [
                'Renewal',
                'Notice Window',
                'Payment Milestone',
                'Expiration',
                'Compliance Deliverable',
            ])->default('Renewal')->index();
            $table->date('due_date')->index();
            $table->unsignedInteger('notice_days_before')->default(30);
            $table->enum('status', ['pending', 'notified', 'completed', 'overdue'])->default('pending')->index();
            $table->timestamp('last_notified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_obligations');
    }
};
