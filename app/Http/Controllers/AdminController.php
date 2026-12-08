<?php

namespace App\Http\Controllers;

use App\Http\Resources\AdminUserResource;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function overview(): JsonResponse
    {
        return Response::success('Admin overview retrieved successfully.', [
            'users' => [
                'total' => User::query()->count(),
                'active' => User::query()->where('is_active', true)->count(),
                'suspended' => User::query()->where('is_active', false)->count(),
                'candidates' => User::query()->where('role', User::ROLE_CANDIDATE)->count(),
                'employers' => User::query()->where('role', User::ROLE_EMPLOYER)->count(),
                'administrators' => User::query()->where('role', User::ROLE_ADMIN)->count(),
            ],
        ]);
    }

    public function users(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['sometimes', 'string', 'max:255'],
            'role' => ['sometimes', 'string', Rule::in(User::ROLES)],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = User::query()
            ->select(['id', 'name', 'email', 'role', 'is_active', 'created_at'])
            ->when(
                $validated['search'] ?? null,
                fn($query, string $search) => $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%' . $search . '%')
                        ->orWhere('email', 'like', '%' . $search . '%');
                }),
            )
            ->when($validated['role'] ?? null, fn($query, string $role) => $query->where('role', $role))
            ->when(
                isset($validated['is_active']),
                fn($query) => $query->where('is_active', $validated['is_active']),
            )
            ->orderByDesc('created_at');

        $users = $query->paginate($validated['per_page'] ?? 20);

        return Response::success('Users retrieved successfully.', [
            'users' => AdminUserResource::collection($users->getCollection()),
            'pagination' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
            ],
        ]);
    }

    public function updateStatus(Request $request, int $userId): JsonResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $user = User::query()->findOrFail($userId);
        $isActive = (bool) $validated['is_active'];

        if (!$isActive && (string) $request->user()->getKey() === (string) $user->getKey()) {
            return Response::error('You cannot suspend your own administrator account.', 422);
        }

        DB::transaction(function () use ($user, $isActive): void {
            $user->update(['is_active' => $isActive]);

            if (!$isActive) {
                UserToken::query()->where('user_id', $user->getKey())->delete();
                $user->forceFill(['remembertoken' => null])->save();
            }
        });

        return Response::success('User status updated successfully.', [
            'user' => new AdminUserResource($user->fresh()),
        ]);
    }
}
