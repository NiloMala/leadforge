<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catalogo de SaaS parceiros: dado da PLATAFORMA (gerido pelo superadmin), igual para todos os workspaces.
        Schema::create('partner_products', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('tagline', 200)->nullable();
            $table->text('description')->nullable();
            $table->json('segments')->nullable();
            $table->string('landing_url', 255);
            $table->string('demo_url', 255)->nullable();
            $table->unsignedBigInteger('price_cents')->nullable(); // mensalidade inicial, informativa
            $table->decimal('commission_percent', 5, 2);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        // Um codigo de indicacao por workspace (criado sob demanda).
        Schema::create('referral_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('code', 16)->unique();
            $table->timestamps();

            $table->unique('workspace_id');
        });

        // Extrato de comissoes: uma linha por pagamento LIQUIDADO de um cliente indicado.
        Schema::create('referral_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('partner_product_id')->constrained()->restrictOnDelete();
            $table->string('customer_name', 160);
            $table->string('external_ref', 120)->nullable(); // id do pagamento no sistema parceiro (idempotencia)
            $table->unsignedBigInteger('payment_cents'); // valor liquidado
            $table->decimal('commission_percent', 5, 2); // copia da regra vigente no momento do registro
            $table->unsignedBigInteger('commission_cents');
            $table->string('status', 12)->default('pending'); // pending | approved | paid | reversed
            $table->date('paid_on'); // data da liquidacao do pagamento do cliente
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('payout_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['partner_product_id', 'external_ref']);
            $table->index(['workspace_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_conversions');
        Schema::dropIfExists('referral_codes');
        Schema::dropIfExists('partner_products');
    }
};
