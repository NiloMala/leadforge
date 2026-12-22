<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Search;
use App\Services\CompanyIngestor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class BlockedLeadTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    /** @return array{0:\App\Models\Workspace,1:\App\Models\User} */
    private function deleted(array $body = [], array $attrs = []): array
    {
        [$ws, $owner] = $this->makeWorkspace('Alfa');
        Sanctum::actingAs($owner);
        $c = $this->makeCompany($ws, $attrs + ['name' => 'Clínica Sol', 'city' => 'Caraguatatuba', 'phone' => '12997771234']);
        $this->deleteJson($this->url($ws, "companies/{$c->id}"), $body)->assertNoContent();

        return [$ws, $owner];
    }

    private function send($ws, array $company): array
    {
        Sanctum::actingAs($this->makeMember($ws, 'prospector'));

        return $this->postJson($this->url($ws, 'prospeccao/lote'), ['campanha' => 'C', 'empresas' => [$company]])->assertOk()->json();
    }

    public function test_agent_cannot_bring_back_a_deleted_lead_by_phone_or_by_name_and_city(): void
    {
        [$ws] = $this->deleted();

        $r = $this->send($ws, ['nome' => 'Outro Nome', 'telefone' => '+55 (12) 99777-1234']);
        $this->assertSame('bloqueada', $r['resultados'][0]['resultado']);
        $this->assertSame(1, $r['resumo']['bloqueadas']);
        $this->assertSame('bloqueada', $this->send($ws, ['nome' => 'CLINICA SOL', 'cidade' => 'Caraguatatuba'])['resultados'][0]['resultado']);
        $this->assertSame('criada', $this->send($ws, ['nome' => 'Clínica Sol', 'cidade' => 'Ubatuba', 'telefone' => '12997770000'])['resultados'][0]['resultado']);

        $this->getJson($this->url($ws, 'prospeccao?telefone=12997771234'))->assertOk()->assertJson(['existe' => false, 'bloqueada' => true]);
    }

    public function test_deleting_without_block_lets_the_lead_return(): void
    {
        [$ws] = $this->deleted(['block' => false]);
        $this->assertSame('criada', $this->send($ws, ['nome' => 'Clínica Sol', 'cidade' => 'Caraguatatuba', 'telefone' => '12997771234'])['resultados'][0]['resultado']);
    }

    public function test_search_and_csv_ingestion_skip_blocked_leads(): void
    {
        [$ws, $owner] = $this->deleted();
        $this->inWorkspace($ws, function () use ($owner) {
            $search = Search::create(['user_id' => $owner->id, 'kind' => 'import', 'provider' => 'csv_import', 'filters' => [], 'status' => 'running']);
            $r = app(CompanyIngestor::class)->ingestInto($search, ['name' => 'Clínica Sol', 'phone' => '12997771234'], 'csv_import', 'declared');
            $this->assertSame('blocked', $r->outcome);
            $this->assertSame(0, Company::query()->count());
        });
    }

    public function test_manual_creation_releases_the_block(): void
    {
        [$ws] = $this->deleted();
        $this->postJson($this->url($ws, 'companies'), ['name' => 'Clínica Sol', 'phone' => '12997771234'])->assertCreated();
        $this->getJson($this->url($ws, 'blocked-leads'))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_list_and_release_are_restricted_to_the_workspace_and_role(): void
    {
        [$ws, $owner] = $this->deleted();
        $id = $this->getJson($this->url($ws, 'blocked-leads'))->assertOk()->assertJsonCount(1, 'data')->json('data.0.id');

        [$other, $otherOwner] = $this->makeWorkspace('Beta');
        Sanctum::actingAs($otherOwner);
        $this->deleteJson($this->url($other, "blocked-leads/{$id}"))->assertNotFound();
        $this->assertSame('criada', $this->send($other, ['nome' => 'Clínica Sol', 'telefone' => '12997771234'])['resultados'][0]['resultado']);
        Sanctum::actingAs($this->makeMember($ws, 'salesperson'));
        $this->getJson($this->url($ws, 'blocked-leads'))->assertForbidden();

        Sanctum::actingAs($owner);
        $this->deleteJson($this->url($ws, "blocked-leads/{$id}"))->assertNoContent();
        $this->assertSame('criada', $this->send($ws, ['nome' => 'Clínica Sol', 'telefone' => '12997771234'])['resultados'][0]['resultado']);
    }
}
