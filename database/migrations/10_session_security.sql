-- Migrazione 10 — Sicurezza sessioni
-- Da applicare su DB esistente (MariaDB 10.11+ / MySQL 8+). Idempotente.
--
-- users.session_version: contatore incrementato a ogni evento che deve
-- invalidare le sessioni esistenti dell'utente (cambio/reset password,
-- cambio status/ruolo). app/Auth.php::is_logged_in() confronta la versione
-- memorizzata in sessione con quella a DB e forza il logout se diversa.
-- Il codice e' fail-safe: senza questa colonna il comportamento resta quello
-- precedente.

ALTER TABLE users ADD COLUMN IF NOT EXISTS session_version INT NOT NULL DEFAULT 0;
