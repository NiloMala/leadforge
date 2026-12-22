<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\PartnerProduct;
use Database\Seeders\HubPartnerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class ProspectingIntakeTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    /** @return array{0:\App\Models\Workspace,1:\App\Models\User,2:string} workspace, dono e token do Muse */
    private function withMuseToken(): array
    {
        [$ws, $owner] = $this->makeWorkspace();
        PartnerProduct::create(['name' => 'OdontoGest', 'slug' => 'odontogest', 'segments' => ['odontologia'], 'landing_url' => 'https://odontogest.teatende.online/', 'price_cents' => 6990, 'commission_percent' => 30, 'active' => true]);
        $this->seed(HubPartnerSeeder::class);
        Sanctum::actingAs($owner);
        $this->postJson($this->url($ws, 'catalog/partner-products/sync'))->assertOk();
        $token = $this->postJson($this->url($ws, 'integrations'), ['name' => 'Muse'])->assertCreated()->json('token');
        $this->app['auth']->forgetGuards(); // proximas chamadas usam o token, nao o dono

        return [$ws, $owner, $token];
    }

    private function lote(): array
    {
        return [
            'origem' => 'muse',
            'campanha' => 'Clinicas odontologicas - Caraguatatuba - 2026-12-16',
            'empresas' => [
                ['nome' => 'Art Dent Clínica Odontológica', 'segmento' => 'Clínica odontológica', 'cidade' => 'Caraguatatuba', 'uf' => 'SP', 'endereco' => 'Rua Benedito Zacarias Arouca, 66', 'telefone' => '+5512981839812', 'whatsapp' => '+5512981839812', 'site' => '', 'instagram' => '', 'avaliacao' => null, 'qtd_avaliacoes' => null, 'diagnostico' => 'Sem site próprio localizado', 'oportunidade' => 'Site + Hub TeAtende', 'mensagem_sugerida' => 'Olá, equipe da Art Dent!', 'score' => 80],
                ['nome' => 'Sorriso Praia Odontologia', 'segmento' => 'Dentista', 'cidade' => 'Caraguatatuba', 'uf' => 'SP', 'telefone' => '(12) 3882-1000', 'whatsapp' => '12 99777-1001', 'score' => 70],
                ['nome' => 'Dental Center Litoral', 'segmento' => 'Clínica odontológica', 'cidade' => 'Caraguatatuba', 'uf' => 'SP', 'telefone' => '12997772002'],
                ['nome' => 'Odonto Vida', 'cidade' => 'Caraguatatuba', 'telefone' => '12997773003', 'avaliacao' => 4.8, 'qtd_avaliacoes' => 120],
                ['nome' => 'Clínica Sem Telefone', 'segmento' => 'Clínica odontológica', 'cidade' => 'Caraguatatuba'],
            ],
        ];
    }

    private function asMuse(string $token): void
    {
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$token);
    }

    public function test_batch_creates_companies_in_the_funnel_and_resending_creates_no_duplicates(): void
    {
        [$ws, $owner, $token] = $this->withMuseToken();
        $this->asMuse($token);

        $r = $this->postJson($this->url($ws, 'prospeccao/lote'), $this->lote())->assertOk()->json();
        $this->assertSame(['criadas' => 5, 'duplicadas' => 0, 'bloqueadas' => 0, 'erros' => 0], $r['resumo']);
        $this->assertSame(['criada'], array_unique(array_column($r['resultados'], 'resultado')));

        $first = Company::withoutGlobalScopes()->where('name', 'like', 'Art Dent%')->first();
        $this->assertSame('12981839812', $first->phone, 'telefone normalizado (sem DDI)');
        $this->assertSame('odontologia', $first->segment);
        $this->assertTrue((bool) $first->segment_inferred);
        $this->assertSame('muse', $first->source);

        $opp = Opportunity::withoutGlobalScopes()->where('company_id', $first->id)->first();
        $this->assertSame('Novo', \Illuminate\Support\Facades\DB::table('pipeline_stages')->where('id', $opp->stage_id)->value('name'));
        $this->assertSame('muse', $opp->source);
        $this->assertNotNull($opp->product_id, 'ja entra com o produto recomendado (OdontoGest)');

        // O prospector nao le detalhes de empresas (so cadastra e consulta pelo endpoint de prospeccao).
        $this->getJson($this->url($ws, "companies/{$first->id}"))->assertForbidden();

        // Reenviar o mesmo lote: tudo duplicado, nada novo (criterio de aceite).
        $again = $this->postJson($this->url($ws, 'prospeccao/lote'), $this->lote())->assertOk()->json();
        $this->assertSame(['criadas' => 0, 'duplicadas' => 5, 'bloqueadas' => 0, 'erros' => 0], $again['resumo']);
        $this->assertSame(5, Company::withoutGlobalScopes()->count());
        $this->assertSame(5, Opportunity::withoutGlobalScopes()->count());

        // O dono ve o que o agente informou, separado do que o sistema observa.
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => '']);
        Sanctum::actingAs($owner);
        $intake = $this->getJson($this->url($ws, "companies/{$first->id}"))->assertOk()->json('intakes.0');
        $this->assertSame('Sem site próprio localizado', $intake['diagnosis']);
        $this->assertSame('Olá, equipe da Art Dent!', $intake['suggested_message']);
        $this->assertSame(80, $intake['external_score']);
        $this->assertSame('muse', $intake['origin']);
    }

    public function test_dedup_by_phone_or_name_and_city_and_per_item_errors_never_break_the_batch(): void
    {
        [$ws, , $token] = $this->withMuseToken();
        $this->asMuse($token);
        $this->postJson($this->url($ws, 'prospeccao/lote'), ['campanha' => 'C1', 'empresas' => [['nome' => 'Odonto Vida', 'cidade' => 'Caraguatatuba', 'telefone' => '12997773003']]])->assertOk();

        $r = $this->postJson($this->url($ws, 'prospeccao/lote'), ['campanha' => 'C2', 'empresas' => [
            ['nome' => 'Outro Nome', 'telefone' => '+55 (12) 99777-3003'],                 // mesmo telefone, outro formato
            ['nome' => 'ODONTO  vida', 'cidade' => 'Caraguatatuba'],                         // mesmo nome + cidade
            ['nome' => '', 'cidade' => 'X'],                                                 // erro: sem nome
            ['nome' => 'Nova Clinica', 'uf' => 'SPP'],                                       // erro: UF invalida
            ['nome' => 'Clinica Realmente Nova', 'cidade' => 'Ubatuba', 'telefone' => '12991110000'],
        ]])->assertOk()->json();

        $this->assertSame(['criadas' => 1, 'duplicadas' => 2, 'bloqueadas' => 0, 'erros' => 2], $r['resumo']);
        $this->assertSame('telefone', $r['resultados'][0]['motivo']);
        $this->assertSame('nome_cidade', $r['resultados'][1]['motivo']);
        $this->assertNotNull($r['resultados'][0]['id']);
        $this->assertSame('erro', $r['resultados'][2]['resultado']);
        $this->assertSame(1, Company::withoutGlobalScopes()->where('name', 'Odonto Vida')->count());
    }

    public function test_lookup_by_phone_and_by_campaign(): void
    {
        [$ws, , $token] = $this->withMuseToken();
        $this->asMuse($token);
        $this->postJson($this->url($ws, 'prospeccao/lote'), $this->lote())->assertOk();

        $byPhone = $this->getJson($this->url($ws, 'prospeccao?telefone=%2B5512981839812'))->assertOk()->json();
        $this->assertTrue($byPhone['existe']);
        $this->assertSame('Novo', $byPhone['empresas'][0]['etapa_funil']);
        $this->assertFalse($this->getJson($this->url($ws, 'prospeccao?telefone=12900000000'))->json('existe'));

        $byCampaign = $this->getJson($this->url($ws, 'prospeccao?campanha='.urlencode('Clinicas odontologicas - Caraguatatuba - 2026-12-16')))->assertOk()->json();
        $this->assertCount(5, $byCampaign['empresas']);
        $this->getJson($this->url($ws, 'prospeccao'))->assertStatus(422);
    }

    public function test_token_is_scoped_revocable_and_limited_to_prospecting(): void
    {
        [$ws, $owner, $token] = $this->withMuseToken();
        $this->asMuse($token);

        // So alcanca prospeccao: nada de financeiro, usuarios, configuracoes ou dados de outras areas.
        foreach (['dashboard', 'credits', 'companies', 'catalog/products', 'integrations', 'proposals'] as $path) {
            $this->getJson($this->url($ws, $path))->assertForbidden();
        }
        $this->getJson('/api/v1/me')->assertForbidden();
        $this->postJson($this->url($ws, 'integrations'), ['name' => 'x'])->assertForbidden();

        // Rate limit: 60/min por token.
        $this->getJson($this->url($ws, 'prospeccao?telefone=1'))->assertOk();

        // Dono lista (sem o segredo) e revoga.
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => '']);
        Sanctum::actingAs($owner);
        $list = $this->getJson($this->url($ws, 'integrations'))->assertOk()->json('data');
        $this->assertSame('Muse', $list[0]['name']);
        $this->assertArrayNotHasKey('token', $list[0]);
        $this->deleteJson($this->url($ws, 'integrations/'.$list[0]['id']))->assertOk()->assertJsonPath('status', 'revoked');

        // Token revogado deixa de funcionar.
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$token);
        $this->getJson($this->url($ws, 'prospeccao?telefone=1'))->assertUnauthorized();
    }

    public function test_batch_size_is_capped_and_other_roles_cannot_use_the_intake_api(): void
    {
        [$ws, , $token] = $this->withMuseToken();
        $this->asMuse($token);
        $many = array_fill(0, 51, ['nome' => 'X']);
        $this->postJson($this->url($ws, 'prospeccao/lote'), ['campanha' => 'C', 'empresas' => $many])->assertStatus(422);

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => '']);
        Sanctum::actingAs($this->makeMember($ws, 'salesperson'));
        $this->postJson($this->url($ws, 'prospeccao/lote'), ['campanha' => 'C', 'empresas' => [['nome' => 'Y']]])->assertForbidden();
    }

    public function test_structured_digital_identity_is_stored_and_filterable(): void
    {
        [$ws, $owner, $token] = $this->withMuseToken();
        $this->asMuse($token);
        $r = $this->postJson($this->url($ws, 'prospeccao/lote'), ['campanha' => 'Identidade', 'empresas' => [
            ['nome' => 'Clinica A', 'cidade' => 'Caraguatatuba', 'telefone' => '(12) 3882-1000', 'whatsapp' => '12 99777-1001', 'bairro' => 'Centro',
                'cnpj' => '11.222.333/0001-81', 'razao_social' => 'Clinica A Ltda', 'avaliacao' => 4.8, 'qtd_avaliacoes' => 210,
                'site' => 'https://www.instagram.com/clinicaa/', 'facebook' => 'facebook.com/clinicaa', 'google_maps_url' => 'https://maps.app.goo.gl/abc',
                'especialidades' => ['Implantes', 'Ortodontia', 'Implantes'], 'instagram_seguidores' => 5400, 'instagram_ultimo_post' => now()->subDays(3)->toDateString(),
                'agendamento_online' => false, 'identidade_digital' => 'Instagram ativo, sem site próprio.', 'canais' => [['tipo' => 'youtube', 'url' => 'https://youtube.com/@clinicaa']]],
            ['nome' => 'Clinica B', 'cidade' => 'Caraguatatuba', 'telefone' => '12997772002', 'site' => 'https://clinicab.com.br', 'site_qualidade' => 'defasado',
                'avaliacao' => 3.9, 'instagram' => '@clinicab', 'instagram_seguidores' => 300, 'instagram_ultimo_post' => now()->subDays(200)->toDateString(), 'agendamento_online' => true],
            ['nome' => 'Clinica C', 'cidade' => 'Ubatuba', 'telefone' => '12997773003', 'site' => 'https://linktr.ee/clinicac', 'instagram_ultimo_post' => '2999-01-01'],
        ]])->assertOk()->json();
        $this->assertSame(['criadas' => 2, 'duplicadas' => 0, 'bloqueadas' => 0, 'erros' => 1], $r['resumo']);
        $this->assertStringContainsString('instagram_ultimo_post', $r['resultados'][2]['motivo']);

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => '']);
        Sanctum::actingAs($owner);
        $a = Company::withoutGlobalScopes()->where('name', 'Clinica A')->first();
        $this->assertNull($a->website, 'pagina de Instagram nao e site proprio');
        $this->assertSame('rede_social', $a->site_type);
        $this->assertSame('@clinicaa', $a->instagram);
        $this->assertSame('12997771001', $a->phone, 'WhatsApp vira o telefone principal');
        $this->assertSame('1238821000', $a->landline);
        $this->assertSame(['Implantes', 'Ortodontia'], $a->specialties);
        $this->assertFalse($a->online_booking);
        $this->assertSame('Centro', $a->neighborhood);
        $this->assertSame('Clinica A Ltda', $a->legal_name);
        $this->assertSame('rede_social', collect($a->channels)->firstWhere('url', 'https://www.instagram.com/clinicaa/')['tipo'] === 'site_declarado' ? 'rede_social' : 'x');
        $this->assertNull(Company::withoutGlobalScopes()->where('name', 'Clinica B')->value('site_type') === 'proprio' ? null : 'x');

        // "sem site + Instagram ativo + nota >= 4,5" e "sem agendamento online"
        $names = fn (string $qs) => collect($this->getJson($this->url($ws, "companies?{$qs}"))->assertOk()->json('data'))->pluck('name')->all();
        $this->assertSame(['Clinica A'], $names('has_website=0&instagram_active=1&min_rating=4.5'));
        $this->assertSame(['Clinica B'], $names('has_website=1&site_quality=defasado'));
        $this->assertSame(['Clinica A'], $names('online_booking=0'));
        $this->assertSame(['Clinica A'], $names('min_followers=1000'));
        $this->assertSame(['Clinica B'], $names('online_booking=1'));
        $this->assertSame([], $names('online_booking=unknown'));
        $this->assertSame(['Clinica A', 'Clinica B'], collect($names('has_instagram=1'))->sort()->values()->all());
        $this->assertSame([], $names('has_instagram=0'));

        // Empresa antiga (so com o campo phone, fixo): o fixo e derivado e o agendamento fica "nao verificado".
        $old = $this->makeCompany($ws, ['name' => 'Clinica Antiga', 'city' => 'Ubatuba', 'phone' => '1238331737', 'source' => 'muse']);
        $this->assertSame('1238331737', $old->fresh()->landline);
        $this->assertSame(['Clinica Antiga'], $names('online_booking=unknown'));
        $this->assertSame(['Clinica Antiga'], $names('has_instagram=0'));
        $this->assertSame(['Clinica A', 'Clinica B'], collect($names('campaign=Identidade'))->sort()->values()->all());
        $this->assertSame([], $names('campaign=Outra'));
    }
    public function test_resending_a_duplicate_fills_only_empty_fields(): void
    {
        [$ws, $owner, $token] = $this->withMuseToken();
        $this->asMuse($token);
        $this->postJson($this->url($ws, 'prospeccao/lote'), ['campanha' => 'Antiga', 'empresas' => [
            ['nome' => 'Art Dent', 'cidade' => 'Ubatuba', 'telefone' => '(12) 3832-1000', 'avaliacao' => 4.5],
        ]])->assertOk()->assertJsonPath('resumo.criadas', 1);

        $send = fn (array $extra) => $this->postJson($this->url($ws, 'prospeccao/lote'), ['campanha' => 'Reenvio', 'empresas' => [
            ['nome' => 'Art Dent', 'cidade' => 'Ubatuba', 'telefone' => '(12) 3832-1000'] + $extra,
        ]])->assertOk();

        $r = $send(['instagram' => '@artdent', 'instagram_seguidores' => 800, 'especialidades' => ['Implantes'], 'identidade_digital' => 'So Instagram.', 'avaliacao' => 2.0])->json();
        $this->assertSame('duplicada', $r['resultados'][0]['resultado']);
        $this->assertEqualsCanonicalizing(['instagram', 'instagram_seguidores', 'especialidades', 'identidade_digital'], $r['resultados'][0]['campos_preenchidos']);

        $c = Company::withoutGlobalScopes()->where('name', 'Art Dent')->first();
        $this->assertSame('@artdent', $c->instagram);
        $this->assertSame(800, $c->instagram_followers);
        $this->assertSame(4.5, $c->rating, 'valor ja preenchido nao e sobrescrito');
        $this->assertSame('1238321000', $c->landline);

        // Segundo reenvio com outro Instagram: nada muda.
        $r = $send(['instagram' => '@outro'])->json();
        $this->assertSame([], $r['resultados'][0]['campos_preenchidos']);
        $this->assertSame('@artdent', $c->fresh()->instagram);
        $this->assertSame(1, Company::withoutGlobalScopes()->where('name', 'Art Dent')->count());
    }
}
