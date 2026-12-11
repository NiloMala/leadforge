<?php

namespace Tests\Feature;

use App\Models\Opportunity;
use App\Models\Order;
use App\Models\PipelineStage;
use App\Models\Proposal;
use App\Models\ProposalAcceptance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class ProposalFlowTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    /** @return array<string,mixed> */
    private function content(array $override = []): array
    {
        return $override + [
            'items' => [
                ['name' => 'Site profissional', 'kind' => 'one_time', 'quantity' => 1, 'unit_price_cents' => 150000],
                ['name' => 'Hospedagem e suporte', 'kind' => 'recurring', 'quantity' => 2, 'unit_price_cents' => 5000],
            ],
            'discount_cents' => 10000,
            'scope' => 'Site de 5 paginas',
            'delivery_days' => 15,
        ];
    }

    /** @return array{0:\App\Models\Workspace,1:\App\Models\User,2:\App\Models\Company,3:Opportunity} */
    private function scenario(): array
    {
        [$ws, $owner] = $this->makeWorkspace();
        $company = $this->makeCompany($ws, ['name' => 'Barbearia Alfa']);
        Sanctum::actingAs($owner);
        $opp = $this->inWorkspace($ws, fn () => app(\App\Services\OpportunityService::class)->create(['company_id' => $company->id, 'title' => 'Site Alfa'], true));

        return [$ws, $owner, $company, $opp];
    }

    private function createProposal($ws, $company, $opp, array $extra = []): array
    {
        return $this->postJson($this->url($ws, 'proposals'), $extra + [
            'company_id' => $company->id, 'opportunity_id' => $opp->id, 'title' => 'Proposta de site', 'content' => $this->content(),
        ])->assertCreated()->json();
    }

    private function publicUrl(string $token, string $suffix = ''): string
    {
        return "/api/v1/public/proposals/{$token}{$suffix}";
    }

    public function test_totals_are_computed_by_the_server(): void
    {
        [$ws, , $company, $opp] = $this->scenario();

        $p = $this->createProposal($ws, $company, $opp);

        $this->assertSame('P-0001', $p['number']);
        $this->assertSame('draft', $p['status']);
        $v = $p['versions'][0];
        $this->assertSame(140000, $v['one_time_cents']);   // 150000 - 10000 de desconto
        $this->assertSame(10000, $v['recurring_cents']);   // 2 x 5000
        $this->assertSame(10000, $v['content']['items'][1]['line_total_cents']);
    }

    public function test_discount_cannot_exceed_one_time_total(): void
    {
        [$ws, , $company, $opp] = $this->scenario();

        $this->postJson($this->url($ws, 'proposals'), [
            'company_id' => $company->id, 'title' => 'X', 'content' => $this->content(['discount_cents' => 999999]),
        ])->assertStatus(422)->assertJsonValidationErrors('content.discount_cents');
    }

    public function test_opportunity_must_belong_to_the_company(): void
    {
        [$ws, , $company, $opp] = $this->scenario();
        $other = $this->makeCompany($ws, ['name' => 'Outra']);

        $this->postJson($this->url($ws, 'proposals'), [
            'company_id' => $other->id, 'opportunity_id' => $opp->id, 'title' => 'X', 'content' => $this->content(),
        ])->assertStatus(422)->assertJsonValidationErrors('opportunity_id');
    }

    public function test_send_locks_version_issues_token_and_moves_funnel(): void
    {
        [$ws, , $company, $opp] = $this->scenario();
        $p = $this->createProposal($ws, $company, $opp);

        $sent = $this->postJson($this->url($ws, "proposals/{$p['id']}/send"))->assertOk();

        $token = $sent->json('token');
        $this->assertSame(48, strlen($token));
        $this->assertStringContainsString($token, $sent->json('public_url'));
        $this->assertSame('sent', $sent->json('status'));
        $this->assertNotNull($sent->json('versions.0.locked_at'));
        $this->assertArrayNotHasKey('token_hash', $sent->json());
        // O token nunca volta em leituras posteriores nem e guardado em claro.
        $this->assertArrayNotHasKey('token', $this->getJson($this->url($ws, "proposals/{$p['id']}"))->assertOk()->json());
        $this->inWorkspace($ws, function () use ($token, $opp) {
            $this->assertNotSame($token, Proposal::query()->first()->token_hash);
            $this->assertSame('proposta_enviada', Opportunity::query()->with('stage')->find($opp->id)->stage->key);
        });
    }

    public function test_public_page_shows_locked_content_without_internal_ids(): void
    {
        [$ws, , $company, $opp] = $this->scenario();
        $token = $this->postJson($this->url($ws, 'proposals/'.$this->createProposal($ws, $company, $opp)['id'].'/send'))->json('token');

        $this->app['auth']->forgetGuards();
        $res = $this->getJson($this->publicUrl($token))->assertOk()
            ->assertJsonPath('company_name', 'Barbearia Alfa')
            ->assertJsonPath('one_time_cents', 140000)
            ->assertJsonPath('can_respond', true);
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertArrayNotHasKey('id', $res->json());
        $this->assertArrayNotHasKey('workspace_id', $res->json());
        $this->getJson($this->publicUrl(str_repeat('a', 48)))->assertNotFound();
    }

    public function test_editing_after_send_creates_new_version_and_revokes_old_link(): void
    {
        [$ws, , $company, $opp] = $this->scenario();
        $p = $this->createProposal($ws, $company, $opp);
        $oldToken = $this->postJson($this->url($ws, "proposals/{$p['id']}/send"))->json('token');

        $edited = $this->patchJson($this->url($ws, "proposals/{$p['id']}"), [
            'content' => $this->content(['discount_cents' => 0]),
        ])->assertOk();

        $this->assertSame(2, $edited->json('current_version'));
        $this->assertSame('draft', $edited->json('status'));
        $this->assertCount(2, $edited->json('versions'));
        // A versao 1 continua intacta (imutavel), a 2 e o novo rascunho.
        $this->assertSame(140000, collect($edited->json('versions'))->firstWhere('version', 1)['one_time_cents']);
        $this->assertSame(150000, collect($edited->json('versions'))->firstWhere('version', 2)['one_time_cents']);
        $this->getJson($this->publicUrl($oldToken))->assertNotFound();
    }

    public function test_draft_is_edited_in_place(): void
    {
        [$ws, , $company, $opp] = $this->scenario();
        $p = $this->createProposal($ws, $company, $opp);

        $edited = $this->patchJson($this->url($ws, "proposals/{$p['id']}"), ['title' => 'Novo titulo', 'content' => $this->content(['discount_cents' => 0])])->assertOk();

        $this->assertSame(1, $edited->json('current_version'));
        $this->assertCount(1, $edited->json('versions'));
        $this->assertSame('Novo titulo', $edited->json('title'));
    }

    public function test_acceptance_creates_one_order_wins_opportunity_and_is_idempotent(): void
    {
        [$ws, , $company, $opp] = $this->scenario();
        $token = $this->postJson($this->url($ws, 'proposals/'.$this->createProposal($ws, $company, $opp)['id'].'/send'))->json('token');

        $this->postJson($this->publicUrl($token, '/accept'), ['name' => 'Joao', 'email' => 'joao@x.test'])
            ->assertStatus(422)->assertJsonValidationErrors('agree');

        $payload = ['name' => 'Joao da Silva', 'email' => 'joao@x.test', 'agree' => true];
        $this->postJson($this->publicUrl($token, '/accept'), $payload)->assertOk()->assertJsonPath('status', 'accepted')->assertJsonPath('can_respond', false);
        $this->postJson($this->publicUrl($token, '/accept'), $payload)->assertOk()->assertJsonPath('status', 'accepted');

        $this->inWorkspace($ws, function () use ($opp) {
            $this->assertSame(1, Order::query()->count());
            $this->assertSame(1, ProposalAcceptance::query()->count());
            $order = Order::query()->first();
            $this->assertSame('awaiting_payment', $order->status);
            $this->assertSame(140000, $order->one_time_cents);
            $this->assertSame(10000, $order->recurring_cents);
            $this->assertCount(10, $order->checklist);
            $opportunity = Opportunity::query()->with('stage')->find($opp->id);
            $this->assertSame('won', $opportunity->status);
            $this->assertSame('ganho', $opportunity->stage->key);
            $acceptance = ProposalAcceptance::query()->first();
            $this->assertSame(64, strlen($acceptance->content_hash));
            $this->assertNotNull($acceptance->ip_address);
        });
    }

    public function test_expired_proposal_cannot_be_accepted(): void
    {
        [$ws, , $company, $opp] = $this->scenario();
        $p = $this->createProposal($ws, $company, $opp);
        $token = $this->postJson($this->url($ws, "proposals/{$p['id']}/send"))->json('token');
        $this->inWorkspace($ws, fn () => Proposal::query()->update(['valid_until' => now()->subDays(2)->toDateString()]));

        $this->getJson($this->publicUrl($token))->assertOk()->assertJsonPath('status', 'expired')->assertJsonPath('can_respond', false);
        $this->postJson($this->publicUrl($token, '/accept'), ['name' => 'Joao da Silva', 'email' => 'j@x.test', 'agree' => true])->assertStatus(422);
        $this->inWorkspace($ws, fn () => $this->assertSame(0, Order::query()->count()));
    }

    public function test_decline_records_reason_and_blocks_acceptance(): void
    {
        [$ws, , $company, $opp] = $this->scenario();
        $p = $this->createProposal($ws, $company, $opp);
        $token = $this->postJson($this->url($ws, "proposals/{$p['id']}/send"))->json('token');

        $this->postJson($this->publicUrl($token, '/decline'), ['reason' => 'Muito caro'])->assertOk()->assertJsonPath('status', 'declined');
        $this->postJson($this->publicUrl($token, '/accept'), ['name' => 'Joao da Silva', 'email' => 'j@x.test', 'agree' => true])->assertStatus(422);

        $detail = $this->getJson($this->url($ws, "proposals/{$p['id']}"))->assertOk();
        $this->assertSame('Muito caro', $detail->json('decline_reason'));
        // Recusada pode voltar a ser negociada: editar abre nova versao.
        $this->patchJson($this->url($ws, "proposals/{$p['id']}"), ['content' => $this->content()])->assertOk()->assertJsonPath('current_version', 2);
    }

    public function test_accepted_and_canceled_proposals_are_frozen(): void
    {
        [$ws, , $company, $opp] = $this->scenario();
        $p = $this->createProposal($ws, $company, $opp);
        $token = $this->postJson($this->url($ws, "proposals/{$p['id']}/send"))->json('token');
        $this->postJson($this->publicUrl($token, '/accept'), ['name' => 'Joao da Silva', 'email' => 'j@x.test', 'agree' => true])->assertOk();

        $this->patchJson($this->url($ws, "proposals/{$p['id']}"), ['title' => 'Alterado'])->assertStatus(422);
        $this->postJson($this->url($ws, "proposals/{$p['id']}/cancel"))->assertStatus(422);

        $second = $this->createProposal($ws, $company, $opp);
        $t2 = $this->postJson($this->url($ws, "proposals/{$second['id']}/send"))->json('token');
        $this->postJson($this->url($ws, "proposals/{$second['id']}/cancel"))->assertOk()->assertJsonPath('status', 'canceled');
        $this->getJson($this->publicUrl($t2))->assertNotFound();
    }

    public function test_revoke_link_kills_the_token(): void
    {
        [$ws, , $company, $opp] = $this->scenario();
        $p = $this->createProposal($ws, $company, $opp);
        $token = $this->postJson($this->url($ws, "proposals/{$p['id']}/send"))->json('token');

        $this->postJson($this->url($ws, "proposals/{$p['id']}/revoke-link"))->assertOk()->assertJsonPath('status', 'draft');
        $this->getJson($this->publicUrl($token))->assertNotFound();
    }

    public function test_order_payment_checklist_and_completion(): void
    {
        [$ws, , $company, $opp] = $this->scenario();
        $p = $this->createProposal($ws, $company, $opp);
        $token = $this->postJson($this->url($ws, "proposals/{$p['id']}/send"))->json('token');
        $this->postJson($this->publicUrl($token, '/accept'), ['name' => 'Joao da Silva', 'email' => 'j@x.test', 'agree' => true])->assertOk();
        $orderId = $this->getJson($this->url($ws, 'orders'))->assertOk()->json('data.0.id');

        $this->postJson($this->url($ws, "orders/{$orderId}/checklist/pagamento"), ['done' => true])->assertStatus(422);
        $paid = $this->postJson($this->url($ws, "orders/{$orderId}/payment"), ['reference' => 'PIX-123'])->assertOk()
            ->assertJsonPath('status', 'onboarding')->assertJsonPath('payment_status', 'paid');
        $this->assertTrue(collect($paid->json('checklist'))->firstWhere('key', 'pagamento')['done']);
        $this->postJson($this->url($ws, "orders/{$orderId}/payment"))->assertOk()->assertJsonPath('payment_reference', 'PIX-123'); // idempotente

        $keys = array_values(array_diff(array_keys(Order::CHECKLIST), ['pagamento']));
        foreach ($keys as $i => $key) {
            $res = $this->postJson($this->url($ws, "orders/{$orderId}/checklist/{$key}"), ['done' => true])->assertOk();
            $this->assertSame($i === count($keys) - 1 ? 'completed' : 'onboarding', $res->json('status'));
        }
        $this->postJson($this->url($ws, "orders/{$orderId}/checklist/treinamento"), ['done' => false])->assertOk()->assertJsonPath('status', 'onboarding');
        $this->postJson($this->url($ws, "orders/{$orderId}/checklist/inexistente"), ['done' => true])->assertStatus(422);
    }

    public function test_cancel_paid_order_requires_refund_flow(): void
    {
        [$ws, , $company, $opp] = $this->scenario();
        $p = $this->createProposal($ws, $company, $opp);
        $token = $this->postJson($this->url($ws, "proposals/{$p['id']}/send"))->json('token');
        $this->postJson($this->publicUrl($token, '/accept'), ['name' => 'Joao da Silva', 'email' => 'j@x.test', 'agree' => true]);
        $orderId = $this->getJson($this->url($ws, 'orders'))->json('data.0.id');
        $this->postJson($this->url($ws, "orders/{$orderId}/payment"))->assertOk();

        $this->postJson($this->url($ws, "orders/{$orderId}/refund"))->assertStatus(422);
        $this->postJson($this->url($ws, "orders/{$orderId}/cancel"), ['reason' => 'Cliente desistiu'])->assertOk()
            ->assertJsonPath('status', 'canceled')->assertJsonPath('payment_status', 'refund_due');
        $this->postJson($this->url($ws, "orders/{$orderId}/payment"))->assertStatus(422);
        $this->postJson($this->url($ws, "orders/{$orderId}/refund"))->assertOk()->assertJsonPath('payment_status', 'refunded');
    }

    public function test_reports_separate_mrr_from_one_time_revenue(): void
    {
        [$ws, , $company, $opp] = $this->scenario();
        $this->getJson($this->url($ws, 'reports/proposals'))->assertOk()->assertJsonPath('acceptance_rate', null)->assertJsonPath('sent', 0);

        $p = $this->createProposal($ws, $company, $opp);
        $token = $this->postJson($this->url($ws, "proposals/{$p['id']}/send"))->json('token');
        $this->postJson($this->publicUrl($token, '/accept'), ['name' => 'Joao da Silva', 'email' => 'j@x.test', 'agree' => true]);
        $orderId = $this->getJson($this->url($ws, 'orders'))->json('data.0.id');

        // Antes do pagamento nao ha MRR (receita so conta quando liquidada).
        $this->getJson($this->url($ws, 'reports/revenue'))->assertOk()
            ->assertJsonPath('mrr_cents', 0)->assertJsonPath('awaiting_payment_cents', 140000)->assertJsonPath('source', 'customer_contracts');
        $this->postJson($this->url($ws, "orders/{$orderId}/payment"));
        $this->getJson($this->url($ws, 'reports/revenue'))->assertOk()
            ->assertJsonPath('mrr_cents', 10000)->assertJsonPath('one_time_paid_in_period_cents', 140000)->assertJsonPath('awaiting_payment_cents', 0);
        $this->getJson($this->url($ws, 'reports/proposals'))->assertOk()
            ->assertJsonPath('sent', 1)->assertJsonPath('accepted', 1)->assertJsonPath('acceptance_rate', 100);
    }

    public function test_permissions_and_tenant_isolation(): void
    {
        [$ws, $owner, $company, $opp] = $this->scenario();
        $p = $this->createProposal($ws, $company, $opp);

        $designer = $this->makeMember($ws, 'designer');
        Sanctum::actingAs($designer);
        $this->getJson($this->url($ws, 'proposals'))->assertForbidden();
        $this->getJson($this->url($ws, 'orders'))->assertForbidden();

        $seller = $this->makeMember($ws, 'salesperson');
        Sanctum::actingAs($seller);
        $this->getJson($this->url($ws, 'proposals'))->assertOk();
        $this->postJson($this->url($ws, 'orders/1/payment'))->assertForbidden();
        $this->getJson($this->url($ws, 'reports/revenue'))->assertForbidden();

        [$other, $otherOwner] = $this->makeWorkspace('Beta');
        Sanctum::actingAs($otherOwner);
        $this->getJson($this->url($other, "proposals/{$p['id']}"))->assertNotFound();
        $this->assertSame(0, count($this->getJson($this->url($other, 'proposals'))->json('data')));
        $foreign = $this->makeCompany($ws, ['name' => 'De outro']);
        $this->postJson($this->url($other, 'proposals'), ['company_id' => $foreign->id, 'title' => 'X', 'content' => $this->content()])
            ->assertStatus(422)->assertJsonValidationErrors('company_id');
    }

    public function test_report_period_closes_on_the_business_day_not_utc(): void
    {
        // 22:30 em Brasilia de 10/12 = 01:30 UTC de 11/12: o front envia a data LOCAL (10/12).
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-11 01:30:00', 'UTC'));
        [$ws, , $company, $opp] = $this->scenario();
        $p = $this->createProposal($ws, $company, $opp);
        $token = $this->postJson($this->url($ws, "proposals/{$p['id']}/send"))->json('token');
        $this->postJson($this->publicUrl($token, '/accept'), ['name' => 'Joao da Silva', 'email' => 'j@x.test', 'agree' => true])->assertOk();

        $this->getJson($this->url($ws, 'reports/proposals?from=2026-12-10&to=2026-12-10'))->assertOk()
            ->assertJsonPath('sent', 1)->assertJsonPath('period.from', '2026-12-10')->assertJsonPath('period.to', '2026-12-10');
        $this->getJson($this->url($ws, 'reports/revenue?from=2026-12-10&to=2026-12-10'))->assertOk()->assertJsonPath('orders_in_period', 1);
        // Sem datas: o padrao tambem fecha no dia local (10/12), nao em 11/12.
        $this->getJson($this->url($ws, 'reports/proposals'))->assertOk()->assertJsonPath('period.to', '2026-12-10')->assertJsonPath('sent', 1);
        // O dia seguinte local nao contem nada.
        $this->getJson($this->url($ws, 'reports/proposals?from=2026-12-11&to=2026-12-11'))->assertOk()->assertJsonPath('sent', 0);
        $this->getJson($this->url($ws, 'dashboard?from=2026-12-10&to=2026-12-10'))->assertOk()->assertJsonPath('period.to', '2026-12-10');
    }
}
