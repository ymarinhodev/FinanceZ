<?php
function api_cards(?int $id, string $action, array $d, int $uid, string $method): array {
    if ($method === 'GET' && $id) {
        $card = own('credit_cards', $id, $uid);
        $items = rows("SELECT t.id,t.invoice_id,t.type,t.amount,t.description,t.date,t.installment_no,i.count AS installments, a.name AS account
            FROM financez.transactions t LEFT JOIN financez.installments i ON i.id=t.installment_id LEFT JOIN financez.accounts a ON a.id=t.account_id
            WHERE t.user_id=? AND t.invoice_id IN (SELECT id FROM financez.credit_card_invoices WHERE card_id=?) ORDER BY t.date,t.id", [$uid, (int)$card['id']]);
        $list = array_values(array_filter(invoices($uid, (int)$card['id']), fn($i) => $i['total'] > 0 || $i['paid'] > 0));
        return ['invoices' => $list, 'items' => $items];
    }
    if ($method === 'POST' && $action === 'pay') {
        return tx(function () use ($id, $d, $uid) {
            $card = own('credit_cards', $id, $uid);
            $inv = row('SELECT * FROM financez.credit_card_invoices WHERE id=? AND card_id=? AND user_id=? FOR UPDATE', [(int)($d['invoice_id'] ?? 0), (int)$card['id'], $uid]);
            if (!$inv) fail('Fatura não encontrada.', 404);
            $open = (int)val("SELECT COALESCE(SUM(CASE WHEN type='expense' THEN amount ELSE -amount END),0) FROM financez.transactions WHERE invoice_id=?", [(int)$inv['id']]);
            $amount = money($d, 'amount');
            if ($amount > $open) fail('O valor é maior que o saldo em aberto da fatura.');
            $account = own('accounts', $d['account_id'] ?? 0, $uid);
            insert_row('transactions', ['user_id' => $uid, 'type' => 'invoice_payment', 'amount' => $amount, 'date' => dt($d, 'date', date('Y-m-d')),
                'description' => 'Pagamento fatura ' . $card['name'], 'account_id' => (int)$account['id'], 'invoice_id' => (int)$inv['id']]);
            refresh_invoice((int)$inv['id']);
            return [];
        });
    }
    if ($method === 'DELETE' && $id) {
        own('credit_cards', $id, $uid);
        if (val('SELECT 1 FROM financez.installments WHERE card_id=? UNION ALL SELECT 1 FROM financez.transactions WHERE card_id=? LIMIT 1', [$id, $id]))
            fail('Este cartão tem lançamentos. Arquive em vez de excluir.');
        q('DELETE FROM financez.credit_cards WHERE id=? AND user_id=?', [$id, $uid]);
        return [];
    }
    $closing = (int)($d['closing_day'] ?? 0); $due = (int)($d['due_day'] ?? 0);
    if ($closing < 1 || $closing > 31 || $due < 1 || $due > 31) fail('Dias de fechamento e vencimento devem estar entre 1 e 31.');
    $data = ['name' => s($d, 'name', 80, true), 'brand' => s($d, 'brand', 30) ?: 'Outra', 'bank' => s($d, 'bank', 60) ?: 'Outros', 'color' => color($d),
        'credit_limit' => money($d, 'credit_limit', false), 'closing_day' => $closing, 'due_day' => $due, 'archived' => !empty($d['archived'])];
    // Faturas já criadas mantêm suas datas; a mudança vale para as novas.
    if ($method === 'PUT' && $id) { own('credit_cards', $id, $uid); update_row('credit_cards', $id, $uid, $data); return []; }
    if ($method === 'POST') return ['id' => insert_row('credit_cards', $data + ['user_id' => $uid])];
    fail('Método não permitido.', 405);
}
