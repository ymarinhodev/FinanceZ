CREATE SCHEMA IF NOT EXISTS financez;

CREATE TABLE IF NOT EXISTS financez.users (
  id BIGSERIAL PRIMARY KEY, name VARCHAR(100) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL, role VARCHAR(10) NOT NULL DEFAULT 'user' CHECK (role IN ('user','admin')),
  active BOOLEAN NOT NULL DEFAULT TRUE, token_version INT NOT NULL DEFAULT 1, created_at TIMESTAMPTZ NOT NULL DEFAULT now());

CREATE TABLE IF NOT EXISTS financez.user_settings (
  user_id BIGINT PRIMARY KEY REFERENCES financez.users(id) ON DELETE CASCADE,
  theme VARCHAR(5) NOT NULL DEFAULT 'dark' CHECK (theme IN ('dark','light')), hide_values BOOLEAN NOT NULL DEFAULT FALSE);

CREATE TABLE IF NOT EXISTS financez.system_state (key VARCHAR(40) PRIMARY KEY, value TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS financez.login_attempts (id BIGSERIAL PRIMARY KEY, key VARCHAR(80) NOT NULL, created_at TIMESTAMPTZ NOT NULL DEFAULT now());
CREATE INDEX IF NOT EXISTS login_attempts_key ON financez.login_attempts(key, created_at);

CREATE TABLE IF NOT EXISTS financez.accounts (
  id BIGSERIAL PRIMARY KEY, user_id BIGINT NOT NULL REFERENCES financez.users(id) ON DELETE CASCADE,
  name VARCHAR(80) NOT NULL, type VARCHAR(20) NOT NULL, bank VARCHAR(60) NOT NULL DEFAULT 'Outros',
  color CHAR(7) NOT NULL, icon VARCHAR(40) NOT NULL, initial_balance BIGINT NOT NULL DEFAULT 0,
  initial_date DATE NOT NULL, archived BOOLEAN NOT NULL DEFAULT FALSE, created_at TIMESTAMPTZ NOT NULL DEFAULT now());
CREATE INDEX IF NOT EXISTS accounts_user ON financez.accounts(user_id);

CREATE TABLE IF NOT EXISTS financez.categories (
  id BIGSERIAL PRIMARY KEY, user_id BIGINT NOT NULL REFERENCES financez.users(id) ON DELETE CASCADE,
  kind VARCHAR(7) NOT NULL CHECK (kind IN ('expense','income')), name VARCHAR(60) NOT NULL,
  color CHAR(7) NOT NULL, icon VARCHAR(40) NOT NULL, bucket VARCHAR(5) NOT NULL DEFAULT 'want' CHECK (bucket IN ('need','want')),
  sort INT NOT NULL DEFAULT 0, archived BOOLEAN NOT NULL DEFAULT FALSE);
CREATE INDEX IF NOT EXISTS categories_user ON financez.categories(user_id, kind, sort);

CREATE TABLE IF NOT EXISTS financez.subcategories (
  id BIGSERIAL PRIMARY KEY, user_id BIGINT NOT NULL REFERENCES financez.users(id) ON DELETE CASCADE,
  category_id BIGINT NOT NULL REFERENCES financez.categories(id) ON DELETE CASCADE,
  name VARCHAR(60) NOT NULL, sort INT NOT NULL DEFAULT 0, archived BOOLEAN NOT NULL DEFAULT FALSE);
CREATE INDEX IF NOT EXISTS subcategories_cat ON financez.subcategories(category_id);

CREATE TABLE IF NOT EXISTS financez.purchase_channels (code VARCHAR(10) PRIMARY KEY, name VARCHAR(30) NOT NULL);
CREATE TABLE IF NOT EXISTS financez.purchase_platforms (
  id BIGSERIAL PRIMARY KEY, user_id BIGINT REFERENCES financez.users(id) ON DELETE CASCADE,
  channel VARCHAR(10) NOT NULL REFERENCES financez.purchase_channels(code), name VARCHAR(60) NOT NULL);
CREATE TABLE IF NOT EXISTS financez.payment_methods (id SERIAL PRIMARY KEY, code VARCHAR(15) NOT NULL UNIQUE, name VARCHAR(40) NOT NULL);

CREATE TABLE IF NOT EXISTS financez.credit_cards (
  id BIGSERIAL PRIMARY KEY, user_id BIGINT NOT NULL REFERENCES financez.users(id) ON DELETE CASCADE,
  name VARCHAR(80) NOT NULL, brand VARCHAR(30) NOT NULL, bank VARCHAR(60) NOT NULL, color CHAR(7) NOT NULL,
  credit_limit BIGINT NOT NULL CHECK (credit_limit >= 0), closing_day INT NOT NULL CHECK (closing_day BETWEEN 1 AND 31),
  due_day INT NOT NULL CHECK (due_day BETWEEN 1 AND 31), archived BOOLEAN NOT NULL DEFAULT FALSE);
CREATE INDEX IF NOT EXISTS cards_user ON financez.credit_cards(user_id);

CREATE TABLE IF NOT EXISTS financez.credit_card_invoices (
  id BIGSERIAL PRIMARY KEY, user_id BIGINT NOT NULL REFERENCES financez.users(id) ON DELETE CASCADE,
  card_id BIGINT NOT NULL REFERENCES financez.credit_cards(id) ON DELETE CASCADE,
  month DATE NOT NULL, closing_date DATE NOT NULL, due_date DATE NOT NULL, UNIQUE (card_id, month));

CREATE TABLE IF NOT EXISTS financez.installments (
  id BIGSERIAL PRIMARY KEY, user_id BIGINT NOT NULL REFERENCES financez.users(id) ON DELETE CASCADE,
  card_id BIGINT NOT NULL REFERENCES financez.credit_cards(id) ON DELETE CASCADE,
  total BIGINT NOT NULL CHECK (total > 0), count INT NOT NULL CHECK (count BETWEEN 1 AND 48), purchase_date DATE NOT NULL);

CREATE TABLE IF NOT EXISTS financez.recurring_transactions (
  id BIGSERIAL PRIMARY KEY, user_id BIGINT NOT NULL REFERENCES financez.users(id) ON DELETE CASCADE,
  type VARCHAR(7) NOT NULL CHECK (type IN ('expense','income')), amount BIGINT NOT NULL CHECK (amount > 0),
  description VARCHAR(160) NOT NULL, frequency VARCHAR(12) NOT NULL, start_date DATE NOT NULL, end_date DATE,
  generated INT NOT NULL DEFAULT 0, next_date DATE NOT NULL, active BOOLEAN NOT NULL DEFAULT TRUE,
  account_id BIGINT REFERENCES financez.accounts(id), card_id BIGINT REFERENCES financez.credit_cards(id) ON DELETE CASCADE,
  category_id BIGINT REFERENCES financez.categories(id), subcategory_id BIGINT REFERENCES financez.subcategories(id) ON DELETE SET NULL,
  channel VARCHAR(10) NOT NULL DEFAULT 'na' REFERENCES financez.purchase_channels(code),
  platform_id BIGINT REFERENCES financez.purchase_platforms(id) ON DELETE SET NULL,
  payment_method_id INT REFERENCES financez.payment_methods(id));
CREATE INDEX IF NOT EXISTS recurring_user ON financez.recurring_transactions(user_id, active, next_date);

CREATE TABLE IF NOT EXISTS financez.transactions (
  id BIGSERIAL PRIMARY KEY, user_id BIGINT NOT NULL REFERENCES financez.users(id) ON DELETE CASCADE,
  type VARCHAR(16) NOT NULL CHECK (type IN ('expense','income','invoice_payment')),
  amount BIGINT NOT NULL CHECK (amount > 0), description VARCHAR(160) NOT NULL DEFAULT '', date DATE NOT NULL,
  status VARCHAR(7) NOT NULL DEFAULT 'paid' CHECK (status IN ('paid','pending')),
  account_id BIGINT REFERENCES financez.accounts(id),
  card_id BIGINT REFERENCES financez.credit_cards(id) ON DELETE CASCADE,
  invoice_id BIGINT REFERENCES financez.credit_card_invoices(id) ON DELETE CASCADE,
  installment_id BIGINT REFERENCES financez.installments(id) ON DELETE CASCADE, installment_no INT,
  category_id BIGINT REFERENCES financez.categories(id), subcategory_id BIGINT REFERENCES financez.subcategories(id) ON DELETE SET NULL,
  channel VARCHAR(10) NOT NULL DEFAULT 'na' REFERENCES financez.purchase_channels(code),
  platform_id BIGINT REFERENCES financez.purchase_platforms(id) ON DELETE SET NULL,
  payment_method_id INT REFERENCES financez.payment_methods(id),
  recurring_id BIGINT REFERENCES financez.recurring_transactions(id) ON DELETE SET NULL, occurrence_date DATE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(), UNIQUE (recurring_id, occurrence_date));
CREATE INDEX IF NOT EXISTS tx_user_date ON financez.transactions(user_id, date);
CREATE INDEX IF NOT EXISTS tx_invoice ON financez.transactions(invoice_id);
CREATE INDEX IF NOT EXISTS tx_account ON financez.transactions(account_id);

CREATE TABLE IF NOT EXISTS financez.transfers (
  id BIGSERIAL PRIMARY KEY, user_id BIGINT NOT NULL REFERENCES financez.users(id) ON DELETE CASCADE,
  from_account_id BIGINT NOT NULL REFERENCES financez.accounts(id), to_account_id BIGINT NOT NULL REFERENCES financez.accounts(id),
  amount BIGINT NOT NULL CHECK (amount > 0), date DATE NOT NULL, description VARCHAR(160) NOT NULL DEFAULT '',
  CHECK (from_account_id <> to_account_id));
CREATE INDEX IF NOT EXISTS transfers_user ON financez.transfers(user_id, date);

CREATE TABLE IF NOT EXISTS financez.budgets (
  id BIGSERIAL PRIMARY KEY, user_id BIGINT NOT NULL REFERENCES financez.users(id) ON DELETE CASCADE, month DATE NOT NULL,
  expected_income BIGINT NOT NULL DEFAULT 0, expense_limit BIGINT NOT NULL DEFAULT 0, savings BIGINT NOT NULL DEFAULT 0,
  reserve BIGINT NOT NULL DEFAULT 0, pct_needs INT NOT NULL DEFAULT 50, pct_wants INT NOT NULL DEFAULT 30,
  pct_savings INT NOT NULL DEFAULT 20, UNIQUE (user_id, month));
CREATE TABLE IF NOT EXISTS financez.budget_categories (
  id BIGSERIAL PRIMARY KEY, budget_id BIGINT NOT NULL REFERENCES financez.budgets(id) ON DELETE CASCADE,
  category_id BIGINT NOT NULL REFERENCES financez.categories(id) ON DELETE CASCADE,
  amount BIGINT NOT NULL CHECK (amount > 0), UNIQUE (budget_id, category_id));

CREATE TABLE IF NOT EXISTS financez.financial_goals (
  id BIGSERIAL PRIMARY KEY, user_id BIGINT NOT NULL REFERENCES financez.users(id) ON DELETE CASCADE,
  name VARCHAR(80) NOT NULL, target BIGINT NOT NULL CHECK (target > 0), deadline DATE, icon VARCHAR(40) NOT NULL, color CHAR(7) NOT NULL);
CREATE TABLE IF NOT EXISTS financez.goal_contributions (
  id BIGSERIAL PRIMARY KEY, user_id BIGINT NOT NULL REFERENCES financez.users(id) ON DELETE CASCADE,
  goal_id BIGINT NOT NULL REFERENCES financez.financial_goals(id) ON DELETE CASCADE,
  amount BIGINT NOT NULL CHECK (amount <> 0), date DATE NOT NULL);

CREATE TABLE IF NOT EXISTS financez.notifications (
  id BIGSERIAL PRIMARY KEY, user_id BIGINT NOT NULL REFERENCES financez.users(id) ON DELETE CASCADE,
  month DATE NOT NULL, key VARCHAR(60) NOT NULL, dismissed BOOLEAN NOT NULL DEFAULT FALSE, UNIQUE (user_id, month, key));
CREATE TABLE IF NOT EXISTS financez.audit_logs (
  id BIGSERIAL PRIMARY KEY, user_id BIGINT REFERENCES financez.users(id) ON DELETE SET NULL,
  action VARCHAR(60) NOT NULL, created_at TIMESTAMPTZ NOT NULL DEFAULT now());
CREATE TABLE IF NOT EXISTS financez.schema_migrations (version INT PRIMARY KEY, applied_at TIMESTAMPTZ NOT NULL DEFAULT now());
