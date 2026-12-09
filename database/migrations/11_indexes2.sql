-- Migrazione 11: indici aggiuntivi su colonne data/join usate da report e scadenziari
-- (stesso stile di 09_indexes.sql: ADD INDEX IF NOT EXISTS, idempotente)
SET NAMES utf8mb4;

ALTER TABLE pagamenti ADD INDEX IF NOT EXISTS idx_pagamenti_data_pagamento (data_pagamento);
ALTER TABLE audit_logs ADD INDEX IF NOT EXISTS idx_audit_logs_created_at (created_at);
ALTER TABLE audit_logs ADD INDEX IF NOT EXISTS idx_audit_logs_action (action);
ALTER TABLE assemblee ADD INDEX IF NOT EXISTS idx_assemblee_data_seconda (data_seconda_convocazione);
ALTER TABLE scadenze_fiscali ADD INDEX IF NOT EXISTS idx_scadenze_fiscali_data (data_scadenza);
ALTER TABLE email_log ADD INDEX IF NOT EXISTS idx_email_log_created_at (created_at);
ALTER TABLE ritenute ADD INDEX IF NOT EXISTS idx_ritenute_data_pag_fattura (data_pagamento_fattura);
ALTER TABLE ritenute ADD INDEX IF NOT EXISTS idx_ritenute_data_fattura (data_fattura);
ALTER TABLE comunicazioni_destinatari ADD INDEX IF NOT EXISTS idx_dest_persona (persona_id);
ALTER TABLE rate ADD INDEX IF NOT EXISTS idx_rate_riparto (riparto_id);
ALTER TABLE f24_ritenute ADD INDEX IF NOT EXISTS idx_f24rit_ritenuta (ritenuta_id);
