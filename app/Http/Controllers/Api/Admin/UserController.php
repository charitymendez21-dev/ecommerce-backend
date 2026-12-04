<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminUserRequest;
use App\Http\Resources\Admin\AdminOrderResource;
use App\Http\Resources\Admin\AdminUserResource;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'role' => ['sometimes', 'nullable', 'in:customer,admin'],
            'status' => ['sometimes', 'nullable', 'in:active,inactive'],
            'trashed' => ['sometimes', 'nullable', 'in:only,with'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $statuses = config('shop.reports.revenue_statuses', []);
        $query = User::query()
            ->withCount(['orders as orders_count' => fn ($orders) => $orders->whereIn('status', $statuses)])
            ->withSum(['orders as total_spent' => fn ($orders) => $orders->whereIn('status', $statuses)], 'grand_total')
            ->when(($filters['trashed'] ?? null) === 'only', fn ($builder) => $builder->onlyTrashed())
            ->when(($filters['trashed'] ?? null) === 'with', fn ($builder) => $builder->withTrashed())
            ->when($filters['role'] ?? null, fn ($builder, $role) => $builder->where('role', $role))
            ->when($filters['status'] ?? null, fn ($builder, $status) => $builder->where('is_active', $status === 'active'))
            ->when($filters['search'] ?? null, fn ($builder, $search) => $builder->where(function ($subquery) use ($search): void {
                $subquery->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%");
            }))
            ->orderByDesc('created_at');

        return AdminUserResource::collection(
            $query->paginate($filters['per_page'] ?? 15)->withQueryString(),
        );
    }

    public function store(AdminUserRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = new User();
        $user->fill($data);
        $user->forceFill([
            'role' => $data['role'] ?? 'customer',
            'is_active' => $data['is_active'] ?? true,
        ]);
        $user->save();

        return (new AdminUserResource($this->withTotals($user)))
            ->response()->setStatusCode(201);
    }

    public function show(User $user): AdminUserResource
    {
        $user = $this->withTotals($user);
        $user->setAttribute('recent_orders', AdminOrderResource::collection(
            Order::query()->where('user_id', $user->id)
                ->with(['user:id,name,email', 'items.product.images', 'statusHistories.changedBy:id,name'])
                ->latest()->limit(5)->get(),
        ));

        return new AdminUserResource($user);
    }

    public function update(AdminUserRequest $request, User $user): AdminUserResource
    {
        $data = $request->validated();
        DB::transaction(function () use ($user, $data): void {
            $this->guardAdminSafety($user, $data);
            $updates = $data;
            if (empty($updates['password'])) {
                unset($updates['password']);
            }
            $user->fill($updates)->save();
            $user->forceFill([
                'role' => $updates['role'] ?? $user->role,
                'is_active' => $updates['is_active'] ?? $user->is_active,
            ]);
            $user->save();
        });

        return new AdminUserResource($this->withTotals($user->fresh()));
    }

    public function toggleActive(Request $request, User $user): AdminUserResource
    {
        if ($user->role !== 'customer') {
            throw ValidationException::withMessages(['user' => ['Only customer accounts can be blocked or unblocked here.']]);
        }

        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        DB::transaction(function () use ($user, $data): void {
            $this->guardAdminSafety($user, ['is_active' => $data['is_active']]);
            $user->forceFill(['is_active' => $data['is_active']])->save();
        });

        return new AdminUserResource($this->withTotals($user->fresh()));
    }

    public function destroy(User $user): JsonResponse
    {
        DB::transaction(function () use ($user): void {
            $this->guardAdminSafety($user, ['deleted' => true]);
            $user->delete();
        });

        return response()->json(['message' => 'User deleted.']);
    }

    public function restore(int $id): AdminUserResource
    {
        $user = User::onlyTrashed()->findOrFail($id);
        $user->restore();

        return new AdminUserResource($this->withTotals($user->fresh()));
    }

    private function withTotals(User $user): User
    {
        $statuses = config('shop.reports.revenue_statuses', []);

        return $user->loadCount(['orders as orders_count' => fn ($orders) => $orders->whereIn('status', $statuses)])
            ->loadSum(['orders as total_spent' => fn ($orders) => $orders->whereIn('status', $statuses)], 'grand_total');
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function guardAdminSafety(User $target, array $changes): void
    {
        $actor = request()->user();
        $demoting = array_key_exists('role', $changes) && $changes['role'] !== 'admin';
        $deactivating = array_key_exists('is_active', $changes) && ! (bool) $changes['is_active'];
        $deleting = ($changes['deleted'] ?? false) === true;

        if ($actor?->id === $target->id && ($deactivating || $deleting || $demoting)) {
            throw ValidationException::withMessages([
                'user' => ['You cannot deactivate, delete, or demote your own account.'],
            ]);
        }

        if ($target->role === 'admin' && ($deactivating || $deleting || $demoting)) {
            $activeAdmins = User::query()->where('role', 'admin')->where('is_active', true)
                ->lockForUpdate()->get(['id']);
            if ($activeAdmins->contains('id', $target->id) && $activeAdmins->count() <= 1) {
                throw ValidationException::withMessages([
                    'user' => ['The last active administrator cannot be deactivated, deleted, or demoted.'],
                ]);
            }
        }
    }
}
