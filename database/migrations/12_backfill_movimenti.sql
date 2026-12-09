-- Migrazione 12: backfill movimenti di entrata per pagamenti registrati
-- prima del fix registraPagamento (altrimenti la quadratura resta
-- "non coerente" sui pagamenti storici). Idempotente via NOT EXISTS.
SET NAMES utf8mb4;

INSERT INTO movimenti (esercizio_id, condominio_id, unita_id, persona_id, categoria_id, tipo, descrizione, importo, data_movimento, metodo_pagamento, riferimento)
SELECT r.esercizio_id,
       r.condominio_id,
       r.unita_id,
       pg.persona_id,
       (SELECT cs.id FROM categorie_spesa cs
         WHERE cs.tipo_default IN ('entrata','entrambi')
           AND (cs.nome LIKE '%rate%' OR cs.nome LIKE '%incass%')
         ORDER BY cs.id LIMIT 1),
       'entrata',
       CONCAT('Incasso rata: ', COALESCE(r.descrizione, '')),
       pg.importo,
       pg.data_pagamento,
       pg.metodo,
       CONCAT('Pagamento #', pg.id)
FROM pagamenti pg
JOIN rate r ON r.id = pg.rata_id
WHERE pg.deleted_at IS NULL
  AND NOT EXISTS (
    SELECT 1 FROM movimenti m
    WHERE m.riferimento = CONCAT('Pagamento #', pg.id)
  );
