<?php
/** Migrations idempotentes, protegidas por advisory lock. Nunca apagam tabelas. */
function migrations_list(): array {
    return [
        1 => function () {
            db()->exec(file_get_contents(__DIR__ . '/../sql/schema.sql'));
            seed_global();
        },
        // Próximas versões: 2 => function () { db()->exec('ALTER TABLE ... ADD COLUMN IF NOT EXISTS ...'); },
    ];
}
function migrate(): void {
    $latest = max(array_keys(migrations_list()));
    if (val("SELECT to_regclass('financez.schema_migrations')") !== null
        && (int)val('SELECT COALESCE(MAX(version),0) FROM financez.schema_migrations') >= $latest) return;
    tx(function () {
        q('SELECT pg_advisory_xact_lock(726354819)');
        $done = val("SELECT to_regclass('financez.schema_migrations')") !== null
            ? (int)val('SELECT COALESCE(MAX(version),0) FROM financez.schema_migrations') : 0;
        foreach (migrations_list() as $v => $run) {
            if ($v <= $done) continue;
            $run();
            q('INSERT INTO financez.schema_migrations(version) VALUES (?) ON CONFLICT DO NOTHING', [$v]);
        }
    });
}
