<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ApiIntegration;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/** Tokens de API para agentes externos (ex.: Muse). O token so aparece na criacao e vale so para prospeccao. */
class IntegrationController extends ApiController
{
    public function index(): JsonResponse
    {
        $this->authorizeAbility(Permissions::INTEGRATIONS_MANAGE);
        $tokens = PersonalAccessToken::query()->whereIn('id', ApiIntegration::query()->whereNotNull('token_id')->pluck('token_id'))->get()->keyBy('id');

        return response()->json(['data' => ApiIntegration::query()->latest('id')->get()->map(fn (ApiIntegration $i) => [
            'id' => $i->id,
            'name' => $i->name,
            'status' => $i->revoked_at ? 'revoked' : 'active',
            'created_at' => $i->created_at?->toIso8601String(),
            'last_used_at' => $tokens[$i->token_id]->last_used_at ?? null,
            'revoked_at' => $i->revoked_at?->toIso8601String(),
        ])]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::INTEGRATIONS_MANAGE);
        $data = $request->validate(['name' => ['nullable', 'string', 'max:80']]);
        $name = trim((string) ($data['name'] ?? '')) ?: 'Muse';
        $workspaceId = $this->workspaceId();

        [$integration, $plain] = DB::transaction(function () use ($name, $workspaceId, $request) {
            // Usuario tecnico sem senha utilizavel: nao consegue entrar pela tela de login.
            $user = new User(['name' => "Integracao {$name}", 'email' => 'integracao-'.Str::lower(Str::random(16)).'@integracoes.leadforge.invalid', 'password' => Hash::make(Str::random(64))]);
            $user->save();
            Membership::query()->create(['workspace_id' => $workspaceId, 'user_id' => $user->id, 'role_id' => Role::query()->where('key', 'prospector')->firstOrFail()->id]);

            $token = $user->createToken($name, ['prospecting']);
            $integration = ApiIntegration::create(['name' => $name, 'user_id' => $user->id, 'token_id' => $token->accessToken->id, 'created_by' => $request->user()->id]);

            return [$integration, $token->plainTextToken];
        });
        $audit->record('integration.created', $integration, ['name' => $name]);

        return response()->json([
            'id' => $integration->id,
            'name' => $integration->name,
            'token' => $plain,
            'warning' => 'Guarde este token agora: ele nao sera exibido novamente.',
        ], 201);
    }

    public function destroy(int $integration, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::INTEGRATIONS_MANAGE);
        $model = ApiIntegration::query()->findOrFail($integration);

        DB::transaction(function () use ($model) {
            if ($model->token_id) {
                PersonalAccessToken::query()->whereKey($model->token_id)->delete();
            }
            Membership::query()->where('workspace_id', $this->workspaceId())->where('user_id', $model->user_id)->delete();
            $model->forceFill(['revoked_at' => now()])->save();
        });
        $audit->record('integration.revoked', $model, ['name' => $model->name]);

        return response()->json(['id' => $model->id, 'status' => 'revoked']);
    }
}
