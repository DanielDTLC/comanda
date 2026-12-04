<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderPricing;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    private const DETAIL = ['items', 'history', 'customer', 'driver', 'invoice'];

    public function __construct(private OrderService $orders) {}

    /** Pedidos visibles para el usuario según su rol y sucursal. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'active' => ['nullable', 'boolean'], // solo pedidos en curso
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        // Paginacion por cursor: la pagina 500 cuesta lo mismo que la primera.
        $page = Order::query()->visibleTo($request->user())->with(['items', 'customer', 'driver'])
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($request->boolean('active'), fn ($q) => $q->whereNotIn('status', [OrderStatus::Delivered, OrderStatus::Cancelled, OrderStatus::Rejected]))
            ->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate($data['per_page'] ?? 20);

        return OrderResource::collection($page);
    }

    public function show(Request $request, string $order): OrderResource
    {
        return new OrderResource($this->find($request, $order));
    }

    /** Calcula el total sin crear el pedido. */
    public function quote(OrderRequest $request, OrderPricing $pricing): JsonResponse
    {
        $quote = $pricing->calculate($request->user(), $request->validated());

        return response()->json(['data' => ['items' => $quote['items']] + $quote['totals']]);
    }

    /** Crea el pedido. Requiere la cabecera Idempotency-Key (un UUID por intento de compra). */
    public function store(OrderRequest $request): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');
        if (strlen($key) < 8 || strlen($key) > 100) {
            throw new BusinessException('IDEMPOTENCY_KEY_REQUIRED', 'Envía la cabecera Idempotency-Key (8 a 100 caracteres)', 400);
        }

        [$order, $created] = $this->orders->place($request->user(), $request->validated(), $key);

        return (new OrderResource($order->load(self::DETAIL)))->response()->setStatusCode($created ? 201 : 200);
    }

    /** Cambia el estado del pedido. El motivo es obligatorio para cancelar o rechazar. */
    public function transition(Request $request, string $order): OrderResource
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(OrderStatus::class)],
            'reason' => ['required_if:status,CANCELLED,REJECTED', 'nullable', 'string', 'max:255'],
        ]);

        $order = $this->orders->transition(
            $this->find($request, $order), OrderStatus::from($data['status']), $request->user(), $data['reason'] ?? null,
        );

        return new OrderResource($order->load(self::DETAIL));
    }

    /** El repartidor toma un pedido listo de su sucursal. */
    public function claim(Request $request, string $order): OrderResource
    {
        return new OrderResource($this->orders->assignDriver($this->find($request, $order), $request->user())->load(self::DETAIL));
    }

    /** Repartidores activos de la sucursal del pedido y cuántas entregas lleva cada uno. */
    public function drivers(Request $request, string $order): JsonResponse
    {
        $drivers = User::query()
            ->where(['role' => UserRole::Driver, 'is_active' => true, 'branch_id' => $this->find($request, $order)->branch_id])
            ->withCount(['deliveries as active_deliveries' => fn ($q) => $q->whereIn('status', [OrderStatus::Ready, OrderStatus::OnTheWay])])
            ->orderBy('active_deliveries')->orderBy('name')->get();

        return response()->json(['data' => $drivers->map->only(['id', 'name', 'active_deliveries'])]);
    }

    /** Caja o administración asigna un repartidor. */
    public function assign(Request $request, string $order): OrderResource
    {
        $data = $request->validate(['driver_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', UserRole::Driver->value)]]);
        $order = $this->orders->assignDriver($this->find($request, $order), User::findOrFail($data['driver_id']));

        return new OrderResource($order->load(self::DETAIL));
    }

    /** Caja confirma una transferencia con su número de comprobante. */
    public function confirmTransfer(Request $request, string $order, PaymentService $payments): OrderResource
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:100']]);
        $order = $payments->confirmTransfer($this->find($request, $order), $request->user(), $data['reference']);

        return new OrderResource($order->load(self::DETAIL));
    }

    /** Solo entorno local: aprueba el pago con tarjeta como lo haría la pasarela. La ruta no existe en producción. */
    public function simulatePayment(Request $request, string $order, PaymentService $payments): OrderResource
    {
        $order = $this->find($request, $order);

        return new OrderResource($payments->confirmCard($order->public_id, 'DEMO-'.Str::ulid(), $order->total_cents)->load(self::DETAIL));
    }

    /** Administración marca como hecho un reembolso pendiente. */
    public function refund(Request $request, string $order, PaymentService $payments): OrderResource
    {
        return new OrderResource($payments->markRefunded($this->find($request, $order))->load(self::DETAIL));
    }

    /** Un pedido ajeno responde 404, igual que uno inexistente. */
    private function find(Request $request, string $publicId): Order
    {
        return Order::query()->visibleTo($request->user())->with(self::DETAIL)->where('public_id', $publicId)->firstOrFail();
    }
}
