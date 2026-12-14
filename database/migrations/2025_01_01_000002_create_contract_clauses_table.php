<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_clauses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('contracts')->cascadeOnDelete();
            $table->string('clause_number', 50);
            $table->string('clause_title');
            $table->enum('category', [
                'Termination',
                'Indemnity',
                'Liability',
                'Payment',
                'Confidentiality',
                'Intellectual Property',
                'Governing Law',
                'Dispute Resolution',
                'Force Majeure',
                'Other',
            ])->default('Other')->index();
            $table->text('original_text');
            $table->text('plain_language_summary');
            $table->enum('risk_level', ['High', 'Medium', 'Low'])->default('Low')->index();
            $table->unsignedTinyInteger('risk_score')->default(0);
            $table->text('vulnerability_explanation')->nullable();
            $table->text('suggested_revision')->nullable();
            $table->boolean('is_ambiguous')->default(false)->index();
            $table->timestamps();

            $table->index(['contract_id', 'risk_level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_clauses');
    }
};
