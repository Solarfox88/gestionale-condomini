-- Migration 03: comunicazioni
-- 1) Colonna opzionale comunicazioni.assemblea_id per popolare le variabili
--    {data_prima}, {data_seconda}, {luogo}, {ordine_giorno}, {data_assemblea}
--    nelle comunicazioni di tipo convocazione/verbale.
-- 2) Estensione ENUM destinatari_tipo con 'morosi' per il sollecito massivo
--    (destinatari = sole persone con rate insolute nel condominio).

ALTER TABLE comunicazioni
    ADD COLUMN IF NOT EXISTS assemblea_id INT NULL AFTER template_id;

-- MariaDB non supporta IF NOT EXISTS per ADD CONSTRAINT FOREIGN KEY:
-- il vincolo viene creato solo se assente (check su information_schema).
SET @fk_exists := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'comunicazioni'
      AND CONSTRAINT_NAME = 'fk_comunicazioni_assemblea');
SET @fk_stmt := IF(@fk_exists = 0,
    'ALTER TABLE comunicazioni ADD CONSTRAINT fk_comunicazioni_assemblea
     FOREIGN KEY (assemblea_id) REFERENCES assemblee(id) ON DELETE SET NULL',
    'DO 0');
PREPARE stmt FROM @fk_stmt;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

ALTER TABLE comunicazioni
    MODIFY destinatari_tipo ENUM('tutti','scala','unita','persona','morosi') NOT NULL DEFAULT 'tutti';
