<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q'        => ['nullable', 'string', 'max:100'],
            'status'   => ['nullable', 'in:active,inactive'],
            'page'     => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $page = User::query()->with('roles:id,name')
            ->when($data['q'] ?? null, function ($q, $term) {
                $like = '%' . addcslashes($term, '%_\\') . '%';
                $q->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('is_active', $s === 'active'))
            ->orderBy('first_name')->orderBy('last_name')
            ->paginate($data['per_page'] ?? 25);

        return response()->json([
            'data' => $page->getCollection()->map(fn (User $u) => $this->present($u))->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(['data' => $this->present(User::with('roles:id,name')->findOrFail($id))]);
    }

    private function present(User $u): array
    {
        return [
            'id'            => $u->id,
            'first_name'    => $u->first_name,
            'middle_name'   => $u->middle_name,
            'last_name'     => $u->last_name,
            'name'          => $u->name,
            'email'         => $u->email,
            'phone'         => $u->phone,
            'is_active'     => $u->is_active,
            'roles'         => $u->roles->pluck('name')->values(),
            'last_login_at' => $u->last_login_at?->toIso8601String(),
            'created_at'    => $u->created_at?->toIso8601String(),
        ];
    }
}
