<?php

namespace App\Http\Controllers\Api\V1;

use App\Jobs\RunSiteAuditJob;
use App\Models\Company;
use App\Models\OpportunityScore;
use App\Models\Recommendation;
use App\Models\SiteAudit;
use App\Services\AuditLogger;
use App\Services\CreditService;
use App\Services\IntelligenceService;
use App\Services\ProviderRegistry;
use App\Support\ApproachMessage;
use App\Support\Permissions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IntelligenceController extends ApiController
{
    public function storeAudit(Request $request, int $company, CreditService $credits, ProviderRegistry $providers, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::INTELLIGENCE_RUN);
        $model = Company::query()->findOrFail($company);

        $key = $this->idempotencyKey($request);
        if ($key && ($existing = SiteAudit::query()->where('idempotency_key', $key)->first())) {
            return response()->json($existing, 200);
        }

        $inProgress = SiteAudit::query()->where('company_id', $model->id)->whereIn('status', ['queued', 'running'])->first();
        if ($inProgress) {
            return response()->json([
                'message' => 'Ja existe um diagnostico em andamento para esta empresa.',
                'code' => 'audit_in_progress',
                'audit_id' => $inProgress->id,
            ], 409);
        }

        $cost = (int) config('leadforge.costs.audit_credits');
        try {
            $siteAudit = DB::transaction(function () use ($request, $model, $providers, $key, $cost, $credits) {
                $siteAudit = SiteAudit::create([
                    'company_id' => $model->id,
                    'requested_by' => $request->user()->id,
                    'provider' => $providers->diagnostic()->key(),
                    'status' => 'queued',
                    'idempotency_key' => $key,
                ]);
                $credits->reserve($cost, 'audit', $siteAudit->id);

                return $siteAudit;
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json(SiteAudit::query()->where('idempotency_key', $key)->firstOrFail(), 200);
        }

        $audit->record('audit.requested', $siteAudit, ['company_id' => $model->id, 'estimated_credits' => $cost]);
        RunSiteAuditJob::dispatch($this->workspaceId(), $siteAudit->id);

        return response()->json($siteAudit->fresh(), 202);
    }

    public function show(int $company): JsonResponse
    {
        $this->authorizeAbility(Permissions::COMPANIES_VIEW);

        return response()->json($this->payload(Company::query()->findOrFail($company)));
    }

    public function recalculate(int $company, IntelligenceService $intelligence, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::INTELLIGENCE_RUN);
        $model = Company::query()->findOrFail($company);

        $intelligence->refresh($model);
        $audit->record('intelligence.recalculated', $model);

        return response()->json($this->payload($model));
    }

    /** @return array<string,mixed> */
    private function payload(Company $company): array
    {
        $audit = SiteAudit::query()->where('company_id', $company->id)->latest('id')->first();
        $sender = \App\Models\Workspace::query()->find($this->workspaceId())?->name;
        $findings = $audit && $audit->status === 'succeeded' ? $audit->findings()->orderBy('id')->get() : [];

        return [
            'audit' => $audit,
            'findings' => $findings,
            'score' => OpportunityScore::query()->where('company_id', $company->id)->latest('id')->first(),
            'recommendations' => Recommendation::query()
                ->with('product:id,name,slug,kind,description,partner_product_id')->where('company_id', $company->id)->orderBy('id')->get()
                ->each(function (Recommendation $r) use ($company, $sender) {
                    if ($r->product === null) {
                        return;
                    }
                    $opening = ApproachMessage::opening($company, $r->product, $sender);
                    $r->setAttribute('approach', [
                        'opening' => $opening,
                        'whatsapp_url' => ApproachMessage::whatsappUrl($company->phone, $opening),
                        'instagram_dm_url' => ApproachMessage::instagramDmUrl($company->instagram),
                        'audio_script' => ApproachMessage::audioScript($company, $r->product, $sender),
                    ]);
                }),
        ];
    }
}
