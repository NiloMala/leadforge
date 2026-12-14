<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\PartnerProduct;
use App\Models\Product;
use Database\Seeders\HubPartnerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class QuickProposalTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    private function setupWorkspace(): array
    {
        [$ws, $owner] = $this->makeWorkspace();
        PartnerProduct::create([
            'name' => 'BarberFlow', 'slug' => 'barberflow', 'segments' => ['barbearia'], 'landing_url' => 'https://barberflow.teatende.online/',
            'price_cents' => 5900, 'commission_percent' => 30, 'active' => true,
        ]);
        $this->seed(HubPartnerSeeder::class);
        Sanctum::actingAs($owner);
        $this->postJson($this->url($ws, 'catalog/partner-products/sync'))->assertOk();

        return [$ws, $owner];
    }

    public function test_hub_is_a_universal_partner_after_the_seeder_and_ranks_after_the_specific_system(): void
    {
        [$ws] = $this->setupWorkspace();
        $company = $this->postJson($this->url($ws, 'companies'), ['name' => 'Barbearia Navalha', 'segment' => 'barbearia', 'phone' => '12999991111'])->assertCreated()->json();

        $names = collect($this->getJson($this->url($ws, "companies/{$company['id']}/intelligence"))->assertOk()->json('recommendations'))->pluck('product.name')->all();
        $this->assertSame('BarberFlow', $names[0]);
        $this->assertContains('Hub TeAtende', $names);

        $other = $this->postJson($this->url($ws, 'companies'), ['name' => 'Oficina do Ze', 'segment' => 'oficina_mecanica', 'phone' => '12999992222'])->assertCreated()->json();
        $names = collect($this->getJson($this->url($ws, "companies/{$other['id']}/intelligence"))->assertOk()->json('recommendations'))->pluck('product.name')->all();
        $this->assertSame('Hub TeAtende', $names[0], 'o Hub serve a qualquer segmento');
    }

    public function test_quick_proposal_creates_opportunity_sends_and_builds_the_whatsapp_message(): void
    {
        [$ws] = $this->setupWorkspace();
        $company = $this->postJson($this->url($ws, 'companies'), ['name' => 'Barbearia Navalha', 'segment' => 'barbearia', 'phone' => '(12) 99999-1111'])->assertCreated()->json();

        $r = $this->postJson($this->url($ws, "companies/{$company['id']}/quick-proposal"))->assertOk()->json();

        $this->assertSame('BarberFlow', $r['product']['name']);
        $this->assertSame('sent', $r['status']);
        $this->assertSame(5900, $r['recurring_cents']);
        $this->assertStringContainsString('/proposta/', $r['public_url']);
        $this->assertStringStartsWith('https://wa.me/5512999991111?text=', $r['whatsapp_url']);
        $this->assertStringContainsString($r['public_url'], $r['message']);
        $this->assertStringContainsString('?ref=', $r['message']);

        // A pagina publica abre sem login.
        $token = basename($r['public_url']);
        $this->getJson("/api/v1/public/proposals/{$token}")->assertOk();

        // Repetir nao duplica oportunidade nem proposta.
        $again = $this->postJson($this->url($ws, "companies/{$company['id']}/quick-proposal"))->assertOk()->json();
        $this->assertSame($r['opportunity_id'], $again['opportunity_id']);
        $this->assertSame($r['proposal_id'], $again['proposal_id']);
        $this->getJson($this->url($ws, 'proposals'))->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_approach_messages_are_personal_short_and_always_offer_an_exit(): void
    {
        [$ws] = $this->setupWorkspace();
        $company = $this->postJson($this->url($ws, 'companies'), ['name' => 'Barbearia Navalha', 'segment' => 'barbearia', 'city' => 'Caraguatatuba', 'phone' => '12999991111'])->assertCreated()->json();

        $rec = $this->getJson($this->url($ws, "companies/{$company['id']}/intelligence"))->assertOk()->json('recommendations.0');
        $opening = $rec['approach']['opening'];
        $this->assertStringContainsString('Barbearia Navalha', $opening);
        $this->assertStringContainsString('Caraguatatuba', $opening);
        $this->assertStringContainsString('BarberFlow', $opening);
        $this->assertStringContainsString('preferir não receber', $opening);
        $this->assertStringNotContainsString('http', $opening, 'o primeiro contato nao leva link');
        $this->assertLessThan(700, mb_strlen($opening));
        $this->assertStringStartsWith('https://wa.me/5512999991111?text=', $rec['approach']['whatsapp_url']);

        $r = $this->postJson($this->url($ws, "companies/{$company['id']}/quick-proposal"))->assertOk()->json();
        $this->assertSame($opening, $r['opening_message']);
        $this->assertStringContainsString('mensalidade R$ 59,00', $r['message']);
    }

    public function test_quick_proposal_refuses_do_not_contact_and_products_without_price(): void
    {
        [$ws] = $this->setupWorkspace();
        $optedOut = $this->postJson($this->url($ws, 'companies'), ['name' => 'Nao Insistir', 'segment' => 'barbearia'])->assertCreated()->json();
        $this->inWorkspace($ws, fn () => Company::query()->whereKey($optedOut['id'])->update(['do_not_contact' => true]));
        $this->postJson($this->url($ws, "companies/{$optedOut['id']}/quick-proposal"))->assertStatus(422);

        $free = $this->postJson($this->url($ws, 'companies'), ['name' => 'Sem Preco', 'segment' => 'barbearia'])->assertCreated()->json();
        $product = $this->makeProduct($ws, 'Servico sem preco', 'service');
        $this->postJson($this->url($ws, "companies/{$free['id']}/quick-proposal"), ['product_id' => $product->id])->assertStatus(422);
    }

    public function test_batch_creates_proposals_and_reports_skipped_companies(): void
    {
        [$ws] = $this->setupWorkspace();
        $a = $this->postJson($this->url($ws, 'companies'), ['name' => 'Barbearia A', 'segment' => 'barbearia', 'phone' => '12999990001'])->assertCreated()->json('id');
        $b = $this->postJson($this->url($ws, 'companies'), ['name' => 'Oficina B', 'segment' => 'oficina_mecanica', 'phone' => '12999990002'])->assertCreated()->json('id');
        $c = $this->postJson($this->url($ws, 'companies'), ['name' => 'Sem Segmento', 'phone' => '12999990003'])->assertCreated()->json('id');

        $r = $this->postJson($this->url($ws, 'proposals/quick-batch'), ['company_ids' => [$a, $b, $c]])->assertOk()->json();

        $this->assertCount(2, $r['created']);
        $this->assertSame([$c], array_column($r['skipped'], 'company_id'));
        $this->assertSame(['BarberFlow', 'Hub TeAtende'], collect($r['created'])->pluck('product.name')->sort()->values()->all());
    }

    public function test_viewer_cannot_use_quick_proposal(): void
    {
        [$ws] = $this->setupWorkspace();
        $company = $this->postJson($this->url($ws, 'companies'), ['name' => 'Barbearia', 'segment' => 'barbearia'])->assertCreated()->json();
        $designer = $this->makeMember($ws, 'designer');
        Sanctum::actingAs($designer);
        $this->postJson($this->url($ws, "companies/{$company['id']}/quick-proposal"))->assertForbidden();
    }
}
