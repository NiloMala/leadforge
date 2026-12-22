<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Company;
use App\Models\Site;
use App\Models\SiteMessage;
use App\Services\AuditLogger;
use App\Sites\ContentBuilder;
use App\Sites\SiteCopyService;
use App\Sites\MessageComposer;
use App\Sites\SubdomainGenerator;
use App\Sites\TemplateRegistry;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SiteController extends ApiController
{
    private const BULK_LIMIT = 10;

    private const BULK_AI_LIMIT = 3;

    public function templates(): JsonResponse
    {
        $this->authorizeAbility(Permissions::SITES_VIEW);

        $data = [];
        foreach (TemplateRegistry::all() as $key => $template) {
            $data[] = ['key' => $key] + $template;
        }

        return response()->json(['data' => $data]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeAbility(Permissions::SITES_VIEW);

        $query = Site::query()->with('company:id,name,segment,city,phone')->latest('id')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s), fn ($q) => $q->where('status', '!=', 'removed'))
            ->when($request->query('company_id'), fn ($q, $id) => $q->where('company_id', (int) $id))
            ->when($request->query('q'), fn ($q, $t) => $q->where('subdomain', 'like', '%'.Str::slug((string) $t).'%'));

        return $this->page($query->paginate($this->perPage($request)));
    }

    public function show(int $site): JsonResponse
    {
        $this->authorizeAbility(Permissions::SITES_VIEW);
        $model = Site::query()->with(['company:id,name,segment,city,phone,do_not_contact', 'messages' => fn ($q) => $q->latest('id')->limit(20)])->findOrFail($site);

        return response()->json($model);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::SITES_MANAGE);
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'template_key' => ['nullable', Rule::in(TemplateRegistry::keys())],
            'subdomain' => ['nullable', 'string', 'max:40'],
            'sender_name' => ['nullable', 'string', 'max:120'],
            'sender_phone' => ['nullable', 'string', 'max:20'],
        ]);
        $company = Company::query()->findOrFail($data['company_id']);
        $this->guardCompany($company);
        if (! empty($data['subdomain'])) {
            $data['subdomain'] = Str::lower(trim($data['subdomain']));
            if (! SubdomainGenerator::isAvailable($data['subdomain'])) {
                throw ValidationException::withMessages(['subdomain' => 'Endereço indisponível ou inválido. Use 3 a 40 letras minúsculas, números e hífen.']);
            }
        }

        $site = $this->createFor($company, $data, $audit, true);

        return response()->json($site->load('company:id,name,segment,city,phone'), 201);
    }

    /** Gera ate 10 rascunhos de uma vez (um por empresa). */
    public function bulk(Request $request, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::SITES_MANAGE);
        $data = $request->validate([
            'company_ids' => ['required', 'array', 'min:1', 'max:'.self::BULK_LIMIT],
            'company_ids.*' => ['integer', 'distinct'],
            'template_key' => ['nullable', Rule::in(TemplateRegistry::keys())],
            'sender_name' => ['nullable', 'string', 'max:120'],
            'sender_phone' => ['nullable', 'string', 'max:20'],
        ]);

        $created = [];
        $skipped = [];
        foreach ($data['company_ids'] as $id) {
            $company = Company::query()->find($id);
            if ($company === null) {
                $skipped[] = ['company_id' => $id, 'reason' => 'not_found'];
            } elseif ($company->do_not_contact) {
                $skipped[] = ['company_id' => $id, 'reason' => 'do_not_contact'];
            } elseif (Site::query()->where('company_id', $id)->whereIn('status', ['draft', 'published'])->exists()) {
                $skipped[] = ['company_id' => $id, 'reason' => 'already_has_site'];
            } else {
                // IA so nos primeiros rascunhos do lote (cada texto leva alguns segundos); os demais usam o texto-base e podem ser regerados.
                $created[] = $this->createFor($company, $data, $audit, count($created) < self::BULK_AI_LIMIT);
            }
        }

        return response()->json(['created' => $created, 'skipped' => $skipped], $created ? 201 : 200);
    }

    public function update(Request $request, int $site, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::SITES_MANAGE);
        $model = Site::query()->findOrFail($site);
        abort_if($model->status === 'removed', 404);

        $data = $request->validate([
            'template_key' => ['sometimes', Rule::in(TemplateRegistry::keys())],
            'subdomain' => ['sometimes', 'string', 'max:40'],
            'sender_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'sender_phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'content' => ['sometimes', 'array'],
            'content.tagline' => ['sometimes', 'nullable', 'string', 'max:140'],
            'content.about' => ['sometimes', 'nullable', 'string', 'max:1200'],
            'content.cta_label' => ['sometimes', 'nullable', 'string', 'max:40'],
            'content.address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'content.services' => ['sometimes', 'array', 'max:8'],
            'content.services.*.title' => ['required_with:content.services', 'string', 'max:60'],
            'content.services.*.description' => ['nullable', 'string', 'max:240'],
            'content.hero_title' => ['sometimes', 'nullable', 'string', 'max:80'],
            'content.highlights' => ['sometimes', 'array', 'max:4'],
            'content.highlights.*.title' => ['required_with:content.highlights', 'string', 'max:60'],
            'content.highlights.*.text' => ['nullable', 'string', 'max:200'],
            'content.steps' => ['sometimes', 'array', 'max:4'],
            'content.steps.*.title' => ['required_with:content.steps', 'string', 'max:50'],
            'content.steps.*.text' => ['nullable', 'string', 'max:160'],
            'content.faq' => ['sometimes', 'array', 'max:6'],
            'content.faq.*.q' => ['required_with:content.faq', 'string', 'max:120'],
            'content.faq.*.a' => ['nullable', 'string', 'max:320'],
        ]);

        if (isset($data['subdomain'])) {
            $data['subdomain'] = Str::lower(trim($data['subdomain']));
            abort_if($model->status === 'published', 409, 'Despublique o site antes de trocar o endereço.');
            if ($data['subdomain'] !== $model->subdomain && ! SubdomainGenerator::isAvailable($data['subdomain'])) {
                throw ValidationException::withMessages(['subdomain' => 'Endereço indisponível ou inválido.']);
            }
        }

        DB::transaction(function () use ($model, $data, $audit) {
            $content = $model->content;
            foreach ($data['content'] ?? [] as $key => $value) {
                $fields = ['services' => ['title', 'description'], 'highlights' => ['title', 'text'], 'steps' => ['title', 'text'], 'faq' => ['q', 'a']][$key] ?? null;
                $content[$key] = is_array($value) && $fields !== null ? array_values(array_map(
                    fn ($item) => collect($fields)->mapWithKeys(fn ($f) => [$f => strip_tags((string) ($item[$f] ?? ''))])->all(),
                    $value
                )) : (is_string($value) ? strip_tags($value) : $value);
            }
            $model->fill(collect($data)->only(['template_key', 'subdomain', 'sender_name', 'sender_phone'])->all());
            $model->content = $content;
            $model->save();
            $audit->record('site.updated', $model, ['fields' => array_keys($data)]);
        });

        return response()->json($model->fresh());
    }

    public function regenerate(int $site, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::SITES_MANAGE);
        $model = Site::query()->with('company')->findOrFail($site);
        abort_if($model->status === 'removed', 404);

        $result = app(SiteCopyService::class)->enrich($model->company, ContentBuilder::build($model->company));
        $model->content = $result['content'];
        $model->save();
        $audit->record('site.regenerated', $model, ['source' => $result['source'], 'credits' => $result['credits']]);

        return response()->json($model->fresh()->toArray() + ['ai' => ['source' => $result['source'], 'credits' => $result['credits'], 'note' => $result['note']]]);
    }

    public function publish(int $site, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::SITES_MANAGE);
        $model = Site::query()->with('company')->findOrFail($site);
        abort_if($model->status === 'removed', 404);
        $this->guardCompany($model->company);

        $model->forceFill(['status' => 'published', 'published_at' => $model->published_at ?? now(), 'unpublished_at' => null])->save();
        $audit->record('site.published', $model, ['subdomain' => $model->subdomain]);

        return response()->json($model->fresh());
    }

    public function unpublish(int $site, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::SITES_MANAGE);
        $model = Site::query()->findOrFail($site);
        abort_if($model->status === 'removed', 404);

        $model->forceFill(['status' => 'unpublished', 'unpublished_at' => now()])->save();
        $audit->record('site.unpublished', $model, ['subdomain' => $model->subdomain]);

        return response()->json($model->fresh());
    }

    /** Remove o site do ar. O endereco continua reservado para nunca ser reaproveitado por terceiros. */
    public function destroy(int $site, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::SITES_MANAGE);
        $model = Site::query()->findOrFail($site);
        $model->forceFill(['status' => 'removed', 'unpublished_at' => now()])->save();
        $audit->record('site.removed', $model, ['subdomain' => $model->subdomain]);

        return response()->json(null, 204);
    }

    public function messages(int $site): JsonResponse
    {
        $this->authorizeAbility(Permissions::SITES_VIEW);
        $model = Site::query()->findOrFail($site);

        return response()->json(['data' => $model->messages()->latest('id')->limit(50)->get()]);
    }

    public function composeMessage(Request $request, int $site, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::SITES_MANAGE);
        $data = $request->validate(['variant' => ['required', Rule::in(MessageComposer::VARIANTS)]]);
        $model = Site::query()->with('company')->findOrFail($site);
        abort_if($model->status === 'removed', 404);

        $this->guardCompany($model->company);
        if ($model->status !== 'published') {
            throw ValidationException::withMessages(['site' => 'Publique o site antes de gerar a mensagem: o link precisa estar no ar.']);
        }
        $body = MessageComposer::body($model, $data['variant']);
        $waUrl = MessageComposer::waUrl($model->content['whatsapp'] ?? null, $body);
        if ($waUrl === null) {
            throw ValidationException::withMessages(['company' => 'A empresa não tem um celular com provável WhatsApp (telefone fixo ou ausente). Entre em contato por ligação ou e-mail.']);
        }

        $message = $model->messages()->create([
            'created_by' => $request->user()->id, 'channel' => 'whatsapp', 'variant' => $data['variant'],
            'body' => $body, 'wa_url' => $waUrl,
        ]);
        $audit->record('site.message_composed', $model, ['variant' => $data['variant']]);

        return response()->json($message->refresh(), 201);
    }

    public function markSent(int $site, int $message, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::SITES_MANAGE);
        $model = Site::query()->findOrFail($site);
        $msg = SiteMessage::query()->where('site_id', $model->id)->findOrFail($message);
        $msg->forceFill(['status' => 'sent', 'sent_at' => $msg->sent_at ?? now()])->save();
        $audit->record('site.message_sent', $model, ['message_id' => $msg->id]);

        return response()->json($msg);
    }

    /** Registra que a empresa pediu para nao ser contatada (ex.: respondeu SAIR). */
    public function optOut(int $company, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::COMPANIES_MANAGE);
        $model = Company::query()->findOrFail($company);

        DB::transaction(function () use ($model, $audit) {
            $model->forceFill(['do_not_contact' => true, 'do_not_contact_at' => $model->do_not_contact_at ?? now()])->save();
            Site::query()->where('company_id', $model->id)->whereIn('status', ['draft', 'published'])
                ->update(['status' => 'unpublished', 'unpublished_at' => now()]);
            $audit->record('company.opted_out', $model, ['via' => 'manual']);
        });

        return response()->json($model->fresh());
    }

    private function guardCompany(Company $company): void
    {
        if ($company->do_not_contact) {
            throw ValidationException::withMessages(['company_id' => 'Esta empresa pediu para não ser contatada.']);
        }
    }

    /** @param array<string,mixed> $data */
    private function createFor(Company $company, array $data, AuditLogger $audit, bool $ai = false): Site
    {
        $content = ContentBuilder::build($company);
        $copy = $ai ? app(SiteCopyService::class)->enrich($company, $content) : null;
        $content = $copy['content'] ?? $content;

        return DB::transaction(function () use ($company, $data, $audit, $content) {
            $site = Site::create([
                'company_id' => $company->id,
                'created_by' => request()->user()?->id,
                'template_key' => $data['template_key'] ?? TemplateRegistry::forSegment($company->segment),
                'subdomain' => $data['subdomain'] ?? SubdomainGenerator::generate($company->name, $company->city),
                'status' => 'draft',
                'content' => $content,
                'sender_name' => $data['sender_name'] ?? null,
                'sender_phone' => $data['sender_phone'] ?? null,
                'preview_token' => Str::random(32),
            ]);
            $audit->record('site.created', $site, ['company_id' => $company->id, 'subdomain' => $site->subdomain]);

            return $site;
        });
    }
}
