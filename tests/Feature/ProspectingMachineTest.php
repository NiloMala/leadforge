<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\OpportunityScore;
use App\Models\PartnerProduct;
use App\Models\Product;
use App\Models\SiteAudit;
use App\Services\CreditService;
use App\Support\Segments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class ProspectingMachineTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    private function partner(array $over = []): PartnerProduct
    {
        return PartnerProduct::create($over + [
            'name' => 'BarberFlow', 'slug' => 'barberflow', 'tagline' => 'Gestao para barbearias',
            'segments' => ['barbearia'], 'landing_url' => 'https://barberflow.teatende.online/',
            'price_cents' => 5900, 'commission_percent' => 30, 'active' => true,
        ]);
    }

    public function test_segment_is_inferred_from_google_category_and_never_guessed(): void
    {
        $this->assertSame('clinica', Segments::infer('Dermatologista', 'Dra. Aline'));
        $this->assertSame('odontologia', Segments::infer('Clínica odontológica', 'Clínica Souza'));
        $this->assertSame('restaurante', Segments::infer('Lounge bar', 'JR CLINIC'));
        $this->assertSame('salao_beleza', Segments::infer('Centro de saúde e beleza', 'Rosemerie'));
        $this->assertSame('barbearia', Segments::infer(null, 'Barbearia do Ze'));
        $this->assertNull(Segments::infer('Loja de roupas', 'Moda Bela'));
        $this->assertNull(Segments::infer(null, 'Barbara Silva Ltda'), '"bar" so vale como palavra inteira');
        $this->assertNull(Segments::infer(null, null));
    }

    public function test_imported_company_gets_inferred_segment_and_automatic_score(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->makeProduct($ws, 'Sistema de Clinicas', 'system', ['clinica'], null, 9990);
        Sanctum::actingAs($owner);
        $csv = "name,category,city,state,phone\nDra. Aline Dermato,Dermatologista,Caraguatatuba,SP,12 99999-1111\nLoja Moda,Loja de roupas,Caraguatatuba,SP,12 98888-2222\n";

        $this->postJson($this->url($ws, 'companies/import'), ['file' => UploadedFile::fake()->createWithContent('e.csv', $csv)])->assertCreated();

        $companies = $this->getJson($this->url($ws, 'companies?per_page=50'))->assertOk()->json('data');
        $aline = collect($companies)->firstWhere('name', 'Dra. Aline Dermato');
        $moda = collect($companies)->firstWhere('name', 'Loja Moda');
        $this->assertSame('clinica', $aline['segment']);
        $this->assertTrue($aline['segment_inferred']);
        $this->assertNull($moda['segment']);
        $this->assertFalse($moda['segment_inferred']);

        // Score automatico, sem ninguem pedir: cobre so as dimensoes observadas.
        $intel = $this->getJson($this->url($ws, "companies/{$aline['id']}/intelligence"))->assertOk();
        $this->assertNotNull($intel->json('score'));
        $this->assertSame('Sistema de Clinicas', $intel->json('recommendations.0.product.name'));
        $this->assertNotNull($this->getJson($this->url($ws, "companies/{$moda['id']}/intelligence"))->json('score'));
    }

    public function test_editing_the_segment_removes_the_inferred_flag_and_rescores(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->makeProduct($ws, 'Site Barbearia', 'site', ['barbearia'], 150000, 9900);
        Sanctum::actingAs($owner);
        $company = $this->makeCompany($ws, ['name' => 'Sem segmento', 'phone' => '12999991111', 'segment' => 'clinica', 'segment_inferred' => true]);

        $this->patchJson($this->url($ws, "companies/{$company->id}"), ['segment' => 'barbearia'])->assertOk()
            ->assertJsonPath('segment', 'barbearia')->assertJsonPath('segment_inferred', false);

        $dims = $this->getJson($this->url($ws, "companies/{$company->id}/intelligence"))->json('score.dimensions');
        $this->assertSame(100, $dims['catalog_fit']['value']);
    }

    public function test_declared_segment_is_not_flagged_as_inferred(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);

        $this->postJson($this->url($ws, 'companies'), ['name' => 'Barbearia X', 'segment' => 'barbearia', 'city' => 'Santos'])
            ->assertCreated()->assertJsonPath('segment', 'barbearia')->assertJsonPath('segment_inferred', false);
    }

    public function test_search_scores_every_new_company_automatically(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->grantCredits($ws, 5);
        $this->makeProduct($ws, 'Site Barbearia', 'site', ['barbearia'], 150000, 9900);
        Sanctum::actingAs($owner);

        $this->postJson($this->url($ws, 'searches'), ['city' => 'Santos', 'state' => 'SP', 'category' => 'barbearia', 'limit' => 10])->assertStatus(202);

        $this->inWorkspace($ws, function () {
            $companies = Company::query()->count();
            $this->assertGreaterThan(0, $companies);
            $this->assertSame($companies, OpportunityScore::query()->distinct('company_id')->count('company_id'));
        });
    }

    public function test_auto_audit_is_opt_in_and_only_for_companies_with_a_website(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->grantCredits($ws, 50);
        Sanctum::actingAs($owner);

        $this->postJson($this->url($ws, 'searches'), ['city' => 'Santos', 'state' => 'SP', 'category' => 'barbearia', 'limit' => 10])->assertStatus(202);
        $this->inWorkspace($ws, fn () => $this->assertSame(0, SiteAudit::query()->count()));

        $this->postJson($this->url($ws, 'searches/estimate'), ['city' => 'Campinas', 'state' => 'SP', 'category' => 'barbearia', 'limit' => 10, 'auto_audit' => true])
            ->assertOk()->assertJsonPath('auto_audit_max_credits', 10);

        $this->postJson($this->url($ws, 'searches'), ['city' => 'Campinas', 'state' => 'SP', 'category' => 'barbearia', 'limit' => 10, 'auto_audit' => true])->assertStatus(202);
        $this->inWorkspace($ws, function () {
            $audits = SiteAudit::query()->count();
            $this->assertGreaterThan(0, $audits);
            $this->assertSame(0, Company::query()->whereIn('id', SiteAudit::query()->select('company_id'))->where(fn ($q) => $q->whereNull('website')->orWhere('website', ''))->count(), 'empresa sem site nao e diagnosticada');
            $this->assertSame($audits, SiteAudit::query()->where('status', 'succeeded')->count());
            // O score passou a incluir o gap digital observado.
            $audited = SiteAudit::query()->first()->company_id;
            $this->assertTrue(OpportunityScore::query()->where('company_id', $audited)->latest('id')->first()->dimensions['digital_gap']['observed']);
        });
    }

    public function test_auto_audit_stops_without_credits_and_keeps_the_search(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->grantCredits($ws, 3); // 1 da pesquisa (10 resultados) + 2 diagnosticos
        Sanctum::actingAs($owner);

        $res = $this->postJson($this->url($ws, 'searches'), ['city' => 'Campinas', 'state' => 'SP', 'category' => 'barbearia', 'limit' => 10, 'auto_audit' => true])->assertStatus(202);

        $this->getJson($this->url($ws, 'searches/'.$res->json('id')))->assertOk()->assertJsonPath('status', 'succeeded');
        $this->inWorkspace($ws, fn () => $this->assertLessThanOrEqual(2, SiteAudit::query()->count()));
        $this->assertSame(0, $this->inWorkspace($ws, fn () => max(0, app(CreditService::class)->available())));
    }

    public function test_partner_saas_enter_the_catalog_with_price_commission_and_referral_link(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->partner();
        $this->partner(['name' => 'Sistema Escola', 'slug' => 'sistemaescola', 'segments' => ['escola_privada'], 'price_cents' => null, 'landing_url' => 'https://sistemaescola.teatende.online/']);
        Sanctum::actingAs($owner);

        $this->postJson($this->url($ws, 'catalog/partner-products/sync'))->assertOk()->assertJsonPath('created', 2);
        $this->postJson($this->url($ws, 'catalog/partner-products/sync'))->assertOk()->assertJsonPath('created', 0)->assertJsonPath('updated', 0); // idempotente

        $list = collect($this->getJson($this->url($ws, 'catalog/products?per_page=50'))->json('data'));
        $barber = $list->firstWhere('slug', 'barberflow');
        $this->assertSame('system', $barber['kind']);
        $this->assertSame(['barbearia'], $barber['segments']);
        $this->assertSame(5900, collect($barber['prices'])->firstWhere('kind', 'recurring')['amount_cents']);
        $this->assertSame(30.0, (float) $barber['partner']['commission_percent']);
        $this->assertStringContainsString('?ref=', $barber['partner']['referral_url']);
        $this->assertEmpty($list->firstWhere('slug', 'sistemaescola')['prices']); // sem preco informado: nao inventa

        // Preco/segmento mudam no parceiro e a sincronizacao atualiza o produto ligado.
        PartnerProduct::query()->where('slug', 'barberflow')->update(['price_cents' => 6900]);
        $this->postJson($this->url($ws, 'catalog/partner-products/sync'))->assertOk()->assertJsonPath('created', 0);
        $this->inWorkspace($ws, fn () => $this->assertSame(6900, Product::query()->where('slug', 'barberflow')->first()->priceCents('recurring')));
    }

    public function test_recommendation_offers_the_partner_saas_with_referral_link(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->partner();
        Sanctum::actingAs($owner);
        $this->postJson($this->url($ws, 'catalog/partner-products/sync'))->assertOk();

        $company = $this->postJson($this->url($ws, 'companies'), ['name' => 'Barbearia Navalha', 'segment' => 'barbearia', 'phone' => '12999991111', 'city' => 'Santos'])->assertCreated()->json();

        $rec = $this->getJson($this->url($ws, "companies/{$company['id']}/intelligence"))->assertOk()->json('recommendations.0');
        $this->assertSame('BarberFlow', $rec['product']['name']);
        $this->assertStringContainsString('comissao de 30%', $rec['rationale']);
        $this->assertStringContainsString('?ref=', $rec['product']['partner']['referral_url']);
    }

    public function test_new_workspace_starts_with_the_partner_saas_in_its_catalog_and_admin_changes_propagate(): void
    {
        $this->partner();
        [$ws] = $this->makeWorkspace('Nova');
        $this->inWorkspace($ws, fn () => $this->assertTrue(Product::query()->where('slug', 'barberflow')->where('kind', 'system')->exists()));

        $admin = \App\Models\User::create(['name' => 'Root', 'email' => 'root@test.local', 'password' => 'secret-password']);
        $admin->forceFill(['is_superadmin' => true])->save();
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/partner-products', [
            'name' => 'CliniGest', 'tagline' => 'Gestao clinica', 'segments' => ['clinica'], 'landing_url' => 'https://clinigest.teatende.online/',
            'price_cents' => 9990, 'commission_percent' => 30,
        ])->assertCreated();

        $this->inWorkspace($ws, fn () => $this->assertTrue(Product::query()->where('slug', 'clinigest')->exists()));
    }

    public function test_refresh_command_backfills_segments_and_scores(): void
    {
        [$ws] = $this->makeWorkspace();
        $this->partner();
        $old = $this->makeCompany($ws, ['name' => 'Barbearia Antiga', 'category' => 'Barbearia', 'phone' => '12999991111']);
        $other = $this->makeCompany($ws, ['name' => 'Empresa Qualquer']);

        $this->artisan('leadforge:intelligence:refresh', ['--workspace' => $ws->slug])->assertExitCode(0);

        $this->inWorkspace($ws, function () use ($old, $other) {
            $o = Company::query()->find($old->id);
            $this->assertSame('barbearia', $o->segment);
            $this->assertTrue($o->segment_inferred);
            $this->assertSame(1, OpportunityScore::query()->where('company_id', $old->id)->count());
            $this->assertSame(1, OpportunityScore::query()->where('company_id', $other->id)->count());
            $this->assertNull(Company::query()->find($other->id)->segment);
            $this->assertTrue(Product::query()->where('slug', 'barberflow')->exists());
        });
    }
}
