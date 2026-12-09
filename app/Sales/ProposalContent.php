<?php

namespace App\Sales;

use Illuminate\Validation\ValidationException;

/**
 * Conteudo de uma versao de proposta: normalizacao e totais. Os valores sao SEMPRE recalculados no
 * servidor; o navegador nunca decide o total (PRD secoes 12 e 15).
 */
final class ProposalContent
{
    public const MAX_ITEMS = 40;

    /** @return array<string,mixed> regras de validacao (prefixadas por quem chama) */
    public static function rules(string $prefix = ''): array
    {
        $p = $prefix === '' ? '' : $prefix.'.';

        return [
            $p.'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            $p.'items.*.name' => ['required', 'string', 'max:160'],
            $p.'items.*.description' => ['nullable', 'string', 'max:1000'],
            $p.'items.*.kind' => ['required', 'in:one_time,recurring'],
            $p.'items.*.quantity' => ['nullable', 'integer', 'between:1,999'],
            $p.'items.*.unit_price_cents' => ['required', 'integer', 'between:0,100000000'],
            $p.'items.*.product_id' => ['nullable', 'integer'],
            $p.'discount_cents' => ['nullable', 'integer', 'min:0'],
            $p.'scope' => ['nullable', 'string', 'max:5000'],
            $p.'exclusions' => ['nullable', 'string', 'max:3000'],
            $p.'delivery_days' => ['nullable', 'integer', 'between:1,365'],
            $p.'revisions' => ['nullable', 'integer', 'between:0,50'],
            $p.'support' => ['nullable', 'string', 'max:1000'],
            $p.'payment_terms' => ['nullable', 'string', 'max:1000'],
            $p.'terms' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array{content:array<string,mixed>,one_time_cents:int,recurring_cents:int,discount_cents:int}
     */
    public static function build(array $input): array
    {
        $items = [];
        $oneTime = 0;
        $recurring = 0;
        foreach (array_values($input['items'] ?? []) as $item) {
            $qty = max(1, (int) ($item['quantity'] ?? 1));
            $unit = (int) $item['unit_price_cents'];
            $line = $qty * $unit;
            $items[] = [
                'name' => trim((string) $item['name']),
                'description' => self::text($item['description'] ?? null),
                'kind' => $item['kind'],
                'quantity' => $qty,
                'unit_price_cents' => $unit,
                'line_total_cents' => $line,
                'product_id' => isset($item['product_id']) ? (int) $item['product_id'] : null,
            ];
            $item['kind'] === 'recurring' ? $recurring += $line : $oneTime += $line;
        }

        $discount = (int) ($input['discount_cents'] ?? 0);
        if ($discount > $oneTime) {
            throw ValidationException::withMessages([
                'content.discount_cents' => 'O desconto nao pode ser maior que o total de itens unicos (implantacao).',
            ]);
        }

        $content = [
            'items' => $items,
            'discount_cents' => $discount,
            'scope' => self::text($input['scope'] ?? null),
            'exclusions' => self::text($input['exclusions'] ?? null),
            'delivery_days' => isset($input['delivery_days']) ? (int) $input['delivery_days'] : null,
            'revisions' => isset($input['revisions']) ? (int) $input['revisions'] : null,
            'support' => self::text($input['support'] ?? null),
            'payment_terms' => self::text($input['payment_terms'] ?? null),
            'terms' => self::text($input['terms'] ?? null),
        ];

        return [
            'content' => $content,
            'one_time_cents' => $oneTime - $discount,
            'recurring_cents' => $recurring,
            'discount_cents' => $discount,
        ];
    }

    private static function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
