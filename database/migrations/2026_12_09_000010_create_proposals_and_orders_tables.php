<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Proposta comercial (PRD secao 12). O conteudo vive em versoes; versao enviada e imutavel.
        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('opportunity_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('number', 20);
            $table->string('title', 190);
            $table->string('status', 12)->default('draft'); // draft | sent | accepted | declined | canceled
            $table->unsignedSmallInteger('current_version')->default(1);
            $table->date('valid_until')->nullable();
            $table->char('token_hash', 64)->nullable()->unique(); // sha256 do token publico; o token nunca e guardado
            $table->timestamp('token_revoked_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->string('decline_reason', 300)->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'id']);
            $table->unique(['workspace_id', 'number']);
            $table->index(['workspace_id', 'status']);
            $table->index(['workspace_id', 'company_id']);
            $table->index(['workspace_id', 'opportunity_id']);
            $table->foreign(['workspace_id', 'company_id'])
                ->references(['workspace_id', 'id'])->on('companies')->cascadeOnDelete();
            // opportunity_id sem FK composta: SET NULL anularia tambem o workspace_id (NOT NULL).
        });

        Schema::create('proposal_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('proposal_id');
            $table->unsignedSmallInteger('version');
            $table->json('content');
            $table->unsignedBigInteger('one_time_cents')->default(0);   // implantacao liquida de desconto
            $table->unsignedBigInteger('recurring_cents')->default(0);  // mensalidade
            $table->unsignedBigInteger('discount_cents')->default(0);
            $table->char('content_hash', 64)->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['proposal_id', 'version']);
            $table->foreign(['workspace_id', 'proposal_id'])
                ->references(['workspace_id', 'id'])->on('proposals')->cascadeOnDelete();
        });

        // Evidencia do aceite simples (nao equivale a assinatura qualificada).
        Schema::create('proposal_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('proposal_id');
            $table->unsignedSmallInteger('version');
            $table->string('name', 160);
            $table->string('email', 190);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->char('content_hash', 64);
            $table->timestamp('accepted_at');
            $table->timestamps();

            $table->unique('proposal_id');
            $table->foreign(['workspace_id', 'proposal_id'])
                ->references(['workspace_id', 'id'])->on('proposals')->cascadeOnDelete();
        });

        // Pedido de servico gerado pelo aceite (provisionamento idempotente: 1 pedido por proposta).
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('proposal_id');
            $table->unsignedSmallInteger('proposal_version');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('opportunity_id')->nullable();
            $table->string('number', 20);
            $table->string('status', 16)->default('awaiting_payment'); // awaiting_payment | onboarding | completed | canceled
            $table->string('payment_status', 12)->default('pending');  // pending | paid | refund_due | refunded
            $table->unsignedBigInteger('one_time_cents')->default(0);
            $table->unsignedBigInteger('recurring_cents')->default(0);
            $table->string('payment_reference', 120)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('checklist');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'id']);
            $table->unique('proposal_id');
            $table->unique(['workspace_id', 'number']);
            $table->index(['workspace_id', 'status']);
            $table->index(['workspace_id', 'payment_status', 'paid_at']);
            $table->foreign(['workspace_id', 'proposal_id'])
                ->references(['workspace_id', 'id'])->on('proposals')->cascadeOnDelete();
            $table->foreign(['workspace_id', 'company_id'])
                ->references(['workspace_id', 'id'])->on('companies')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
        Schema::dropIfExists('proposal_acceptances');
        Schema::dropIfExists('proposal_versions');
        Schema::dropIfExists('proposals');
    }
};
