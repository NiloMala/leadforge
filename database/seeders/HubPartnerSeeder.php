<?php

namespace Database\Seeders;

use App\Models\PartnerProduct;
use App\Support\Segments;
use Illuminate\Database\Seeder;

/**
 * Hub TeAtende (WhatsApp + CRM + IA) como SaaS parceiro universal, que serve a qualquer segmento.
 * Idempotente e NAO sobrescreve preco/comissao se o superadmin ja ajustou: so cria quando nao existe.
 * Uso: php artisan db:seed --class=HubPartnerSeeder --force && php artisan leadforge:intelligence:refresh
 */
class HubPartnerSeeder extends Seeder
{
    public function run(): void
    {
        PartnerProduct::query()->firstOrCreate(['slug' => 'hub'], [
            'name' => 'Hub TeAtende',
            'tagline' => 'WhatsApp, CRM e IA em um só lugar. 7 dias grátis, sem cartão.',
            'description' => 'Atendimento por WhatsApp com equipe e agentes de IA, funil de vendas, agenda e mensagens agendadas para não perder lead.',
            'segments' => array_keys(Segments::LABELS),
            'landing_url' => 'https://hub.teatende.online/register',
            'demo_url' => 'https://hub.teatende.online/',
            'price_cents' => 9990,
            'commission_percent' => 30,
            'active' => true,
        ]);
    }
}
