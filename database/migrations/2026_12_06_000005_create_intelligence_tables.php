<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider', 40);
            $table->string('status', 20)->default('queued'); // queued | running | succeeded | failed
            $table->string('checked_url', 255)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->json('summary')->nullable();
            $table->text('error')->nullable();
            $table->string('idempotency_key', 120)->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'id']);
            $table->unique(['workspace_id', 'idempotency_key']);
            $table->index(['workspace_id', 'company_id', 'created_at']);
            $table->foreign(['workspace_id', 'company_id'])
                ->references(['workspace_id', 'id'])->on('companies')->cascadeOnDelete();
        });

        // Achado = tipo, evidencia, URL, data, confianca, severidade, impacto e recomendacao (PRD secao 7).
        Schema::create('site_audit_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('site_audit_id');
            $table->string('type', 60);
            $table->string('severity', 10);   // low | medium | high
            $table->string('confidence', 10); // low | medium | high
            $table->text('evidence');
            $table->string('url', 255)->nullable();
            $table->timestamp('observed_at');
            $table->text('commercial_impact')->nullable();
            $table->text('recommendation')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'id']);
            $table->index(['workspace_id', 'site_audit_id']);
            $table->foreign(['workspace_id', 'site_audit_id'])
                ->references(['workspace_id', 'id'])->on('site_audits')->cascadeOnDelete();
        });

        Schema::create('opportunity_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('site_audit_id')->nullable();
            $table->unsignedTinyInteger('score');
            $table->unsignedTinyInteger('coverage'); // % do peso total efetivamente observado
            $table->string('band', 10);              // high | medium | low
            $table->boolean('incomplete')->default(false);
            $table->json('dimensions');
            $table->unsignedSmallInteger('score_version');
            $table->timestamps();

            $table->index(['workspace_id', 'company_id', 'created_at']);
            $table->index(['workspace_id', 'band']);
            $table->foreign(['workspace_id', 'company_id'])
                ->references(['workspace_id', 'id'])->on('companies')->cascadeOnDelete();
        });

        Schema::create('recommendations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('product_id');
            $table->text('rationale');
            $table->json('evidence_ids');        // ids de site_audit_findings do mesmo workspace
            $table->string('confidence', 10);    // low | medium | high
            $table->json('missing_information');
            $table->string('next_action', 190);
            $table->string('source', 10)->default('rules'); // rules | ai
            $table->timestamps();

            $table->index(['workspace_id', 'company_id']);
            $table->foreign(['workspace_id', 'company_id'])
                ->references(['workspace_id', 'id'])->on('companies')->cascadeOnDelete();
            $table->foreign(['workspace_id', 'product_id'])
                ->references(['workspace_id', 'id'])->on('products')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['recommendations', 'opportunity_scores', 'site_audit_findings', 'site_audits'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
