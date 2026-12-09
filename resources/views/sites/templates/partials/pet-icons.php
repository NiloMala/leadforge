<?php
$petIcon = function (string $title, int $i): string {
    $t = \Illuminate\Support\Str::of($title)->lower()->ascii()->toString();
    $icons = [
        'drop' => '<path d="M12 3c3 4 6 7 6 11a6 6 0 0 1-12 0c0-4 3-7 6-11Z"/>',
        'bag' => '<path d="M5 8h14l-1 12H6L5 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
        'heart' => '<path d="M12 20s-7-4.5-7-10a4 4 0 0 1 7-2.5A4 4 0 0 1 19 10c0 5.5-7 10-7 10Z"/>',
        'truck' => '<path d="M3 7h11v9H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="18" r="1.6"/><circle cx="17" cy="18" r="1.6"/>',
        'paw' => '<path d="M8 9h.01M16 9h.01M5 12h.01M19 12h.01M12 13c-2 0-5 3-5 5s2 3 5 2c3 1 5 0 5-2s-3-5-5-5Z"/>',
    ];
    $key = match (true) {
        str_contains($t, 'banho') || str_contains($t, 'tosa') || str_contains($t, 'estetic') => 'drop',
        str_contains($t, 'produto') || str_contains($t, 'racao') || str_contains($t, 'loja') || str_contains($t, 'acessor') => 'bag',
        str_contains($t, 'consulta') || str_contains($t, 'veterin') || str_contains($t, 'vacina') || str_contains($t, 'clinic') => 'heart',
        str_contains($t, 'deliver') || str_contains($t, 'entrega') || str_contains($t, 'busca') || str_contains($t, 'taxi') => 'truck',
        default => ['paw', 'heart', 'drop', 'bag'][$i % 4],
    };
    return $icons[$key];
};
