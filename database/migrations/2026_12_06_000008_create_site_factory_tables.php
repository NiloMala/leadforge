<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Descadastro (LGPD): empresa que pediu para nao ser contatada nunca recebe mensagem nem site.
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('do_not_contact')->default(false)->after('is_demo');
            $table->timestamp('do_not_contact_at')->nullable()->after('do_not_contact');
        });

        // Sites de proposta (motor Producao). O subdominio e unico na PLATAFORMA inteira.
        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('opportunity_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('template_key', 40);
            $table->string('subdomain', 63)->unique();
            $table->string('status', 20)->default('draft'); // draft | published | unpublished | removed
            $table->json('content');
            $table->string('sender_name', 120)->nullable();
            $table->string('sender_phone', 20)->nullable();
            $table->string('preview_token', 40);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('unpublished_at')->nullable();
            $table->unsignedInteger('views_count')->default(0);
            $table->timestamp('first_viewed_at')->nullable();
            $table->timestamp('last_viewed_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'id']);
            $table->index(['workspace_id', 'status']);
            $table->index(['workspace_id', 'company_id']);
            $table->foreign(['workspace_id', 'company_id'])
                ->references(['workspace_id', 'id'])->on('companies')->cascadeOnDelete();
        });

        // Visitas humanas ao site (sem IP bruto: apenas hash com segredo da aplicacao).
        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('site_id');
            $table->string('visitor_hash', 64);
            $table->string('user_agent', 160)->nullable();
            $table->string('referrer', 190)->nullable();
            $table->timestamp('visited_at');

            $table->index(['site_id', 'visited_at']);
            $table->index(['site_id', 'visitor_hash', 'visited_at']);
            $table->foreign(['workspace_id', 'site_id'])
                ->references(['workspace_id', 'id'])->on('sites')->cascadeOnDelete();
        });

        // Mensagens de abordagem compostas pelo sistema; o envio e feito pela pessoa (wa.me).
        Schema::create('site_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('site_id');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel', 20)->default('whatsapp');
            $table->string('variant', 20);
            $table->text('body');
            $table->text('wa_url');
            $table->string('status', 20)->default('draft'); // draft | sent
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'site_id']);
            $table->foreign(['workspace_id', 'site_id'])
                ->references(['workspace_id', 'id'])->on('sites')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_messages');
        Schema::dropIfExists('site_visits');
        Schema::dropIfExists('sites');
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['do_not_contact', 'do_not_contact_at']);
        });
    }
};
