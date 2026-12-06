<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class SiteFactoryTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    private function barbershop($ws, array $extra = []): Company
    {
        return $this->makeCompany($ws, $extra + [
            'name' => 'Barbearia Do Ze', 'segment' => 'barbearia', 'city' => 'Campinas', 'state' => 'SP',
            'phone' => '(19) 99999-1234', 'neighborhood' => 'Centro',
        ]);
    }

    private function createSite($ws, Company $company, array $extra = []): array
    {
        return $this->postJson($this->url($ws, 'sites'), ['company_id' => $company->id] + $extra)->assertCreated()->json();
    }

    private function publishedSite($ws, ?Company $company = null): array
    {
        $company ??= $this->barbershop($ws);
        $site = $this->createSite($ws, $company, ['sender_name' => 'Ana', 'sender_phone' => '11988887777']);
        $this->postJson($this->url($ws, "sites/{$site['id']}/publish"))->assertOk();

        return $site;
    }

    public function test_site_is_built_from_company_data_with_segment_template_and_subdomain(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $company = $this->barbershop($ws, ['rating' => 4.8, 'review_count' => 120]);

        $site = $this->createSite($ws, $company);

        $this->assertSame('barbearia', $site['template_key']);
        $this->assertSame('draft', $site['status']);
        $this->assertSame('barbearia-do-ze', $site['subdomain']);
        $this->assertSame('https://barbearia-do-ze.teatende.online', $site['url']);
        $this->assertSame('Barbearia Do Ze', $site['content']['name']);
        $this->assertSame('5519999991234', $site['content']['whatsapp']);
        $this->assertEquals(4.8, $site['content']['rating']);
        $this->assertArrayNotHasKey('workspace_id', $site);
    }

    public function test_rating_is_never_invented_when_company_has_none(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $site = $this->createSite($ws, $this->barbershop($ws));

        $this->assertNull($site['content']['rating']);
        $this->assertNull($site['content']['review_count']);
    }

    public function test_subdomains_are_unique_across_the_platform_and_reserved_names_are_refused(): void
    {
        [$wsA, $ownerA] = $this->makeWorkspace('A');
        [$wsB, $ownerB] = $this->makeWorkspace('B');

        Sanctum::actingAs($ownerA);
        $first = $this->createSite($wsA, $this->barbershop($wsA));
        Sanctum::actingAs($ownerB);
        $second = $this->createSite($wsB, $this->barbershop($wsB));
        $this->assertNotSame($first['subdomain'], $second['subdomain']);

        $this->postJson($this->url($wsB, 'sites'), ['company_id' => $this->barbershop($wsB)->id, 'subdomain' => 'admin'])
            ->assertStatus(422)->assertJsonValidationErrors('subdomain');
        $this->postJson($this->url($wsB, 'sites'), ['company_id' => $this->barbershop($wsB)->id, 'subdomain' => $first['subdomain']])
            ->assertStatus(422)->assertJsonValidationErrors('subdomain');
        $this->postJson($this->url($wsB, 'sites'), ['company_id' => $this->barbershop($wsB)->id, 'subdomain' => 'Bad_Name!'])
            ->assertStatus(422);
    }

    public function test_company_name_that_is_a_reserved_word_gets_a_safe_subdomain(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $site = $this->createSite($ws, $this->makeCompany($ws, ['name' => 'Admin']));

        $this->assertNotSame('admin', $site['subdomain']);
        $this->assertStringStartsWith('admin-', $site['subdomain']);
    }

    public function test_draft_is_not_public_but_preview_token_shows_it_without_counting_visits(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $site = $this->createSite($ws, $this->barbershop($ws));

        $this->get($site['url'])->assertNotFound();
        $this->get($site['url'].'/?preview=errado')->assertNotFound();
        $this->get($site['preview_url'], ['User-Agent' => 'Mozilla/5.0'])->assertOk()->assertSee('Barbearia Do Ze')->assertSee('Pré-visualização');

        $this->assertSame(0, Site::withoutGlobalScopes()->first()->views_count);
    }

    public function test_published_site_renders_with_safety_headers_and_escapes_content(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $company = $this->barbershop($ws, ['name' => '<script>alert(1)</script> Barber']);
        $site = $this->publishedSite($ws, $company);

        $response = $this->get($site['url'], ['User-Agent' => 'Mozilla/5.0'])->assertOk();
        $response->assertDontSee('<script>alert(1)</script>', false);
        $response->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        $response->assertSee('Proposta de site criada por');
        $response->assertSee('Não quero receber contato');
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->assertStringContainsString("frame-ancestors 'self' https://leadforge.teatende.online", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("default-src 'none'", $response->headers->get('Content-Security-Policy'));
        $response->assertSee('https://wa.me/5519999991234', false);
    }

    public function test_robots_txt_blocks_everything(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $site = $this->publishedSite($ws);

        $this->get($site['url'].'/robots.txt')->assertOk()->assertSee('Disallow: /', false);
    }

    public function test_unknown_reserved_and_app_hosts_are_404(): void
    {
        $this->get('https://naoexiste.teatende.online')->assertNotFound();
        $this->get('https://admin.teatende.online')->assertNotFound();
        $this->get('https://leadforge.teatende.online')->assertNotFound();
    }

    public function test_visits_count_humans_once_per_window_and_skip_bots(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $site = $this->publishedSite($ws);

        $this->get($site['url'], ['User-Agent' => 'Googlebot/2.1'])->assertOk();
        $this->get($site['url'], ['User-Agent' => 'WhatsApp/2.23'])->assertOk();
        $this->get($site['url'], ['User-Agent' => 'Mozilla/5.0 (iPhone)'])->assertOk();
        $this->get($site['url'], ['User-Agent' => 'Mozilla/5.0 (iPhone)'])->assertOk();

        $model = Site::withoutGlobalScopes()->first();
        $this->assertSame(1, $model->views_count);
        $this->assertNotNull($model->first_viewed_at);
        $this->assertDatabaseCount('site_visits', 1);
        $visit = \DB::table('site_visits')->first();
        $this->assertSame(64, strlen($visit->visitor_hash));
        $this->assertStringNotContainsString('127.0.0.1', json_encode($visit));

        $this->getJson($this->url($ws, "sites/{$site['id']}"))->assertOk()->assertJsonPath('views_count', 1);
    }

    public function test_unpublish_and_remove_take_the_site_offline(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $site = $this->publishedSite($ws);

        $this->postJson($this->url($ws, "sites/{$site['id']}/unpublish"))->assertOk()->assertJsonPath('status', 'unpublished');
        $this->get($site['url'])->assertNotFound();

        $this->postJson($this->url($ws, "sites/{$site['id']}/publish"))->assertOk();
        $this->get($site['url'], ['User-Agent' => 'Mozilla/5.0'])->assertOk();

        $this->deleteJson($this->url($ws, "sites/{$site['id']}"))->assertNoContent();
        $this->get($site['url'])->assertNotFound();
        $this->get($site['preview_url'])->assertNotFound();
        // O endereco continua reservado.
        $this->postJson($this->url($ws, 'sites'), ['company_id' => $this->barbershop($ws)->id, 'subdomain' => $site['subdomain']])->assertStatus(422);
    }

    public function test_public_opt_out_flags_company_and_takes_all_its_sites_down(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $company = $this->barbershop($ws);
        $site = $this->publishedSite($ws, $company);

        $this->get($site['url'].'/descadastrar')->assertOk()->assertSee('Confirmar');
        $this->post($site['url'].'/descadastrar')->assertOk()->assertSee('Pronto');

        $this->assertTrue($this->inWorkspace($ws, fn () => Company::find($company->id)->do_not_contact));
        $this->get($site['url'])->assertNotFound();
        $this->postJson($this->url($ws, "sites/{$site['id']}/publish"))->assertStatus(422);
        $this->postJson($this->url($ws, 'sites'), ['company_id' => $company->id])->assertStatus(422);
        $this->assertDatabaseHas('audit_logs', ['action' => 'company.opted_out', 'workspace_id' => $ws->id]);
    }

    public function test_manual_opt_out_unpublishes_and_blocks_messages(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $company = $this->barbershop($ws);
        $site = $this->publishedSite($ws, $company);

        $this->postJson($this->url($ws, "companies/{$company->id}/opt-out"))->assertOk()->assertJsonPath('do_not_contact', true);
        $this->get($site['url'])->assertNotFound();
        $this->postJson($this->url($ws, "sites/{$site['id']}/messages"), ['variant' => 'direct'])->assertStatus(422);
    }

    public function test_message_composer_builds_a_whatsapp_link_with_link_and_opt_out_phrase(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $site = $this->publishedSite($ws);

        $message = $this->postJson($this->url($ws, "sites/{$site['id']}/messages"), ['variant' => 'direct'])->assertCreated()->json();

        $this->assertStringContainsString($site['url'], $message['body']);
        $this->assertStringContainsString('SAIR', $message['body']);
        $this->assertStringContainsString('Ana', $message['body']);
        $this->assertStringStartsWith('https://wa.me/5519999991234?text=', $message['wa_url']);
        $this->assertSame('draft', $message['status']);

        $this->postJson($this->url($ws, "sites/{$site['id']}/messages/{$message['id']}/sent"))->assertOk()->assertJsonPath('status', 'sent');
        $this->getJson($this->url($ws, "sites/{$site['id']}/messages"))->assertOk()->assertJsonCount(1, 'data');
        $this->postJson($this->url($ws, "sites/{$site['id']}/messages"), ['variant' => 'x'])->assertStatus(422);
    }

    public function test_message_requires_published_site_and_a_valid_phone(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);

        $draft = $this->createSite($ws, $this->barbershop($ws));
        $this->postJson($this->url($ws, "sites/{$draft['id']}/messages"), ['variant' => 'short'])->assertStatus(422)->assertJsonValidationErrors('site');

        $noPhone = $this->publishedSite($ws, $this->makeCompany($ws, ['name' => 'Sem Telefone', 'segment' => 'comercio']));
        $this->postJson($this->url($ws, "sites/{$noPhone['id']}/messages"), ['variant' => 'short'])->assertStatus(422)->assertJsonValidationErrors('company');
    }

    public function test_bulk_creates_up_to_ten_and_reports_skipped(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $a = $this->barbershop($ws);
        $b = $this->makeCompany($ws, ['name' => 'Clinica Bem', 'segment' => 'clinica', 'phone' => '1133334444']);
        $optedOut = $this->barbershop($ws, ['name' => 'Nao Me Procure', 'do_not_contact' => true]);
        $this->createSite($ws, $b);

        $result = $this->postJson($this->url($ws, 'sites/bulk'), ['company_ids' => [$a->id, $b->id, $optedOut->id, 999999]])->assertCreated()->json();

        $this->assertCount(1, $result['created']);
        $reasons = collect($result['skipped'])->pluck('reason', 'company_id');
        $this->assertSame('already_has_site', $reasons[$b->id]);
        $this->assertSame('do_not_contact', $reasons[$optedOut->id]);
        $this->assertSame('not_found', $reasons[999999]);

        $eleven = collect(range(1, 11))->map(fn () => $this->makeCompany($ws)->id)->all();
        $this->postJson($this->url($ws, 'sites/bulk'), ['company_ids' => $eleven])->assertStatus(422);
    }

    public function test_edit_content_strips_html_and_subdomain_locked_while_published(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $site = $this->publishedSite($ws);

        $this->patchJson($this->url($ws, "sites/{$site['id']}"), ['content' => ['tagline' => '<b>Novo</b> lema', 'services' => [['title' => 'Corte <i>top</i>', 'description' => 'x']]]])
            ->assertOk()->assertJsonPath('content.tagline', 'Novo lema')->assertJsonPath('content.services.0.title', 'Corte top');
        $this->patchJson($this->url($ws, "sites/{$site['id']}"), ['subdomain' => 'outro-nome'])->assertStatus(409);

        $this->postJson($this->url($ws, "sites/{$site['id']}/unpublish"))->assertOk();
        $this->patchJson($this->url($ws, "sites/{$site['id']}"), ['subdomain' => 'outro-nome'])->assertOk()->assertJsonPath('subdomain', 'outro-nome');

        $this->postJson($this->url($ws, "sites/{$site['id']}/regenerate"))->assertOk()->assertJsonPath('content.tagline', 'Estilo e tradição em cada corte');
    }

    public function test_tenant_isolation_on_sites_and_companies(): void
    {
        [$wsA, $ownerA] = $this->makeWorkspace('A');
        [$wsB, $ownerB] = $this->makeWorkspace('B');
        Sanctum::actingAs($ownerA);
        $site = $this->publishedSite($wsA);
        $companyA = $this->barbershop($wsA);

        Sanctum::actingAs($ownerB);
        $this->getJson($this->url($wsB, "sites/{$site['id']}"))->assertNotFound();
        $this->postJson($this->url($wsB, "sites/{$site['id']}/publish"))->assertNotFound();
        $this->postJson($this->url($wsB, 'sites'), ['company_id' => $companyA->id])->assertNotFound();
        $this->getJson($this->url($wsA, 'sites'))->assertNotFound();
        $this->getJson($this->url($wsB, 'sites'))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_permissions_viewer_roles_cannot_manage_sites(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $designer = $this->makeMember($ws, 'designer');
        $sales = $this->makeMember($ws, 'salesperson');
        $company = $this->barbershop($ws);

        Sanctum::actingAs($sales);
        $this->postJson($this->url($ws, 'sites'), ['company_id' => $company->id])->assertCreated();
        $this->getJson($this->url($ws, 'site-templates'))->assertOk()->assertJsonCount(11, 'data');

        Sanctum::actingAs($designer);
        $this->getJson($this->url($ws, 'sites'))->assertOk();
        $this->postJson($this->url($ws, 'sites'), ['company_id' => $company->id])->assertCreated();
    }

    public function test_suspended_workspace_sites_go_offline(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $site = $this->publishedSite($ws);

        $ws->forceFill(['status' => 'suspended'])->save();
        $this->get($site['url'])->assertNotFound();
    }

    public function test_landline_company_gets_no_whatsapp_and_message_is_refused_with_clear_reason(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $company = $this->barbershop($ws, ['phone' => '(12) 3883-4340']);
        $site = $this->publishedSite($ws, $company);

        $this->assertNull($site['content']['whatsapp']);
        $this->assertSame('landline', $site['content']['phone_kind']);
        $this->postJson($this->url($ws, "sites/{$site['id']}/messages"), ['variant' => 'direct'])
            ->assertStatus(422)->assertJsonValidationErrors('company');
        $this->getJson($this->url($ws, "companies/{$company->id}"))->assertOk()->assertJsonPath('phone_kind', 'landline')->assertJsonPath('whatsapp_likely', false);
    }

    public function test_companies_can_be_filtered_by_whatsapp_likely(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $this->barbershop($ws, ['name' => 'Celular', 'phone' => '12991055079']);
        $this->barbershop($ws, ['name' => 'Fixo', 'phone' => '1238834340']);
        $this->barbershop($ws, ['name' => 'Sem', 'phone' => null]);

        $this->getJson($this->url($ws, 'companies?whatsapp=1'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Celular')->assertJsonPath('data.0.whatsapp_likely', true);
        $this->getJson($this->url($ws, 'companies'))->assertOk()->assertJsonCount(3, 'data');
    }
}
