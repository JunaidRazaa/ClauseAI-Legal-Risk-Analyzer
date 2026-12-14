<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signature_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('contracts')->cascadeOnDelete();
            $table->enum('provider', ['docusign', 'sandbox'])->default('sandbox');
            $table->string('envelope_id')->unique();
            $table->string('signer_name');
            $table->string('signer_email');
            $table->enum('status', [
                'created',
                'sent',
                'delivered',
                'viewed',
                'signed',
                'declined',
                'voided',
            ])->default('created')->index();
            $table->text('signing_url')->nullable();
            $table->string('signed_document_path')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signature_requests');
    }
};
