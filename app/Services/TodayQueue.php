<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\OpportunityScore;
use App\Models\Showcase;
use App\Models\Task;
use App\Models\Workspace;
use App\Support\ApproachMessage;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Fila "Abordar hoje": leads quentes, follow-ups vencidos ou de hoje e os melhores leads ainda sem contato, cada um
 * com a mensagem pronta. Uma empresa aparece uma vez so, na secao mais urgente. Somente leitura.
 */
final class TodayQueue
{
    private const TIMEZONE = 'America/Sao_Paulo';

    /** Etapas em que alguem ja falou com o lead, mesmo sem ter marcado "contato feito". */
    private const CONTACTED_STAGES = ['contato_realizado', 'em_negociacao', 'proposta_enviada'];

    private const CANDIDATES = 150;

    public function __construct(private readonly QuickProposalService $quick, private readonly CurrentWorkspace $current)
    {
    }

    /** @return array<string,mixed> */
    public function build(int $goal): array
    {
        $dayStart = now(self::TIMEZONE)->startOfDay()->utc();
        $dayEnd = $dayStart->copy()->addDay();

        $hot = $this->tasks('hot', null);
        $hotIds = $hot->pluck('company_id')->all();

        // Quem ja recebeu mensagem hoje so volta amanha: com dois passos atrasados, evita mandar dois no mesmo dia.
        $handledToday = Task::query()->whereIn('kind', ['cadence', 'hot'])->whereBetween('completed_at', [$dayStart, $dayEnd])->pluck('company_id')->all();
        $followups = $this->tasks('cadence', $dayEnd)->reject(fn (Task $t) => in_array($t->company_id, [...$hotIds, ...$handledToday], true))->values();

        $contactedToday = Company::query()->whereBetween('contacted_at', [$dayStart, $dayEnd])->count();
        $new = $this->newLeads(max(0, $goal - $contactedToday));

        return [
            'hot' => $hot->map(fn (Task $t) => $this->taskItem($t, 'hot'))->values(),
            'followups' => $followups->map(fn (Task $t) => $this->taskItem($t, 'followup'))->values(),
            'new' => $new,
            'progress' => [
                'goal' => $goal,
                'contacted_today' => $contactedToday,
                // Tarefas encerradas porque o cliente respondeu nao contam como mensagem enviada.
                'messages_today' => Task::query()->whereIn('kind', ['cadence', 'hot'])->whereBetween('completed_at', [$dayStart, $dayEnd])
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('companies')->whereColumn('companies.id', 'tasks.company_id')->whereNotNull('companies.replied_at')->whereColumn('companies.replied_at', '<=', 'tasks.completed_at'))
                    ->distinct()->count('company_id'),
                'replied_today' => Company::query()->whereBetween('replied_at', [$dayStart, $dayEnd])->count(),
            ],
        ];
    }

    /** Uma tarefa por empresa (a mais antiga em aberto). @return \Illuminate\Support\Collection<int,Task> */
    private function tasks(string $kind, ?Carbon $before)
    {
        $reachable = Company::query()->select('id')->where('do_not_contact', false)->where('status', '!=', 'disqualified')->whereNull('replied_at');

        return Task::query()->where('kind', $kind)->whereNull('completed_at')
            ->whereIn('company_id', $reachable)
            ->when($before, fn ($q) => $q->where('due_at', '<', $before))
            ->orderBy('due_at')->orderBy('id')->limit(200)->get()
            ->unique('company_id')->values()
            ->each(fn (Task $t) => $t->setRelation('company', Company::query()->with('latestScore')->find($t->company_id)));
    }

    /** @return array<string,mixed> */
    private function taskItem(Task $task, string $type): array
    {
        $views = $type === 'hot' ? Showcase::query()->where('company_id', $task->company_id)->where('views_count', '>', 0)->latest('last_viewed_at')->first() : null;

        return $this->item($type, $task->company, (string) $task->message) + [
            'task_id' => $task->id,
            'step' => $task->cadence_step,
            'due_at' => $task->due_at?->toIso8601String(),
            'showcase' => $views ? [
                'views_count' => (int) $views->views_count,
                'total_seconds' => (int) $views->total_seconds,
                'video_seconds' => (int) $views->video_seconds,
                'last_viewed_at' => $views->last_viewed_at?->toIso8601String(),
            ] : null,
        ];
    }

    /** @return list<array<string,mixed>> */
    private function newLeads(int $limit): array
    {
        if ($limit === 0) {
            return [];
        }
        $sender = Workspace::query()->find($this->current->id())?->name;
        $latest = fn (string $column) => OpportunityScore::query()->select($column)->whereColumn('company_id', 'companies.id')->orderByDesc('id')->limit(1);
        $worked = Opportunity::query()->select('company_id')->whereNotNull('company_id')->where(fn (Builder $q) => $q
            ->where('status', '!=', 'open')
            ->orWhereHas('stage', fn ($s) => $s->whereIn('key', self::CONTACTED_STAGES)));

        $companies = Company::query()->with('latestScore')
            ->whereNull('contacted_at')->whereNull('replied_at')
            ->where('do_not_contact', false)->where('is_demo', false)->where('status', '!=', 'disqualified')
            ->whereNotIn('id', $worked)
            ->whereNotIn('id', Task::query()->select('company_id')->whereNotNull('company_id')->whereIn('kind', ['hot', 'cadence']))
            ->where(fn (Builder $q) => $q->whereRaw('length(phone) >= 10')->orWhere(fn (Builder $i) => $i->whereNotNull('instagram')->where('instagram', '!=', '')))
            // Alcancavel por mensagem primeiro (celular ou Instagram); depois score completo e maior nota.
            ->orderByRaw("case when (length(phone) = 11 and substr(phone, 3, 1) = '9') or (instagram is not null and instagram != '') then 0 else 1 end")
            ->orderBy($latest('incomplete'))->orderByDesc($latest('score'))->orderByDesc('id')
            ->limit(self::CANDIDATES)->get();

        $items = [];
        foreach ($companies as $company) {
            $product = $this->quick->topProduct($company);
            if ($product === null) {
                continue; // sem segmento/produto nao ha o que oferecer
            }
            $items[] = $this->item('new', $company, ApproachMessage::opening($company, $product, $sender)) + ['product' => $product->name];
            if (count($items) >= $limit) {
                break;
            }
        }

        return $items;
    }

    /** @return array<string,mixed> */
    private function item(string $type, Company $company, string $message): array
    {
        return [
            'type' => $type,
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'city' => $company->city,
                'segment' => $company->segment,
                'phone' => $company->phone,
                'score' => $company->latestScore?->score,
            ],
            'message' => $message,
            // Fixo quase nunca tem WhatsApp: nesse caso a tela oferece ligar.
            'whatsapp_url' => $company->whatsapp_likely ? ApproachMessage::whatsappUrl($company->phone, $message) : null,
            'instagram_dm_url' => ApproachMessage::instagramDmUrl($company->instagram),
        ];
    }
}
