<?php

namespace Tests\Feature;

use App\Models\PipelineStage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class CrmTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    private function stageId($ws, string $key): int
    {
        return $this->inWorkspace($ws, fn () => PipelineStage::query()->where('key', $key)->firstOrFail()->id);
    }

    public function test_new_workspace_has_the_default_funnel(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);

        $stages = $this->getJson($this->url($ws, 'pipelines'))->assertOk()->json('0.stages');

        $this->assertSame(
            ['Novo', 'Qualificado', 'Em analise', 'Demonstracao pronta', 'Contato realizado', 'Em negociacao', 'Proposta enviada', 'Ganho', 'Perdido'],
            array_column($stages, 'name')
        );
    }

    public function test_opportunity_starts_in_first_stage_with_timeline_event(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $company = $this->makeCompany($ws);
        Sanctum::actingAs($owner);

        $created = $this->postJson($this->url($ws, 'opportunities'), ['company_id' => $company->id, 'title' => 'Site para a empresa', 'estimated_value_cents' => 149000])
            ->assertCreated()->assertJsonPath('stage.key', 'novo')->assertJsonPath('status', 'open')->assertJsonPath('owner.id', $owner->id);

        $detail = $this->getJson($this->url($ws, 'opportunities/'.$created->json('id')))->assertOk();
        $this->assertSame('created', $detail->json('events.0.type'));
    }

    public function test_duplicate_open_opportunity_requires_confirmation(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $company = $this->makeCompany($ws);
        $product = $this->makeProduct($ws, 'Site');
        Sanctum::actingAs($owner);
        $payload = ['company_id' => $company->id, 'product_id' => $product->id, 'title' => 'Site'];
        $first = $this->postJson($this->url($ws, 'opportunities'), $payload)->assertCreated();

        $this->postJson($this->url($ws, 'opportunities'), $payload)
            ->assertStatus(409)->assertJsonPath('code', 'duplicate_open_opportunity')->assertJsonPath('opportunity_id', $first->json('id'));
        $this->postJson($this->url($ws, 'opportunities'), $payload + ['confirm_duplicate' => true])->assertCreated();

        // Produto diferente nao e duplicidade.
        $other = $this->makeProduct($ws, 'Automacao', 'automation');
        $this->postJson($this->url($ws, 'opportunities'), ['product_id' => $other->id] + $payload)->assertCreated();
    }

    public function test_moving_to_lost_requires_a_reason_and_to_won_closes_the_opportunity(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $company = $this->makeCompany($ws);
        Sanctum::actingAs($owner);
        $id = $this->postJson($this->url($ws, 'opportunities'), ['company_id' => $company->id, 'title' => 'Op'])->json('id');
        $lost = $this->stageId($ws, 'perdido');
        $won = $this->stageId($ws, 'ganho');
        $path = $this->url($ws, "opportunities/{$id}/stage");

        $this->patchJson($path, ['stage_id' => $lost])->assertStatus(422)->assertJsonValidationErrors('lost_reason');
        $this->patchJson($path, ['stage_id' => $lost, 'lost_reason' => 'Sem orcamento'])
            ->assertOk()->assertJsonPath('status', 'lost')->assertJsonPath('lost_reason', 'Sem orcamento');
        $closed = $this->patchJson($path, ['stage_id' => $won])->assertOk()->assertJsonPath('status', 'won')->assertJsonPath('lost_reason', null);
        $this->assertNotNull($closed->json('closed_at'));

        $this->patchJson($path, ['stage_id' => $this->stageId($ws, 'em_negociacao')])
            ->assertOk()->assertJsonPath('status', 'open')->assertJsonPath('closed_at', null);

        $types = collect($this->getJson($this->url($ws, "opportunities/{$id}"))->json('events'))->pluck('type');
        $this->assertSame(3, $types->filter(fn ($t) => $t === 'stage_changed')->count());
    }

    public function test_stage_of_another_workspace_cannot_be_used(): void
    {
        [$a, $ownerA] = $this->makeWorkspace('Alfa');
        [$b] = $this->makeWorkspace('Beta');
        $company = $this->makeCompany($a);
        Sanctum::actingAs($ownerA);
        $id = $this->postJson($this->url($a, 'opportunities'), ['company_id' => $company->id, 'title' => 'Op'])->json('id');

        $this->patchJson($this->url($a, "opportunities/{$id}/stage"), ['stage_id' => $this->stageId($b, 'ganho')])->assertNotFound();
    }

    public function test_notes_register_interaction_and_tasks_can_be_completed(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $company = $this->makeCompany($ws);
        Sanctum::actingAs($owner);
        $id = $this->postJson($this->url($ws, 'opportunities'), ['company_id' => $company->id, 'title' => 'Op'])->json('id');

        $this->postJson($this->url($ws, "opportunities/{$id}/notes"), ['body' => 'Liguei, pediu retorno amanha.'])->assertCreated();
        $detail = $this->getJson($this->url($ws, "opportunities/{$id}"))->assertOk();
        $this->assertNotNull($detail->json('last_interaction_at'));
        $this->assertSame('Liguei, pediu retorno amanha.', $detail->json('notes.0.body'));

        $task = $this->postJson($this->url($ws, 'tasks'), ['title' => 'Retornar', 'due_at' => now()->subDay()->toIso8601String(), 'opportunity_id' => $id])->assertCreated();
        $this->assertCount(1, $this->getJson($this->url($ws, 'tasks?overdue=1'))->json('data'));
        $this->getJson($this->url($ws, 'dashboard'))->assertJsonPath('tasks.overdue', 1);

        $this->patchJson($this->url($ws, 'tasks/'.$task->json('id')), ['completed' => true])->assertOk();
        $this->assertCount(0, $this->getJson($this->url($ws, 'tasks?overdue=1'))->json('data'));
        $this->assertCount(1, $this->getJson($this->url($ws, 'tasks?completed=1'))->json('data'));
        $this->getJson($this->url($ws, 'dashboard'))->assertJsonPath('tasks.overdue', 0);
    }

    public function test_dashboard_reflects_pipeline_counts_and_win_rate(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $ids = [];
        foreach ([100000, 200000] as $i => $value) {
            $company = $this->makeCompany($ws, ['name' => "E$i"]);
            $ids[] = $this->postJson($this->url($ws, 'opportunities'), ['company_id' => $company->id, 'title' => "Op $i", 'estimated_value_cents' => $value])->json('id');
        }
        $this->patchJson($this->url($ws, "opportunities/{$ids[0]}/stage"), ['stage_id' => $this->stageId($ws, 'ganho')])->assertOk();

        $dash = $this->getJson($this->url($ws, 'dashboard'))->assertOk();
        $dash->assertJsonPath('opportunities.open_count', 1)
            ->assertJsonPath('opportunities.open_value_cents', 200000)
            ->assertJsonPath('opportunities.won_count', 1)
            ->assertJsonPath('opportunities.won_value_cents', 100000);
        $this->assertEquals(1, $dash->json('opportunities.win_rate'));
        $this->assertNotEmpty($dash->json('recent_activity'));
        $this->assertSame('stage_changed', $dash->json('recent_activity.0.type'));
    }

    public function test_members_endpoint_lists_only_the_current_workspace_team(): void
    {
        [$a, $ownerA] = $this->makeWorkspace('Alfa');
        [$b, $ownerB] = $this->makeWorkspace('Beta');
        $seller = $this->makeMember($a, 'salesperson');
        Sanctum::actingAs($seller);

        $members = $this->getJson($this->url($a, 'members'))->assertOk()->json('data');

        $this->assertEqualsCanonicalizing([$ownerA->id, $seller->id], array_column($members, 'id'));
        $this->assertNotContains($ownerB->id, array_column($members, 'id'));
        $this->assertSame(['id', 'name', 'email', 'role'], array_keys($members[0]));

        Sanctum::actingAs($this->makeMember($a, 'designer'));
        $this->getJson($this->url($a, 'members'))->assertForbidden();
    }

    public function test_viewer_roles_cannot_change_the_crm(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $company = $this->makeCompany($ws);
        Sanctum::actingAs($owner);
        $id = $this->postJson($this->url($ws, 'opportunities'), ['company_id' => $company->id, 'title' => 'Op'])->json('id');

        Sanctum::actingAs($this->makeMember($ws, 'designer'));
        $this->patchJson($this->url($ws, "opportunities/{$id}/stage"), ['stage_id' => $this->stageId($ws, 'ganho')])->assertForbidden();
    }
}
