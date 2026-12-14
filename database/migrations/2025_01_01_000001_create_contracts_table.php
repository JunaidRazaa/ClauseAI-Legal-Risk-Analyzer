<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->string('counterparty_name');
            $table->enum('contract_type', [
                'NDA',
                'Service Agreement',
                'Employment',
                'Lease',
                'Vendor',
                'Other',
            ])->default('Other')->index();
            $table->string('file_path');
            $table->enum('file_type', ['pdf', 'docx']);
            $table->longText('raw_text')->nullable();
            $table->unsignedTinyInteger('overall_risk_score')->default(0)->index();
            $table->enum('overall_risk_level', ['High', 'Medium', 'Low'])->nullable()->index();
            $table->text('executive_summary')->nullable();
            $table->json('missing_clauses')->nullable();
            $table->enum('status', [
                'uploaded',
                'analyzing',
                'analyzed',
                'sent_for_signature',
                'signed',
                'expired',
            ])->default('uploaded')->index();
            $table->date('effective_date')->nullable();
            $table->date('expiration_date')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contracts');
    }
};
