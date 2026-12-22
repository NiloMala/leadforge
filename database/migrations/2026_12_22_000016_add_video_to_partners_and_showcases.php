<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_products', function (Blueprint $table) {
            // Video de demonstracao: URL https ou caminho de arquivo servido por este sistema (/media/...).
            $table->string('video_url', 255)->nullable()->after('demo_url');
        });
        Schema::table('showcases', function (Blueprint $table) {
            $table->timestamp('video_authorized_at')->nullable();
            $table->unsignedInteger('video_plays')->default(0);
            $table->unsignedInteger('video_seconds')->default(0);
        });
        Schema::table('showcase_views', function (Blueprint $table) {
            $table->unsignedInteger('video_seconds')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('showcase_views', fn (Blueprint $t) => $t->dropColumn('video_seconds'));
        Schema::table('showcases', fn (Blueprint $t) => $t->dropColumn(['video_authorized_at', 'video_plays', 'video_seconds']));
        Schema::table('partner_products', fn (Blueprint $t) => $t->dropColumn('video_url'));
    }
};
