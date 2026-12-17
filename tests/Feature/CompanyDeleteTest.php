<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\ProspectIntake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class CompanyDeleteTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    public function test_owner_deletes_a_lead_with_its_dependents_and_it_is_audited(): void
    {
        [$ws, $owner] = $this->makeWorkspace('Alfa');
        Sanctum::actingAs($owner);
        $company = $this->makeCompany($ws, ['name' => 'Nao Qualificou', 'phone' => '12997771234']);
        $this->inWorkspace($ws, fn () => ProspectIntake::create(['company_id' => $company->id, 'origin' => 'muse', 'campaign' => 'C']));

        $this->deleteJson($this->url($ws, "companies/{$company->id}"))->assertNoContent();

        $this->assertDatabaseMissing('companies', ['id' => $company->id]);
        $this->assertSame(0, \DB::table('prospect_intakes')->where('company_id', $company->id)->count());
        $log = AuditLog::query()->where('action', 'company.deleted')->first();
        $this->assertNotNull($log);
        $this->assertSame('Nao Qualificou', $log->metadata['name']);
        $this->getJson($this->url($ws, "companies/{$company->id}"))->assertNotFound();
    }

    public function test_do_not_contact_lead_cannot_be_deleted(): void
    {
        [$ws, $owner] = $this->makeWorkspace('Alfa');
        Sanctum::actingAs($owner);
        $company = $this->makeCompany($ws, ['name' => 'Opt Out', 'do_not_contact' => true]);

        $this->deleteJson($this->url($ws, "companies/{$company->id}"))->assertStatus(409);
        $this->assertDatabaseHas('companies', ['id' => $company->id]);
    }

    public function test_salesperson_and_other_workspace_cannot_delete(): void
    {
        [$ws, $owner] = $this->makeWorkspace('Alfa');
        [$other, $otherOwner] = $this->makeWorkspace('Beta');
        $company = $this->makeCompany($ws, ['name' => 'Alvo']);

        Sanctum::actingAs($this->makeMember($ws, 'salesperson'));
        $this->deleteJson($this->url($ws, "companies/{$company->id}"))->assertForbidden();

        Sanctum::actingAs($otherOwner);
        $this->deleteJson($this->url($other, "companies/{$company->id}"))->assertNotFound();
        $this->assertDatabaseHas('companies', ['id' => $company->id]);

        Sanctum::actingAs($this->makeMember($ws, 'sales_manager'));
        $this->deleteJson($this->url($ws, "companies/{$company->id}"))->assertNoContent();
    }
}
