<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Order;
use App\Services\OrderService;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Pedidos de servico e onboarding (PRD secoes 12-13). */
class OrderController extends ApiController
{
    public function __construct(private readonly OrderService $service)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeAbility(Permissions::ORDERS_VIEW);
        $request->validate(['status' => ['nullable', 'in:'.implode(',', Order::STATUSES)]]);

        $query = Order::query()
            ->with(['company:id,name,city,state,is_demo', 'proposal:id,number,title'])
            ->latest('id')
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('payment_status'), fn ($q, $v) => $q->where('payment_status', $v))
            ->when($request->query('company_id'), fn ($q, $v) => $q->where('company_id', $v));

        return $this->page($query->paginate($this->perPage($request)));
    }

    public function show(int $order): JsonResponse
    {
        $this->authorizeAbility(Permissions::ORDERS_VIEW);

        return response()->json($this->detail(Order::query()->findOrFail($order)));
    }

    public function confirmPayment(Request $request, int $order): JsonResponse
    {
        $this->authorizeAbility(Permissions::ORDERS_MANAGE);
        $data = $request->validate(['reference' => ['nullable', 'string', 'max:120']]);

        return response()->json($this->detail($this->service->confirmPayment(Order::query()->findOrFail($order), $data['reference'] ?? null)));
    }

    public function checklist(Request $request, int $order, string $key): JsonResponse
    {
        $this->authorizeAbility(Permissions::ORDERS_MANAGE);
        $data = $request->validate(['done' => ['required', 'boolean']]);

        return response()->json($this->detail($this->service->setChecklistItem(Order::query()->findOrFail($order), $key, (bool) $data['done'])));
    }

    public function cancel(Request $request, int $order): JsonResponse
    {
        $this->authorizeAbility(Permissions::ORDERS_MANAGE);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']]);

        return response()->json($this->detail($this->service->cancel(Order::query()->findOrFail($order), $data['reason'])));
    }

    public function refund(int $order): JsonResponse
    {
        $this->authorizeAbility(Permissions::ORDERS_MANAGE);

        return response()->json($this->detail($this->service->registerRefund(Order::query()->findOrFail($order))));
    }

    /** @return array<string,mixed> */
    private function detail(Order $order): array
    {
        return $order->load(['company:id,name,city,state,is_demo', 'proposal:id,number,title'])->toArray();
    }
}
