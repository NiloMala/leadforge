<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Membership;
use App\Models\User;
use App\Services\AuditLogger;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends ApiController
{
    public function login(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', strtolower($data['email']))->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => [trans('auth.failed')]]);
        }

        $audit->record('auth.login', null, [], $user->id);

        return response()->json([
            'token' => $user->createToken('api')->plainTextToken,
            'user' => self::presentUser($user),
            'workspaces' => self::workspacesFor($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(null, 204);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => self::presentUser($user),
            'workspaces' => self::workspacesFor($user),
        ]);
    }

    /** @return array<string,mixed> */
    public static function presentUser(User $user): array
    {
        return $user->only(['id', 'name', 'email']) + ['is_superadmin' => (bool) $user->is_superadmin];
    }

    /** @return list<array<string,mixed>> */
    public static function workspacesFor(User $user): array
    {
        return Membership::query()
            ->with(['workspace', 'role.permissions'])
            ->where('user_id', $user->id)
            ->get()
            ->filter(fn (Membership $m) => $m->workspace->status === 'active')
            ->map(fn (Membership $m) => [
                'slug' => $m->workspace->slug,
                'name' => $m->workspace->name,
                'is_demo' => $m->workspace->is_demo,
                'role' => $m->role->key,
                'permissions' => $m->role->permissions->pluck('key')->sort()->values()->all(),
            ])->values()->all();
    }
}
