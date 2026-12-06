<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ledger append-only: saldo = soma de amount. Reservas ativas reduzem o disponivel.
        Schema::create('credit_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // grant | debit | refund
            $table->integer('amount');   // positivo = entrada, negativo = saida
            $table->integer('balance_after');
            $table->string('reference_type', 60)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('description', 190)->nullable();
            $table->string('idempotency_key', 120)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['workspace_id', 'idempotency_key']);
            $table->index(['workspace_id', 'created_at']);
        });

        Schema::create('credit_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->unsignedInteger('committed_amount')->default(0);
            $table->string('status', 20)->default('reserved'); // reserved | committed | released
            $table->string('reference_type', 60);
            $table->unsignedBigInteger('reference_id');
            $table->timestamps();

            $table->index(['workspace_id', 'status']);
            $table->index(['reference_type', 'reference_id']);
        });

        // Consumo por operacao (pesquisa, diagnostico, IA) e custo real em centavos.
        Schema::create('usage_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 40);      // search | diagnostic | ai
            $table->string('provider', 60);
            $table->unsignedInteger('units')->default(0);
            $table->unsignedInteger('credits')->default(0);
            $table->unsignedBigInteger('cost_cents')->default(0);
            $table->string('currency', 3)->default('BRL');
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['workspace_id', 'kind', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['usage_events', 'credit_reservations', 'credit_ledger'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
