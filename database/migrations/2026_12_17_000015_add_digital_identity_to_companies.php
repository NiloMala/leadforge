<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Identidade digital informada por agentes de prospeccao (dado declarado, nao observado pelo sistema).
        Schema::table('companies', function (Blueprint $table) {
            $table->string('landline', 20)->nullable()->after('phone');
            $table->string('facebook', 190)->nullable()->after('instagram');
            $table->string('google_maps_url', 500)->nullable()->after('facebook');
            $table->unsignedInteger('instagram_followers')->nullable()->after('google_maps_url');
            $table->date('instagram_last_post_on')->nullable()->after('instagram_followers');
            $table->boolean('online_booking')->nullable()->after('instagram_last_post_on');
            $table->string('site_type', 20)->nullable()->after('online_booking');      // proprio | rede_social
            $table->string('site_quality', 20)->nullable()->after('site_type');        // atualizado | defasado | nao_avaliado
            $table->json('specialties')->nullable()->after('site_quality');
            $table->json('channels')->nullable()->after('specialties');
            $table->text('digital_identity')->nullable()->after('channels');

            $table->index(['workspace_id', 'online_booking']);
            $table->index(['workspace_id', 'instagram_followers']);
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropIndex(['workspace_id', 'online_booking']);
            $table->dropIndex(['workspace_id', 'instagram_followers']);
            $table->dropColumn(['landline', 'facebook', 'google_maps_url', 'instagram_followers', 'instagram_last_post_on', 'online_booking', 'site_type', 'site_quality', 'specialties', 'channels', 'digital_identity']);
        });
    }
};
