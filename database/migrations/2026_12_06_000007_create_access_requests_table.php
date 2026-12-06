<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Solicitacoes vindas da landing page publica. Tabela da PLATAFORMA (sem workspace_id):
        // so superadministradores a leem.
        Schema::create('access_requests', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 190);
            $table->string('company', 160);
            $table->string('phone', 40)->nullable();
            $table->text('message')->nullable();
            $table->string('status', 20)->default('new'); // new | contacted | converted | discarded
            $table->text('notes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['email', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_requests');
    }
};
