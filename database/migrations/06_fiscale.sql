-- Migrazione 06 — Modulo fiscale
-- Da applicare su DB esistente (MariaDB 10.11+). Idempotente.
--
-- 1) Soft-delete su ritenute e f24_versamenti (colonna deleted_at).
-- 2) Stato 'scaduta' su scadenze_fiscali viene persistito lazy a runtime
--    (UPDATE in ScadenzeFiscali::aggiornaScadute); qui allineiamo i dati storici.

SET FOREIGN_KEY_CHECKS = 0;

ALTER TABLE ritenute
    ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL DEFAULT NULL AFTER note;

ALTER TABLE f24_versamenti
    ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL DEFAULT NULL AFTER note;

ALTER TABLE fornitori_fiscale
    ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL DEFAULT NULL AFTER note;

-- Allineamento stato scadute fiscali gia' aperte e scadute
UPDATE scadenze_fiscali
    SET stato = 'scaduta', updated_at = NOW()
    WHERE stato = 'aperta' AND data_scadenza < CURDATE();

SET FOREIGN_KEY_CHECKS = 1;
