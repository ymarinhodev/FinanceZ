# FinanceZ

Controle financeiro pessoal (PHP 8.3 + PostgreSQL Neon + Vercel). Não precisa de terminal nem de SQL manual.

## Publicar
1. **Neon**: crie um projeto e copie a *connection string*.
2. **GitHub**: envie o **conteúdo** desta pasta para um repositório, mantendo as subpastas (`vercel.json` na raiz).
3. **Vercel**: *Add New → Project*, importe o repositório (Framework: *Other*) e cadastre as variáveis:

| Variável | Valor |
|---|---|
| `DATABASE_URL` | connection string da Neon (`...?sslmode=require`) |
| `JWT_SECRET` | texto aleatório com 32 caracteres ou mais |
| `INSTALL_TOKEN` | senha de instalação com 12 caracteres ou mais |
| `COOKIE_SECURE` | `true` |
| `APP_NAME` | `FinanceZ` |
| `APP_ENV` | `production` |
| `APP_TIMEZONE` | `America/Sao_Paulo` |

4. *Deploy*. Abra o site, informe o `INSTALL_TOKEN` e crie o administrador. Tabelas e categorias são criadas sozinhas.

Se mudar alguma variável, faça *Redeploy*.

## Instalar no celular
- Android (Chrome): menu → *Instalar app*.
- iPhone (Safari): Compartilhar → *Adicionar à Tela de Início*.

## Regras de cálculo
- Compra no dia do fechamento entra na fatura seguinte.
- Pagar a fatura reduz o saldo da conta, mas não conta como nova despesa.
- Cada parcela conta no mês correspondente.
- Metas são um controle à parte e não alteram saldos.
- Recorrências são geradas como pendentes quando o sistema é aberto.

## Revisão
- Atalhos de gastos e origem da compra visível no formulário.
- Saldo atual considera movimentos efetivados até hoje e a data inicial da conta. Para importar histórico anterior, ajuste a data inicial e o saldo de abertura.
- Sair encerra todas as sessões da conta.
- Runtime comunitário vercel-php@0.9.0, alinhado ao InvestigationZ. A compatibilidade efetiva depende do deploy e das extensões PDO PostgreSQL e mbstring.
- Validação de sintaxe PHP e JavaScript realizada localmente; integração Neon/Vercel e testes completos de navegador ainda não executados.
# FinanceZ
