<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Segmento inferido da categoria do Google (nao declarado por uma pessoa): a tela mostra o selo e permite corrigir.
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('segment_inferred')->default(false)->after('segment');
        });

        // Produto do catalogo originado de um SaaS parceiro (dado da plataforma). Sem FK: o parceiro e global.
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedBigInteger('partner_product_id')->nullable()->after('is_demo');
            $table->unique(['workspace_id', 'partner_product_id']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['workspace_id', 'partner_product_id']);
            $table->dropColumn('partner_product_id');
        });
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('segment_inferred');
        });
    }
};
