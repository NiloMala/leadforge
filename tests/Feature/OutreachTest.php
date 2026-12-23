<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\PartnerProduct;
use App\Models\Showcase;
use App\Models\Task;
use Database\Seeders\HubPartnerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class OutreachTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    /** @return array{0:\App\Models\Workspace,1:Company} */
    private function lead(array $attrs = []): array
    {
        [$ws, $owner] = $this->makeWorkspace('Alfa');
        PartnerProduct::create([
            'name' => 'BarberFlow', 'slug' => 'barberflow', 'segments' => ['barbearia'], 'landing_url' => 'https://barberflow.teatende.online/',
            'price_cents' => 5900, 'commission_percent' => 30, 'active' => true,
        ]);
        $this->seed(HubPartnerSeeder::class);
        Sanctum::actingAs($owner);
        $this->postJson($this->url($ws, 'catalog/partner-products/sync'))->assertOk();
        $company = $this->makeCompany($ws, $attrs + ['name' => 'Barbearia Navalha', 'segment' => 'barbearia', 'city' => 'Caraguatatuba', 'phone' => '12999991111', 'rating' => 4.8, 'review_count' => 120]);

        return [$ws, $company];
    }

    public function test_opening_uses_real_findings_and_offers_audio_and_instagram_dm(): void
    {
        [$ws, $company] = $this->lead(['instagram' => '@navalha.barber', 'online_booking' => false]);

        $rec = $this->postJson($this->url($ws, "companies/{$company->id}/intelligence/recalculate"))->assertOk()->json('recommendations.0') ?? $this->getJson($this->url($ws, "companies/{$company->id}/intelligence"))->json('recommendations.0');
        $opening = $rec['approach']['opening'];
        $this->assertStringContainsString('nota 4,8 no Google', $opening);
        $this->assertStringContainsString('agendamento', $opening);
        $this->assertStringContainsString('preferir não receber', $opening);
        $this->assertStringNotContainsString('http', $opening);
        $this->assertSame('https://ig.me/m/navalha.barber', $rec['approach']['instagram_dm_url']);
        $this->assertStringContainsString('Posso te mandar um resumo', $rec['approach']['audio_script']);
    }

    public function test_marking_contact_creates_the_cadence_once_and_moves_the_funnel(): void
    {
        [$ws, $company] = $this->lead();

        $r = $this->postJson($this->url($ws, "companies/{$company->id}/contacted"))->assertOk()->json();
        $this->assertSame(4, $r['tasks_created']);
        $tasks = $this->inWorkspace($ws, fn () => Task::query()->where('company_id', $company->id)->orderBy('cadence_step')->get());
        $this->assertCount(4, $tasks);
        $this->assertStringContainsString('/apresentacao/', $tasks[0]->message);
        $this->assertStringNotContainsString('http', $tasks[1]->message, 'o passo do video so pergunta, sem link');
        $this->assertTrue($tasks[0]->due_at->lt($tasks[3]->due_at));
        $this->assertSame('contato_realizado', $this->inWorkspace($ws, fn () => Opportunity::query()->where('company_id', $company->id)->first()->stage->key));

        // Repetir nao duplica as tarefas.
        $this->assertSame(0, $this->postJson($this->url($ws, "companies/{$company->id}/contacted"))->assertOk()->json('tasks_created'));
        $this->assertSame(4, $this->inWorkspace($ws, fn () => Task::query()->where('company_id', $company->id)->count()));
    }

    public function test_reply_stops_the_cadence_and_moves_to_negotiation(): void
    {
        [$ws, $company] = $this->lead();
        $this->postJson($this->url($ws, "companies/{$company->id}/contacted"))->assertOk();

        $r = $this->postJson($this->url($ws, "companies/{$company->id}/replied"))->assertOk()->json();
        $this->assertSame(4, $r['tasks_closed']);
        $this->assertSame(0, $this->inWorkspace($ws, fn () => Task::query()->where('company_id', $company->id)->whereNull('completed_at')->count()));
        $this->assertSame('em_negociacao', $this->inWorkspace($ws, fn () => Opportunity::query()->where('company_id', $company->id)->first()->stage->key));
        $this->assertNotNull($this->inWorkspace($ws, fn () => $company->fresh()->replied_at));
    }

    public function test_do_not_contact_and_roles_without_crm_are_refused(): void
    {
        [$ws, $company] = $this->lead(['do_not_contact' => true]);
        $this->postJson($this->url($ws, "companies/{$company->id}/contacted"))->assertStatus(422);

        $other = $this->makeCompany($ws, ['name' => 'Outra', 'segment' => 'barbearia']);
        Sanctum::actingAs($this->makeMember($ws, 'prospector'));
        $this->postJson($this->url($ws, "companies/{$other->id}/contacted"))->assertForbidden();
    }

    public function test_first_showcase_view_creates_one_hot_task_unless_replied(): void
    {
        [$ws, $company] = $this->lead();
        $this->postJson($this->url($ws, "companies/{$company->id}/contacted"))->assertOk();
        $token = $this->inWorkspace($ws, fn () => Showcase::query()->where('company_id', $company->id)->value('token'));

        $page = $this->get("/apresentacao/{$token}", ['User-Agent' => 'Mozilla/5.0 (iPhone)'])->assertOk();
        $page->assertSee('Raio-X da presença digital');
        $this->assertSame(1, $this->inWorkspace($ws, fn () => Task::query()->where('company_id', $company->id)->where('kind', 'hot')->count()));

        $this->get("/apresentacao/{$token}", ['User-Agent' => 'Mozilla/5.0 (Android)'])->assertOk();
        $this->assertSame(1, $this->inWorkspace($ws, fn () => Task::query()->where('company_id', $company->id)->where('kind', 'hot')->count()), 'nao duplica');
    }

    public function test_funnel_counts_by_segment(): void
    {
        [$ws, $company] = $this->lead();
        $this->makeCompany($ws, ['name' => 'Sem contato', 'segment' => 'barbearia']);
        $this->postJson($this->url($ws, "companies/{$company->id}/contacted"))->assertOk();
        $this->postJson($this->url($ws, "companies/{$company->id}/replied"))->assertOk();

        $r = $this->getJson($this->url($ws, 'funnel?group=segment'))->assertOk()->json();
        $row = collect($r['groups'])->firstWhere('key', 'barbearia');
        $this->assertSame('Barbearia', $row['label']);
        $this->assertSame(2, $row['counts']['total']);
        $this->assertSame(1, $row['counts']['contacted']);
        $this->assertSame(1, $row['counts']['replied']);
        $this->assertEquals(100.0, $row['rates']['replied_of_contacted']);
    }
}
