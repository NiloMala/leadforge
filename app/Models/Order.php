<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends TenantModel
{
    public const STATUSES = ['awaiting_payment', 'onboarding', 'completed', 'canceled'];

    /** Checklist de onboarding (PRD secao 13). O item "pagamento" so fecha por confirmacao de pagamento. */
    public const CHECKLIST = [
        'contatos' => 'Confirmar contatos',
        'identidade_visual' => 'Receber identidade visual',
        'dominio' => 'Definir dominio',
        'conteudo' => 'Receber conteudo',
        'acessos' => 'Receber acessos autorizados',
        'pagamento' => 'Pagamento confirmado',
        'revisao' => 'Revisao com o cliente',
        'aceite_final' => 'Aceite final',
        'publicacao' => 'Publicacao',
        'treinamento' => 'Treinamento',
    ];

    protected function casts(): array
    {
        return [
            'checklist' => 'array',
            'paid_at' => 'datetime',
            'completed_at' => 'datetime',
            'canceled_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    /** @return list<array{key:string,label:string,done:bool,done_at:?string}> */
    public static function blankChecklist(): array
    {
        $items = [];
        foreach (self::CHECKLIST as $key => $label) {
            $items[] = ['key' => $key, 'label' => $label, 'done' => false, 'done_at' => null];
        }

        return $items;
    }
}
