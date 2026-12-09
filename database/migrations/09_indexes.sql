-- Migrazione 09: indici compositi + allineamento scala_filtro
SET NAMES utf8mb4;

ALTER TABLE riparti MODIFY COLUMN scala_filtro VARCHAR(50) NULL;

ALTER TABLE rate ADD INDEX IF NOT EXISTS idx_rate_cond_stato (condominio_id, stato);
ALTER TABLE rate ADD INDEX IF NOT EXISTS idx_rate_unita_stato (unita_id, stato);
ALTER TABLE rate ADD INDEX IF NOT EXISTS idx_rate_scadenza (scadenza);
ALTER TABLE pagamenti ADD INDEX IF NOT EXISTS idx_pagamenti_rata (rata_id);
ALTER TABLE movimenti ADD INDEX IF NOT EXISTS idx_movimenti_es_data (esercizio_id, data_movimento);
ALTER TABLE comunicazioni_destinatari ADD INDEX IF NOT EXISTS idx_dest_com_letto (comunicazione_id, letto_at);
ALTER TABLE comunicazioni_destinatari ADD INDEX IF NOT EXISTS idx_dest_email (email);
ALTER TABLE unita_persone ADD INDEX IF NOT EXISTS idx_up_persona (persona_id);
ALTER TABLE documenti ADD INDEX IF NOT EXISTS idx_doc_cond_vis (condominio_id, visibility);
ALTER TABLE ticket ADD INDEX IF NOT EXISTS idx_tickets_cond_stato (condominio_id, stato);
