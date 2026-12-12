<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class IntelligenceTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    public function test_audit_without_website_records_absence_of_evidence_scores_and_recommends(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->grantCredits($ws, 3);
        $site = $this->makeProduct($ws, 'Site Barbearia', 'site', ['barbearia'], 149000, 7900);
        $this->makeProduct($ws, 'Produto de outro segmento', 'site', ['restaurante'], 1, 1);
        $company = $this->makeCompany($ws, ['name' => 'Barbearia X', 'segment' => 'barbearia', 'phone' => '11999990000', 'rating' => 4.5, 'review_count' => 120]);
        Sanctum::actingAs($owner);

        $this->postJson($this->url($ws, "companies/{$company->id}/audits"), [], ['Idempotency-Key' => 'au-1'])->assertStatus(202);
        $intel = $this->getJson($this->url($ws, "companies/{$company->id}/intelligence"))->assertOk();

        $intel->assertJsonPath('audit.status', 'succeeded')->assertJsonPath('findings.0.type', 'website_not_found');
        $this->assertStringContainsString('NAO comprova', $intel->json('findings.0.evidence'));

        $intel->assertJsonPath('score.dimensions.digital_gap.observed', true)
            ->assertJsonPath('score.dimensions.catalog_fit.value', 100)
            ->assertJsonPath('score.incomplete', false);
        $this->assertSame(100, $intel->json('score.coverage'));

        // Somente produtos elegiveis do segmento, com evidencias reais do mesmo workspace.
        $this->assertCount(1, $intel->json('recommendations'));
        $this->assertSame($site->id, $intel->json('recommendations.0.product.id'));
        $this->assertSame([$intel->json('findings.0.id')], $intel->json('recommendations.0.evidence_ids'));
        $this->assertStringNotContainsStringIgnoringCase('aumento', $intel->json('recommendations.0.rationale'));

        $this->assertDatabaseHas('credit_ledger', ['workspace_id' => $ws->id, 'type' => 'debit', 'amount' => -1]);
        $this->assertDatabaseHas('usage_events', ['workspace_id' => $ws->id, 'kind' => 'diagnostic']);
    }

    public function test_idempotency_key_prevents_a_second_charge(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->grantCredits($ws, 3);
        $company = $this->makeCompany($ws, ['name' => 'Empresa', 'segment' => 'barbearia']);
        Sanctum::actingAs($owner);

        $first = $this->postJson($this->url($ws, "companies/{$company->id}/audits"), [], ['Idempotency-Key' => 'same'])->assertStatus(202);
        $again = $this->postJson($this->url($ws, "companies/{$company->id}/audits"), [], ['Idempotency-Key' => 'same'])->assertOk();

        $this->assertSame($first->json('id'), $again->json('id'));
        $this->assertDatabaseCount('credit_ledger', 2); // 1 concessao + 1 debito
    }

    public function test_audit_without_credits_returns_402_and_creates_no_audit(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $company = $this->makeCompany($ws);
        Sanctum::actingAs($owner);

        $this->postJson($this->url($ws, "companies/{$company->id}/audits"))->assertStatus(402);
        $this->assertDatabaseCount('site_audits', 0);
    }

    public function test_score_is_flagged_incomplete_when_coverage_is_low_and_never_invents_dimensions(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $company = $this->makeCompany($ws, ['name' => 'Sem dados', 'phone' => '11999990000']);
        Sanctum::actingAs($owner);

        $score = $this->postJson($this->url($ws, "companies/{$company->id}/intelligence/recalculate"))
            ->assertOk()->json('score');

        $this->assertTrue($score['incomplete']);
        $this->assertSame(15, $score['coverage']); // apenas "possibilidade de contato" foi observada
        $this->assertFalse($score['dimensions']['digital_gap']['observed']);
        $this->assertNull($score['dimensions']['demand']['value']);
        $this->assertSame(70, $score['score']);    // normalizado so pelas dimensoes observadas
    }

    public function test_recommendations_without_audit_are_low_confidence_and_ask_for_diagnosis(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->makeProduct($ws, 'Site Barbearia', 'site', ['barbearia'], 1000, 100);
        $company = $this->makeCompany($ws, ['name' => 'Sem diagnostico', 'segment' => 'barbearia']);
        Sanctum::actingAs($owner);

        $rec = $this->postJson($this->url($ws, "companies/{$company->id}/intelligence/recalculate"))
            ->assertOk()->json('recommendations.0');

        $this->assertSame('low', $rec['confidence']);
        $this->assertSame(['diagnostico'], $rec['missing_information']);
        $this->assertSame([], $rec['evidence_ids']);
    }

    public function test_salesperson_cannot_run_paid_intelligence_but_can_read_it(): void
    {
        [$ws] = $this->makeWorkspace();
        $company = $this->makeCompany($ws);
        Sanctum::actingAs($this->makeMember($ws, 'salesperson'));

        $this->postJson($this->url($ws, "companies/{$company->id}/audits"))->assertForbidden();
        $this->postJson($this->url($ws, "companies/{$company->id}/intelligence/recalculate"))->assertForbidden();
        $this->getJson($this->url($ws, "companies/{$company->id}/intelligence"))->assertOk();
    }

    public function test_min_score_filter_uses_each_companys_latest_score(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->makeProduct($ws, 'Site', 'site', ['barbearia'], 500000, 0); // valor de referencia 100
        // Empresa forte: segmento + contato por e-mail + demanda alta.
        $strong = $this->makeCompany($ws, ['name' => 'Forte', 'segment' => 'barbearia', 'email' => 'a@b.com', 'rating' => 5.0, 'review_count' => 400]);
        // Empresa fraca: so telefone.
        $weak = $this->makeCompany($ws, ['name' => 'Fraca', 'phone' => '11999990000']);
        Sanctum::actingAs($owner);
        foreach ([$weak, $strong] as $company) {
            $this->postJson($this->url($ws, "companies/{$company->id}/intelligence/recalculate"))->assertOk();
        }
        // Reavaliar a fraca nao pode "herdar" o score da forte por colisao de ids.
        $this->postJson($this->url($ws, "companies/{$weak->id}/intelligence/recalculate"))->assertOk();

        $high = $this->getJson($this->url($ws, 'companies?min_score=90'))->assertOk()->json('data');
        $this->assertSame(['Forte'], array_column($high, 'name'));
        $this->assertSame(['Forte', 'Fraca'], collect($this->getJson($this->url($ws, 'companies?min_score=1'))->json('data'))->pluck('name')->sort()->values()->all());
        $this->assertSame(100, $high[0]['latest_score']['score']);
    }

    public function test_dashboard_lists_top_scores_and_flags_demo_data(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->grantCredits($ws, 3);
        $company = $this->makeCompany($ws, ['name' => 'Demo (Demo)', 'is_demo' => true, 'phone' => '11999990000']);
        Sanctum::actingAs($owner);
        $this->postJson($this->url($ws, "companies/{$company->id}/intelligence/recalculate"))->assertOk();

        $this->getJson($this->url($ws, 'dashboard'))->assertOk()
            ->assertJsonPath('contains_demo_data', true)
            ->assertJsonPath('top_scores.0.company_id', $company->id)
            ->assertJsonPath('companies.total', 1)
            ->assertJsonPath('credits.available', 3);
    }

    public function test_complete_filter_and_score_sort_do_not_prioritize_partial_scores(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->makeProduct($ws, 'Sistema', 'system', ['clinica'], null, 9990);
        $partial = $this->makeCompany($ws, ['name' => 'So telefone', 'phone' => '12999991111']); // cobertura baixa, nota alta de contato
        $full = $this->makeCompany($ws, ['name' => 'Aderente', 'segment' => 'clinica', 'phone' => '12999992222', 'rating' => 4.5, 'review_count' => 80]);
        $this->inWorkspace($ws, function () use ($partial, $full) {
            app(\App\Services\CompanyIngestor::class)->autoScore($partial);
            app(\App\Services\CompanyIngestor::class)->autoScore($full);
        });
        Sanctum::actingAs($owner);

        $this->assertTrue((bool) $this->getJson($this->url($ws, "companies/{$partial->id}"))->json('latest_score.incomplete'));
        $this->assertFalse((bool) $this->getJson($this->url($ws, "companies/{$full->id}"))->json('latest_score.incomplete'));
        $this->assertSame(['Aderente'], collect($this->getJson($this->url($ws, 'companies?complete=1'))->json('data'))->pluck('name')->all());
        $this->assertSame(['Aderente', 'So telefone'], collect($this->getJson($this->url($ws, 'companies?sort=score'))->json('data'))->pluck('name')->all());
    }
}
