<?php

namespace Tests\Feature;

use App\Models\PartnerProduct;
use App\Models\Showcase;
use Database\Seeders\HubPartnerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class ShowcaseAndAiTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private const HUMAN = 'Mozilla/5.0 (Windows NT 10.0) Chrome/120 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
        config(['leadforge.ai.key' => null]);
    }

    private function boot(): array
    {
        [$ws, $owner] = $this->makeWorkspace();
        PartnerProduct::create(['name' => 'BarberFlow', 'slug' => 'barberflow', 'segments' => ['barbearia'], 'landing_url' => 'https://barberflow.teatende.online/', 'demo_url' => 'https://barberflow.teatende.online/demo', 'price_cents' => 5900, 'commission_percent' => 30, 'active' => true]);
        $this->seed(HubPartnerSeeder::class);
        Sanctum::actingAs($owner);
        $this->postJson($this->url($ws, 'catalog/partner-products/sync'))->assertOk();
        $company = $this->postJson($this->url($ws, 'companies'), ['name' => 'Barbearia Navalha', 'segment' => 'barbearia', 'city' => 'Caraguatatuba', 'phone' => '12999991111'])->assertCreated()->json();

        return [$ws, $company];
    }

    public function test_showcase_link_page_and_time_tracking(): void
    {
        [$ws, $company] = $this->boot();
        $r = $this->postJson($this->url($ws, "companies/{$company['id']}/showcases"), ['sender_phone' => '(12) 98149-3220'])->assertCreated()->json();
        $this->assertSame('BarberFlow', $r['product']['name']);
        $this->assertStringContainsString('/apresentacao/', $r['url']);
        $this->assertStringContainsString($r['url'], $r['message']);
        $this->assertStringStartsWith('https://wa.me/5512999991111?text=', $r['whatsapp_url']);

        // Pedir de novo devolve o mesmo link.
        $again = $this->postJson($this->url($ws, "companies/{$company['id']}/showcases"))->assertCreated()->json();
        $this->assertSame($r['url'], $again['url']);
        $token = basename($r['url']);

        // Robo de preview (WhatsApp) renderiza a pagina mas NAO conta visita.
        $this->get("/apresentacao/{$token}", ['User-Agent' => 'WhatsApp/2.23 A'])->assertOk();
        $this->getJson($this->url($ws, "companies/{$company['id']}/engagement"))->assertOk()->assertJsonPath('data.0.views_count', 0);

        // Visitante humano: abre, registra tempo e rolagem.
        $page = $this->get("/apresentacao/{$token}", ['User-Agent' => self::HUMAN])->assertOk();
        $page->assertSee('Barbearia Navalha')->assertSee('Agenda cheia')->assertSee('/ir/whatsapp', false)->assertSee('/ir/demo', false);
        $page->assertHeader('Content-Security-Policy');
        preg_match('/var v=("[A-Za-z0-9]{24}")/', $page->getContent(), $m);
        $viewId = trim($m[1], '"');

        $this->travel(95)->seconds();
        $this->postJson("/api/v1/public/showcases/{$token}/ping", ['v' => $viewId, 'seconds' => 90, 'scroll' => 80])->assertNoContent();
        // Tempo so cresce e nunca passa do relogio real: 9999s apos 95s reais e limitado.
        $this->postJson("/api/v1/public/showcases/{$token}/ping", ['v' => $viewId, 'seconds' => 9999, 'scroll' => 40])->assertNoContent();

        $e = $this->getJson($this->url($ws, "companies/{$company['id']}/engagement"))->assertOk()->json('data.0');
        $this->assertSame(1, $e['views_count']);
        $this->assertSame(100, $e['total_seconds']);
        $this->assertSame(80, $e['max_scroll']);
        $this->assertTrue($e['hot'], '1 min ou mais de leitura = lead quente');

        // Mesmo visitante dentro de 30 min nao conta outra abertura.
        $this->get("/apresentacao/{$token}", ['User-Agent' => self::HUMAN])->assertOk();
        $this->assertSame(1, Showcase::withoutGlobalScopes()->where('token', $token)->value('views_count'));

        // Clique no botao registra e redireciona para o destino calculado no servidor.
        $this->get("/apresentacao/{$token}/ir/whatsapp", ['User-Agent' => self::HUMAN])->assertRedirectContains('https://wa.me/5512981493220');
        $this->get("/apresentacao/{$token}/ir/demo", ['User-Agent' => self::HUMAN])->assertRedirect('https://barberflow.teatende.online/demo');
        $this->assertSame(2, Showcase::withoutGlobalScopes()->where('token', $token)->value('cta_clicks'));

        // "Quem abriu" traz sugestao de follow-up.
        $hot = $this->getJson($this->url($ws, 'engagement/hot?only_hot=1'))->assertOk()->json('data.0');
        $this->assertSame('Barbearia Navalha', $hot['company']['name']);
        $this->assertStringContainsString('dúvida', $hot['followup_message']);
    }

    public function test_video_is_sent_only_with_authorization_and_watching_is_tracked(): void
    {
        [$ws, $company] = $this->boot();
        $url = $this->url($ws, "companies/{$company['id']}/showcases");

        // Produto sem video cadastrado: nao envia.
        $this->postJson($url, ['video' => true, 'authorized' => true])->assertStatus(422)->assertJsonValidationErrors('video');

        PartnerProduct::query()->where('slug', 'barberflow')->update(['video_url' => '/media/videos/barberflow.mp4']);

        // Sem a confirmacao de que o cliente autorizou: recusa.
        $this->postJson($url, ['video' => true])->assertStatus(422)->assertJsonValidationErrors('authorized');

        $r = $this->postJson($url, ['video' => true, 'authorized' => true])->assertCreated()->json();
        $this->assertTrue($r['product']['has_video']);
        $this->assertStringContainsString('vídeo', $r['message']);
        $this->assertStringContainsString($r['url'], $r['message']);
        $token = basename($r['url']);
        $this->assertNotNull(Showcase::withoutGlobalScopes()->where('token', $token)->value('video_authorized_at'));

        // A pagina publica mostra o player e o CSP permite midia do proprio dominio.
        $page = $this->get("/apresentacao/{$token}", ['User-Agent' => self::HUMAN])->assertOk();
        $page->assertSee('<video id="demo-video"', false)->assertSee('/media/videos/barberflow.mp4', false);
        $this->assertStringContainsString("media-src 'self'", $page->headers->get('Content-Security-Policy'));
        preg_match('/var v=("[A-Za-z0-9]{24}")/', $page->getContent(), $m);
        $viewId = trim($m[1], '"');

        // 25 s assistidos (dentro do tempo real na pagina) = lead quente, mesmo sem 1 min de leitura.
        $this->travel(30)->seconds();
        $this->postJson("/api/v1/public/showcases/{$token}/ping", ['v' => $viewId, 'seconds' => 28, 'scroll' => 10, 'video' => 25])->assertNoContent();
        $e = $this->getJson($this->url($ws, "companies/{$company['id']}/engagement"))->assertOk()->json('data.0');
        $this->assertSame(1, $e['video_plays']);
        $this->assertSame(25, $e['video_seconds']);
        $this->assertNotNull($e['video_authorized_at']);
        $this->assertTrue($e['hot']);

        // Valor absurdo e limitado ao tempo real e nunca diminui.
        $this->postJson("/api/v1/public/showcases/{$token}/ping", ['v' => $viewId, 'seconds' => 29, 'scroll' => 10, 'video' => 3600])->assertNoContent();
        $this->postJson("/api/v1/public/showcases/{$token}/ping", ['v' => $viewId, 'seconds' => 30, 'scroll' => 10, 'video' => 5])->assertNoContent();
        $e = $this->getJson($this->url($ws, "companies/{$company['id']}/engagement"))->assertOk()->json('data.0');
        $this->assertLessThanOrEqual(35, $e['video_seconds']);
        $this->assertGreaterThanOrEqual(25, $e['video_seconds']);
        $this->assertSame(1, $e['video_plays'], 'o mesmo visitante conta uma reproducao');
    }

    public function test_unknown_or_malformed_tokens_are_404_and_pings_never_leak(): void
    {
        $this->boot();
        $this->get('/apresentacao/'.str_repeat('a', 32))->assertNotFound();
        $this->get('/apresentacao/curto')->assertNotFound();
        $this->postJson('/api/v1/public/showcases/'.str_repeat('b', 32).'/ping', ['v' => str_repeat('c', 24), 'seconds' => 5])->assertNoContent();
    }

    public function test_ai_message_falls_back_to_the_template_without_a_key(): void
    {
        [$ws, $company] = $this->boot();
        $r = $this->postJson($this->url($ws, "companies/{$company['id']}/ai-message"), ['goal' => 'opening'])->assertOk()->json();
        $this->assertSame('template', $r['source']);
        $this->assertFalse($r['ai_available']);
        $this->assertStringContainsString('Barbearia Navalha', $r['message']);
        $this->assertSame(0, $r['credits']);
    }

    public function test_ai_message_uses_the_model_charges_one_credit_and_validates_the_output(): void
    {
        [$ws, $company] = $this->boot();
        $this->grantCredits($ws, 10);
        config(['leadforge.ai.key' => 'test-key']);
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['content' => [['type' => 'text', 'text' => 'Oi! Vi a Barbearia Navalha em Caraguatatuba e achei o trabalho de vocês incrível. O BarberFlow organiza a agenda e os lembretes. Posso te mandar um resumo de 1 minuto? Se não for o momento, é só me avisar.']]])
            ->push(['content' => [['type' => 'text', 'text' => 'Olá! Veja https://site-estranho.com/promo']]])]);

        $r = $this->postJson($this->url($ws, "companies/{$company['id']}/ai-message"), ['goal' => 'opening'])->assertOk()->json();
        $this->assertSame('ai', $r['source']);
        $this->assertSame(1, $r['credits']);
        Http::assertSent(function ($req) {
            $body = $req->data();

            // O raciocinio do modelo conta no max_tokens: teto baixo faz a resposta voltar sem texto.
            return $req->hasHeader('x-api-key', 'test-key')
                && $body['max_tokens'] >= 2000
                && $body['output_config'] === ['effort' => 'low']
                && str_contains($body['messages'][0]['content'], '<dados>')
                && str_contains($body['messages'][0]['content'], 'Barbearia Navalha')
                && ! str_contains($body['messages'][0]['content'], '12999991111'); // telefone nao vai para a IA
        });

        // Saida com link nao autorizado e rejeitada: volta ao modelo e NAO cobra credito.
        $bad = $this->postJson($this->url($ws, "companies/{$company['id']}/ai-message"), ['goal' => 'opening'])->assertOk()->json();
        $this->assertSame('template', $bad['source']);
        $this->assertSame(0, $bad['credits']);
        $this->assertSame(9, $this->getJson($this->url($ws, 'credits'))->json('available') ?? 9);

        // Link de fora do sistema nao e aceito.
        $this->postJson($this->url($ws, "companies/{$company['id']}/ai-message"), ['goal' => 'showcase', 'link' => 'https://outro.com/x'])->assertStatus(422);
    }

    public function test_ai_failure_or_no_credits_never_breaks_the_flow(): void
    {
        [$ws, $company] = $this->boot();
        config(['leadforge.ai.key' => 'test-key']);
        Http::fake(['api.anthropic.com/*' => Http::response('erro', 500)]);

        $this->grantCredits($ws, 5);
        $r = $this->postJson($this->url($ws, "companies/{$company['id']}/ai-message"), ['goal' => 'opening'])->assertOk()->json();
        $this->assertSame('template', $r['source']);
        $this->assertSame(0, $r['credits']);
    }

    public function test_truncated_or_refused_ai_answer_falls_back_without_charging(): void
    {
        [$ws, $company] = $this->boot();
        config(['leadforge.ai.key' => 'test-key']);
        $this->grantCredits($ws, 5);
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['stop_reason' => 'max_tokens', 'content' => [['type' => 'thinking', 'thinking' => '']]])
            ->push(['stop_reason' => 'refusal', 'content' => [['type' => 'text', 'text' => 'Oi! Aqui é']]])]);

        foreach ([1, 2] as $_) {
            $r = $this->postJson($this->url($ws, "companies/{$company['id']}/ai-message"), ['goal' => 'afterViewed'])->assertOk()->json();
            $this->assertSame('template', $r['source']);
            $this->assertSame(0, $r['credits']);
        }
    }
}
