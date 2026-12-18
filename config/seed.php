<?php
const PLATFORMS = [
    'physical' => ['Loja física','Supermercado','Shopping','Restaurante','Comércio local','Pessoa física','Negociação direta','Outros'],
    'digital' => ['Mercado Livre','Shopee','Amazon','OLX','Facebook Marketplace','Marketplace','Pessoa física','Negociação direta','Loja virtual','AliExpress','Shein','Steam','PlayStation Store','Xbox Store','Outros'],
];

function seed_global(): void {
    foreach (['physical' => 'Física', 'digital' => 'Digital', 'na' => 'Não se aplica'] as $c => $n)
        q('INSERT INTO financez.purchase_channels(code,name) VALUES (?,?) ON CONFLICT DO NOTHING', [$c, $n]);
    $methods = ['pix'=>'Pix','cash'=>'Dinheiro','debit'=>'Cartão de débito','credit'=>'Cartão de crédito','boleto'=>'Boleto','transfer'=>'Transferência bancária','auto_debit'=>'Débito automático','other'=>'Outros'];
    foreach ($methods as $c => $n) q('INSERT INTO financez.payment_methods(code,name) VALUES (?,?) ON CONFLICT DO NOTHING', [$c, $n]);
    if (!val('SELECT 1 FROM financez.purchase_platforms WHERE user_id IS NULL LIMIT 1'))
        foreach (PLATFORMS as $channel => $names)
            foreach ($names as $n) q('INSERT INTO financez.purchase_platforms(channel,name) VALUES (?,?)', [$channel, $n]);
}

/** Categorias, carteira e preferências iniciais de cada novo usuário. */
function seed_user(int $uid): void {
    $expense = [
        ['Lazer','#FF9800','party-popper','want','Cinema,Passeios,Eventos,Festas,Parques,Diversão'],
        ['Alimentação','#EF5350','utensils','need','Comida,Restaurante,Lanchonete,Delivery,Padaria,Mercado,Supermercado,Doces'],
        ['Roupas','#EC407A','shirt','want','Camisetas,Calças,Calçados,Acessórios,Vestuário'],
        ['Transporte','#29B6F6','car','need','Uber,99,Gasolina,Etanol,Diesel,Ônibus,Estacionamento,Pedágio,Manutenção de veículo'],
        ['Jogos e tecnologia','#8954D4','gamepad-2','want','Jogos,Steam,PlayStation,Xbox,Epic Games,Computador,Hardware,Eletrônicos,Assinaturas digitais'],
        ['Viagens','#26C6DA','plane','want','Passagens,Hospedagem,Alimentação,Transporte,Turismo'],
        ['Moradia','#8D6E63','house','need','Aluguel,Energia elétrica,Água,Internet,Gás,Condomínio,Manutenção'],
        ['Saúde','#66BB6A','heart-pulse','need','Farmácia,Consultas,Exames,Academia,Plano de saúde'],
        ['Educação','#5C6BC0','graduation-cap','need','Escola,Faculdade,Cursos,Livros,Material escolar'],
        ['Outras categorias','#78909C','ellipsis','want','Presentes,Doações,Dízimos e ofertas,Impostos,Tarifas bancárias,Dívidas,Parcelamentos,Serviços,Outros'],
    ];
    foreach ($expense as $i => [$name, $color, $icon, $bucket, $subs]) {
        $id = val('INSERT INTO financez.categories(user_id,kind,name,color,icon,bucket,sort) VALUES (?,?,?,?,?,?,?) RETURNING id',
            [$uid, 'expense', $name, $color, $icon, $bucket, $i]);
        foreach (explode(',', $subs) as $j => $s)
            q('INSERT INTO financez.subcategories(user_id,category_id,name,sort) VALUES (?,?,?,?)', [$uid, $id, $s, $j]);
    }
    $income = ['Salário'=>'briefcase','Estágio'=>'id-card','Bolsa'=>'graduation-cap','Mesada'=>'hand-coins','Comissão'=>'percent','Trabalho autônomo'=>'hammer','Freelance'=>'laptop','Venda de produtos'=>'store','Rendimentos'=>'trending-up','Reembolso'=>'rotate-ccw','Décimo terceiro'=>'calendar-check','Férias'=>'sun','Presentes'=>'gift','Outros'=>'ellipsis'];
    $i = 0;
    foreach ($income as $name => $icon)
        q('INSERT INTO financez.categories(user_id,kind,name,color,icon,sort) VALUES (?,?,?,?,?,?)', [$uid, 'income', $name, '#66BB6A', $icon, $i++]);
    q('INSERT INTO financez.accounts(user_id,name,type,bank,color,icon,initial_date) VALUES (?,?,?,?,?,?,?)',
        [$uid, 'Carteira', 'wallet', 'Outros', '#66BB6A', 'wallet', '2000-01-01']);
    q('INSERT INTO financez.user_settings(user_id) VALUES (?) ON CONFLICT DO NOTHING', [$uid]);
}
