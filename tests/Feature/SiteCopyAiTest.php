<?php

namespace Tests\Feature;

use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class SiteCopyAiTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
        config(['leadforge.ai.key' => null]);
    }

    private function goodCopy(): array
    {
        return [
            'hero_title' => 'Barbearia no Centro de Campinas',
            'tagline' => 'Corte e barba com hora combinada pelo WhatsApp.',
            'about' => 'A Barbearia Do Ze atende no Centro de Campinas. Fale pelo WhatsApp para combinar o horário.',
            'services' => [
                ['title' => 'Corte', 'description' => 'Corte na tesoura ou máquina.'],
                ['title' => 'Barba', 'description' => 'Modelagem e acabamento.'],
                ['title' => 'Corte e barba', 'description' => 'O combo completo.'],
            ],
            'highlights' => [
                ['title' => 'No Centro', 'text' => 'Fácil de chegar, no centro da cidade.'],
                ['title' => 'Horário combinado', 'text' => 'Você escolhe o horário pelo WhatsApp.'],
                ['title' => 'Avaliações públicas', 'text' => 'Nota 4,8 com 120 avaliações no Google.'],
            ],
            'steps' => [
                ['title' => 'Chame no WhatsApp', 'text' => 'Conte o que você quer.'],
                ['title' => 'Combine o horário', 'text' => 'Confirme direto com a barbearia.'],
                ['title' => 'Venha cortar', 'text' => 'Chegue no horário combinado.'],
            ],
            'faq' => [
                ['q' => 'Preciso agendar?', 'a' => 'Combine pelo WhatsApp para confirmar horários.'],
                ['q' => 'Quanto custa?', 'a' => 'Os valores são confirmados pelo WhatsApp.'],
                ['q' => 'Onde fica?', 'a' => 'No Centro de Campinas. Use o mapa no fim da página.'],
            ],
        ];
    }

    private function fakeModel(string $json): void
    {
        // O modelo pode devolver um bloco de raciocinio antes do texto.
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => $json]]])]);
    }

    private function company($ws): Company
    {
        return $this->makeCompany($ws, ['name' => 'Barbearia Do Ze', 'segment' => 'barbearia', 'city' => 'Campinas', 'state' => 'SP', 'phone' => '(19) 99999-1234', 'neighborhood' => 'Centro', 'rating' => 4.8, 'review_count' => 120]);
    }

    public function test_site_creation_uses_ai_copy_charges_two_credits_and_keeps_facts_out_of_the_prompt(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $this->grantCredits($ws, 10);
        config(['leadforge.ai.key' => 'test-key']);
        $this->fakeModel(json_encode($this->goodCopy()));

        $site = $this->postJson($this->url($ws, 'sites'), ['company_id' => $this->company($ws)->id])->assertCreated()->json();

        $this->assertTrue($site['content']['ai_generated']);
        $this->assertSame('Barbearia no Centro de Campinas', $site['content']['hero_title']);
        $this->assertCount(3, $site['content']['highlights']);
        $this->assertCount(3, $site['content']['steps']);
        $this->assertSame('Preciso agendar?', $site['content']['faq'][0]['q']);
        $this->assertSame('Barbearia Do Ze', $site['content']['name'], 'dados reais continuam vindo da empresa');
        Http::assertSent(fn ($req) => str_contains($req->data()['messages'][0]['content'], '<dados>') && ! str_contains($req->data()['messages'][0]['content'], '99999-1234') && ! str_contains($req->data()['messages'][0]['content'], '999991234'));
        $this->assertSame(8, $this->getJson($this->url($ws, 'credits'))->json('available'));
    }

    public function test_invalid_ai_output_falls_back_to_base_text_and_is_not_charged(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $this->grantCredits($ws, 10);
        config(['leadforge.ai.key' => 'test-key']);
        $bad = $this->goodCopy();
        $bad['hero_title'] = 'A melhor barbearia da região com 15 anos de experiência';
        $bad['highlights'][0]['text'] = 'Mais de 30 anos de tradição e 100% de satisfação.';
        $this->fakeModel(json_encode($bad));

        $site = $this->postJson($this->url($ws, 'sites'), ['company_id' => $this->company($ws)->id])->assertCreated()->json();

        $this->assertArrayNotHasKey('ai_generated', $site['content']);
        $this->assertArrayNotHasKey('hero_title', $site['content']);
        $this->assertNotEmpty($site['content']['steps'], 'passos genericos do texto-base');
        $this->assertSame(10, $this->getJson($this->url($ws, 'credits'))->json('available'));
    }

    public function test_without_key_credits_or_with_http_error_site_is_still_created(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);

        // Sem chave.
        $a = $this->postJson($this->url($ws, 'sites'), ['company_id' => $this->company($ws)->id])->assertCreated()->json();
        $this->assertArrayNotHasKey('ai_generated', $a['content']);

        // Com chave, mas sem creditos.
        config(['leadforge.ai.key' => 'test-key']);
        Http::fake(['api.anthropic.com/*' => Http::response('x', 500)]);
        $b = $this->postJson($this->url($ws, 'sites'), ['company_id' => $this->makeCompany($ws, ['name' => 'Outra Barbearia', 'segment' => 'barbearia', 'city' => 'Campinas'])->id])->assertCreated()->json();
        $this->assertArrayNotHasKey('ai_generated', $b['content']);

        // Com creditos, mas a API falha: nao cobra.
        $this->grantCredits($ws, 10);
        $c = $this->postJson($this->url($ws, 'sites'), ['company_id' => $this->makeCompany($ws, ['name' => 'Terceira Barbearia', 'segment' => 'barbearia', 'city' => 'Campinas'])->id])->assertCreated()->json();
        $this->assertArrayNotHasKey('ai_generated', $c['content']);
        $this->assertSame(10, $this->getJson($this->url($ws, 'credits'))->json('available'));
    }

    public function test_regenerate_rewrites_with_ai_and_reports_the_source(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $site = $this->postJson($this->url($ws, 'sites'), ['company_id' => $this->company($ws)->id])->assertCreated()->json();
        $this->grantCredits($ws, 10);
        config(['leadforge.ai.key' => 'test-key']);
        $this->fakeModel(json_encode($this->goodCopy()));

        $r = $this->postJson($this->url($ws, "sites/{$site['id']}/regenerate"))->assertOk()->json();

        $this->assertSame('ai', $r['ai']['source']);
        $this->assertSame(2, $r['ai']['credits']);
        $this->assertTrue($r['content']['ai_generated']);
    }

    public function test_user_can_edit_the_new_copy_fields(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $site = $this->postJson($this->url($ws, 'sites'), ['company_id' => $this->company($ws)->id])->assertCreated()->json();

        $r = $this->patchJson($this->url($ws, "sites/{$site['id']}"), ['content' => [
            'hero_title' => 'Corte <b>afiado</b> no Centro',
            'faq' => [['q' => 'Aceitam cartão?', 'a' => 'Sim, confirme no WhatsApp.']],
        ]])->assertOk()->json();

        $this->assertSame('Corte afiado no Centro', $r['content']['hero_title']);
        $this->assertSame([['q' => 'Aceitam cartão?', 'a' => 'Sim, confirme no WhatsApp.']], $r['content']['faq']);
        $this->assertCount(3, $r['content']['steps'], 'campos nao enviados ficam como estavam');
    }
}
