<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\PartnerProduct;
use App\Models\ReferralCode;
use App\Models\ReferralConversion;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Programa de parceiros, lado do assinante: catalogo, link de indicacao e extrato de comissoes. */
class PartnerController extends ApiController
{
    public function products(): JsonResponse
    {
        $this->authorizeAbility(Permissions::PARTNERS_VIEW);
        $code = ReferralCode::forCurrentWorkspace()->code;

        $items = PartnerProduct::query()->where('active', true)->orderBy('name')->get()->map(fn (PartnerProduct $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'slug' => $p->slug,
            'tagline' => $p->tagline,
            'description' => $p->description,
            'segments' => $p->segments ?? [],
            'demo_url' => $p->demo_url,
            'video_url' => $p->video_url,
            'price_cents' => $p->price_cents,
            'commission_percent' => $p->commission_percent,
            'referral_url' => $p->referralUrl($code),
        ]);

        return response()->json(['referral_code' => $code, 'data' => $items]);
    }

    public function statement(Request $request): JsonResponse
    {
        $this->authorizeAbility(Permissions::PARTNERS_VIEW);
        $request->validate(['status' => ['nullable', 'in:'.implode(',', ReferralConversion::STATUSES)]]);

        $totals = ReferralConversion::query()
            ->selectRaw('status, count(*) as count, coalesce(sum(commission_cents),0) as commission_cents')
            ->groupBy('status')->get()->keyBy('status');

        $summary = [];
        foreach (ReferralConversion::STATUSES as $status) {
            $summary[$status] = [
                'count' => (int) ($totals[$status]->count ?? 0),
                'commission_cents' => (int) ($totals[$status]->commission_cents ?? 0),
            ];
        }

        $page = ReferralConversion::query()->with('product:id,name,slug')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('paid_on')->orderByDesc('id')
            ->paginate($this->perPage($request));

        return response()->json([
            'summary' => $summary,
            'to_receive_cents' => $summary['pending']['commission_cents'] + $summary['approved']['commission_cents'],
            'conversions' => $this->page($page)->response()->getData(true),
        ]);
    }
}
