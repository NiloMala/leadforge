<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\PartnerProduct;
use App\Models\Showcase;
use App\Models\Task;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class TodayQueueTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private Workspace $ws;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
        [$this->ws, $owner] = $this->makeWorkspace('Alfa');
        PartnerProduct::create([
            'name' => 'BarberFlow', 'slug' => 'barberflow', 'segments' => ['barbearia'], 'landing_url' => 'https://barberflow.teatende.online/',
            'price_cents' => 5900, 'commission_percent' => 30, 'active' => true,
        ]);
        Sanctum::actingAs($owner);
        $this->postJson($this->url($this->ws, 'catalog/partner-products/sync'))->assertOk();
    }

    private function lead(string $name, string $phone, array $attrs = []): Company
    {
        $company = $this->makeCompany($this->ws, $attrs + ['name' => $name, 'segment' => 'barbearia', 'city' => 'Ubatuba', 'phone' => $phone]);
        $this->postJson($this->url($this->ws, "companies/{$company->id}/intelligence/recalculate"))->assertOk();

        return $company;
    }

    private function queue(string $query = ''): array
    {
        return $this->getJson($this->url($this->ws, 'today'.$query))->assertOk()->json();
    }

    private function names(array $items): array
    {
        return array_map(fn ($i) => $i['company']['name'], $items);
    }

    public function test_new_leads_skip_those_who_cannot_or_should_not_be_contacted(): void
    {
        $this->lead('Fixo', '1238331737');
        $this->lead('Bom', '12999990001');
        $this->lead('Opt out', '12999990002', ['do_not_contact' => true]);
        $this->lead('Desqualificado', '12999990003', ['status' => 'disqualified']);
        $this->lead('Demo', '12999990004', ['is_demo' => true]);
        $this->lead('Contatado', '12999990005', ['contacted_at' => now()->subDays(3)]);
        $this->lead('Sem canal', '');

        $q = $this->queue();
        $this->assertSame(['Bom', 'Fixo'], $this->names($q['new']));
        $this->assertStringStartsWith('https://wa.me/5512999990001', $q['new'][0]['whatsapp_url']);
        $this->assertStringContainsString('BarberFlow', $q['new'][0]['message']);
        $this->assertNull($q['new'][1]['whatsapp_url'], 'fixo nao oferece WhatsApp');
        $this->assertSame([], $q['hot']);
        $this->assertSame([], $q['followups']);
    }

    public function test_goal_shrinks_as_first_contacts_are_made(): void
    {
        foreach ([1, 2, 3] as $i) {
            $this->lead("Lead {$i}", "1299999000{$i}");
        }
        $q = $this->queue('?goal=2');
        $this->assertCount(2, $q['new']);

        $this->postJson($this->url($this->ws, "companies/{$q['new'][0]['company']['id']}/contacted"))->assertOk();
        $after = $this->queue('?goal=2');
        $this->assertCount(1, $after['new']);
        $this->assertSame(1, $after['progress']['contacted_today']);
        $this->assertSame([], $after['followups'], 'o primeiro follow-up e so daqui a 2 dias');
    }

    public function test_only_one_overdue_followup_per_company_per_day(): void
    {
        $c = $this->lead('Atrasado', '12999990001');
        $this->postJson($this->url($this->ws, "companies/{$c->id}/contacted"))->assertOk();

        $this->travel(5)->days(); // passos 1 e 2 vencidos
        $q = $this->queue();
        $this->assertSame([1], array_column($q['followups'], 'step'));

        $this->patchJson($this->url($this->ws, "tasks/{$q['followups'][0]['task_id']}"), ['completed' => true])->assertOk();
        $done = $this->queue();
        $this->assertSame([], $done['followups']);
        $this->assertSame(1, $done['progress']['messages_today']);

        $this->travel(1)->days();
        $this->assertSame([2], array_column($this->queue()['followups'], 'step'));

        $this->postJson($this->url($this->ws, "companies/{$c->id}/replied"))->assertOk();
        $after = $this->queue();
        $this->assertSame([], $after['followups']);
        $this->assertSame(1, $after['progress']['replied_today']);
        $this->assertSame(0, $after['progress']['messages_today'], 'encerrar por resposta nao e mensagem enviada');
    }

    public function test_hot_lead_appears_once_and_opt_out_removes_it(): void
    {
        $c = $this->lead('Quente', '12999990001');
        $this->postJson($this->url($this->ws, "companies/{$c->id}/contacted"))->assertOk();
        $this->travel(3)->days();
        $token = $this->inWorkspace($this->ws, fn () => Showcase::query()->value('token'));
        $this->get("/apresentacao/{$token}", ['User-Agent' => 'Mozilla/5.0 (iPhone)'])->assertOk();

        $q = $this->queue();
        $this->assertSame(['Quente'], $this->names($q['hot']));
        $this->assertSame(1, $q['hot'][0]['showcase']['views_count']);
        $this->assertSame([], $q['followups'], 'nao repete a empresa');

        $this->inWorkspace($this->ws, fn () => $c->fresh()->forceFill(['do_not_contact' => true])->save());
        $this->assertSame([], $this->queue()['hot']);
        $this->assertSame(5, $this->inWorkspace($this->ws, fn () => Task::query()->count()));
    }

    public function test_salesperson_can_work_the_queue_and_other_workspaces_are_isolated(): void
    {
        $c = $this->lead('Alvo', '12999990001');
        Sanctum::actingAs($this->makeMember($this->ws, 'salesperson'));
        $this->assertCount(1, $this->queue()['new']);
        $this->postJson($this->url($this->ws, "companies/{$c->id}/contacted"))->assertOk();
        $this->postJson($this->url($this->ws, "companies/{$c->id}/replied"))->assertOk();

        [$other, $otherOwner] = $this->makeWorkspace('Beta');
        Sanctum::actingAs($otherOwner);
        $this->assertSame([], $this->getJson($this->url($other, 'today'))->assertOk()->json('new'));
    }
}
