-- Migration 03: comunicazioni
-- 1) Colonna opzionale comunicazioni.assemblea_id per popolare le variabili
--    {data_prima}, {data_seconda}, {luogo}, {ordine_giorno}, {data_assemblea}
--    nelle comunicazioni di tipo convocazione/verbale.
-- 2) Estensione ENUM destinatari_tipo con 'morosi' per il sollecito massivo
--    (destinatari = sole persone con rate insolute nel condominio).

ALTER TABLE comunicazioni
    ADD COLUMN IF NOT EXISTS assemblea_id INT NULL AFTER template_id;

ALTER TABLE comunicazioni
    ADD CONSTRAINT IF NOT EXISTS fk_comunicazioni_assemblea
    FOREIGN KEY (assemblea_id) REFERENCES assemblee(id) ON DELETE SET NULL;

ALTER TABLE comunicazioni
    MODIFY destinatari_tipo ENUM('tutti','scala','unita','persona','morosi') NOT NULL DEFAULT 'tutti';
