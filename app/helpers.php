<?php
class ApiError extends RuntimeException {}
function fail(string $msg, int $code = 422): never { throw new ApiError($msg, $code); }

function s(array $d, string $k, int $max = 160, bool $required = false): string {
    $v = isset($d[$k]) && is_scalar($d[$k]) ? trim((string)$d[$k]) : '';
    if ($required && $v === '') fail("Preencha o campo obrigatório ($k).");
    return mb_substr($v, 0, $max);
}
function money(array $d, string $k, bool $positive = true, bool $allowNegative = false): int {
    $v = $d[$k] ?? 0;
    if (!is_int($v)) fail('Valor inválido.');
    if (abs($v) > 100000000000) fail('Valor muito alto.');
    if ($positive && $v <= 0) fail('Informe um valor maior que zero.');
    if (!$allowNegative && $v < 0) fail('O valor não pode ser negativo.');
    return $v;
}
function dt(array $d, string $k = 'date', ?string $default = null): ?string {
    $v = s($d, $k, 10);
    if ($v === '') return $default;
    $o = DateTime::createFromFormat('!Y-m-d', $v);
    if (!$o || $o->format('Y-m-d') !== $v || $v < '2000-01-01' || $v > '2100-12-31') fail('Data inválida.');
    return $v;
}
function color(array $d, string $default = '#8954D4'): string {
    $v = s($d, 'color', 7);
    return preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? $v : $default;
}
function icon(array $d, string $default): string {
    $v = s($d, 'icon', 40);
    return preg_match('/^[a-z0-9\-]+$/', $v) ? $v : $default;
}
function oneof(string $v, array $list, string $msg = 'Opção inválida.'): string {
    if (!in_array($v, $list, true)) fail($msg);
    return $v;
}
/** Garante que o registro pertence ao usuário da sessão. */
function own(string $table, $id, int $uid): array {
    $r = row("SELECT * FROM financez.$table WHERE id=? AND user_id=?", [(int)$id, $uid]);
    if (!$r) fail('Registro não encontrado.', 404);
    return $r;
}
/** Soma meses preservando o dia (31/01 + 1 = 28/02). */
function add_months(string $date, int $n): string {
    [$y, $m, $d] = array_map('intval', explode('-', $date));
    $first = (new DateTime())->setDate($y, $m + $n, 1);
    return $first->format('Y-m-') . str_pad((string)min($d, (int)$first->format('t')), 2, '0', STR_PAD_LEFT);
}
function month_param(?string $m): string {
    return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)$m) ? $m . '-01' : date('Y-m-01');
}
function month_end(string $first): string { return date('Y-m-t', strtotime($first)); }
