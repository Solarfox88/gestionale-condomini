<?php
require_once __DIR__ . '/../config/config.php';

class Rate
{
    public static function all(array $filters = []): array
    {
        global $pdo;
        $sql = 'SELECT r.*, c.nome AS condominio_nome, e.nome AS esercizio_nome,
                ui.scala, ui.piano, ui.interno,
                COALESCE((SELECT SUM(pg.importo) FROM pagamenti pg WHERE pg.rata_id=r.id AND pg.deleted_at IS NULL),0) AS pagato,
                r.importo - COALESCE((SELECT SUM(pg.importo) FROM pagamenti pg WHERE pg.rata_id=r.id AND pg.deleted_at IS NULL),0) AS residuo
                FROM rate r
                JOIN condomini c ON c.id=r.condominio_id
                JOIN esercizi e ON e.id=r.esercizio_id
                JOIN unita_immobiliari ui ON ui.id=r.unita_id';
        $where = ['r.deleted_at IS NULL'];
        $tf = tenant_condomini_filter();
        if ($tf) { $where[] = '1=1' . $tf; }
        $params = [];
        if (!empty($filters['condominio_id'])) {
            $where[] = 'r.condominio_id=:cid';
            $params['cid'] = (int)$filters['condominio_id'];
        }
        if (!empty($filters['unita_id'])) {
            $where[] = 'r.unita_id=:uid';
            $params['uid'] = (int)$filters['unita_id'];
        }
        if (!empty($filters['stato'])) {
            $where[] = 'r.stato=:stato';
            $params['stato'] = $filters['stato'];
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY r.scadenza ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function create(array $data)
    {
        global $pdo;
        if ((float)($data['importo'] ?? 0) <= 0) return false;
        // La scadenza deve essere una data valida in formato Y-m-d.
        $scadenza = trim((string)($data['scadenza'] ?? ''));
        $dt = \DateTime::createFromFormat('Y-m-d', $scadenza);
        if (!$dt || $dt->format('Y-m-d') !== $scadenza) return false;
        // Esercizio e unita devono appartenere al condominio indicato.
        $condominioId = (int)($data['condominio_id'] ?? 0);
        $esercizioId = (int)($data['esercizio_id'] ?? 0);
        $unitaId = (int)($data['unita_id'] ?? 0);
        $chk = $pdo->prepare('SELECT COUNT(*) FROM esercizi WHERE id=:id AND condominio_id=:cid');
        $chk->execute(['id' => $esercizioId, 'cid' => $condominioId]);
        if ((int)$chk->fetchColumn() === 0) return false;
        $chk = $pdo->prepare('SELECT COUNT(*) FROM unita_immobiliari WHERE id=:id AND condominio_id=:cid AND deleted_at IS NULL');
        $chk->execute(['id' => $unitaId, 'cid' => $condominioId]);
        if ((int)$chk->fetchColumn() === 0) return false;
        $stmt = $pdo->prepare('INSERT INTO rate (esercizio_id,condominio_id,unita_id,descrizione,importo,scadenza,stato) VALUES (:esercizio_id,:condominio_id,:unita_id,:descrizione,:importo,:scadenza,:stato)');
        $ok = $stmt->execute([
            'esercizio_id' => $esercizioId,
            'condominio_id' => $condominioId,
            'unita_id' => $unitaId,
            'descrizione' => trim((string)($data['descrizione'] ?? '')),
            'importo' => (float)$data['importo'],
            'scadenza' => $scadenza,
            'stato' => $data['stato'] ?? 'da_pagare'
        ]);
        return $ok ? $pdo->lastInsertId() : false;
    }

    /**
     * Registra un pagamento sulla rata e, nella stessa transazione, il
     * movimento di entrata corrispondente in prima nota: senza il movimento
     * la quadratura dell'esercizio risulta sempre "non coerente".
     * La rata viene bloccata con SELECT ... FOR UPDATE e si rifiuta il
     * pagamento se la rata e' gia' pagata, se l'importo non e' positivo o se
     * supera il residuo (tolleranza 0.01 per gli arrotondamenti).
     */
    public static function registraPagamento(int $rataId, array $data): bool
    {
        global $pdo;
        $importo = (float)($data['importo'] ?? 0);
        if ($importo <= 0) return false;

        $pdo->beginTransaction();
        try {
            // Lock della rata per tutta la transazione.
            $lock = $pdo->prepare('SELECT stato, importo FROM rate WHERE id=:id AND deleted_at IS NULL FOR UPDATE');
            $lock->execute(['id' => $rataId]);
            $rata = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$rata || $rata['stato'] === 'pagata') {
                $pdo->rollBack();
                return false;
            }
            $stmtPagato = $pdo->prepare('SELECT COALESCE(SUM(importo),0) FROM pagamenti WHERE rata_id=:id AND deleted_at IS NULL');
            $stmtPagato->execute(['id' => $rataId]);
            $residuo = (float)$rata['importo'] - (float)$stmtPagato->fetchColumn();
            if ($importo - $residuo > 0.01) {
                $pdo->rollBack();
                return false;
            }

            $stmt = $pdo->prepare('INSERT INTO pagamenti (rata_id,persona_id,data_pagamento,importo,metodo,riferimento,note) VALUES (:rata_id,:persona_id,:data_pagamento,:importo,:metodo,:riferimento,:note)');
            $stmt->execute([
                'rata_id' => $rataId,
                'persona_id' => !empty($data['persona_id']) ? (int)$data['persona_id'] : null,
                'data_pagamento' => $data['data_pagamento'],
                'importo' => $importo,
                'metodo' => trim((string)($data['metodo'] ?? '')),
                'riferimento' => trim((string)($data['riferimento'] ?? '')),
                'note' => trim((string)($data['note'] ?? ''))
            ]);
            $pagamentoId = (int)$pdo->lastInsertId();

            // Dati completi della rata per il movimento di entrata.
            $full = $pdo->prepare('SELECT esercizio_id, condominio_id, unita_id, descrizione FROM rate WHERE id=:id');
            $full->execute(['id' => $rataId]);
            $rataFull = $full->fetch(PDO::FETCH_ASSOC);
            if ($rataFull) {
                // Categoria di entrata "sensata" (es. "Rate"/"Incassi"); se
                // assente il movimento resta senza categoria (colonna nullable).
                $cat = $pdo->query("SELECT id FROM categorie_spesa WHERE tipo_default IN ('entrata','entrambi') AND (nome LIKE '%rate%' OR nome LIKE '%incass%') ORDER BY id LIMIT 1");
                $categoriaId = $cat ? ($cat->fetchColumn() ?: null) : null;
                $rifMov = 'Pagamento #' . $pagamentoId;
                $rifUtente = trim((string)($data['riferimento'] ?? ''));
                if ($rifUtente !== '') $rifMov .= ' - ' . $rifUtente;
                $mov = $pdo->prepare('INSERT INTO movimenti (esercizio_id,condominio_id,unita_id,persona_id,categoria_id,tipo,descrizione,importo,data_movimento,metodo_pagamento,riferimento) VALUES (:esercizio_id,:condominio_id,:unita_id,:persona_id,:categoria_id,:tipo,:descrizione,:importo,:data_movimento,:metodo_pagamento,:riferimento)');
                $mov->execute([
                    'esercizio_id' => (int)$rataFull['esercizio_id'],
                    'condominio_id' => (int)$rataFull['condominio_id'],
                    'unita_id' => (int)$rataFull['unita_id'],
                    'persona_id' => !empty($data['persona_id']) ? (int)$data['persona_id'] : null,
                    'categoria_id' => $categoriaId,
                    'tipo' => 'entrata',
                    'descrizione' => 'Incasso rata: ' . $rataFull['descrizione'],
                    'importo' => $importo,
                    'data_movimento' => $data['data_pagamento'],
                    'metodo_pagamento' => trim((string)($data['metodo'] ?? '')),
                    'riferimento' => $rifMov,
                ]);
            }

            self::aggiornaStato($rataId);
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            return false;
        }
    }

    public static function aggiornaStato(int $rataId): void
    {
        global $pdo;
        $tot = self::totalePagato($rataId);
        $rata = self::find($rataId);
        if (!$rata) return;
        if ($tot >= (float)$rata['importo']) {
            $stato = 'pagata';
        } elseif ($tot > 0) {
            $stato = 'parziale';
        } elseif ($rata['scadenza'] < date('Y-m-d')) {
            // Coerente con aggiornaScadute(): scaduta solo se scadenza < oggi.
            $stato = 'scaduta';
        } else {
            $stato = 'da_pagare';
        }
        $upd = $pdo->prepare('UPDATE rate SET stato=:stato WHERE id=:id');
        $upd->execute(['stato' => $stato, 'id' => $rataId]);
    }

    /**
     * Persiste lo stato 'scaduta' solo sulle rate 'da_pagare' scadute.
     * Una rata 'parziale' scaduta resta 'parziale' (conserva l'informazione
     * del pagamento parziale) ed e' comunque conteggiata nella morosita'.
     */
    public static function aggiornaScadute(): void
    {
        global $pdo;
        $pdo->exec("UPDATE rate SET stato='scaduta' WHERE stato='da_pagare' AND scadenza < CURDATE() AND deleted_at IS NULL");
    }

    public static function find(int $id): ?array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT * FROM rate WHERE id=:id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function totalePagato(int $rataId): float
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT COALESCE(SUM(importo),0) FROM pagamenti WHERE rata_id=:id AND deleted_at IS NULL');
        $stmt->execute(['id' => $rataId]);
        return (float)$stmt->fetchColumn();
    }

    public static function pagamenti(int $rataId): array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT pg.*, p.nome AS persona_nome, p.cognome AS persona_cognome FROM pagamenti pg LEFT JOIN persone p ON p.id=pg.persona_id WHERE pg.rata_id=:id AND pg.deleted_at IS NULL ORDER BY pg.data_pagamento DESC');
        $stmt->execute(['id' => $rataId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function delete(int $id): bool
    {
        global $pdo;
        // Se la rata e' nata da un conguaglio, il conguaglio torna libero
        // (rata_id=NULL) e puo' essere rigenerato.
        $pdo->prepare('UPDATE conguagli SET rata_id=NULL WHERE rata_id=:id')->execute(['id' => $id]);
        $stmt = $pdo->prepare('UPDATE rate SET deleted_at=NOW() WHERE id=:id AND deleted_at IS NULL');
        return $stmt->execute(['id' => $id]);
    }

    public static function restore(int $id): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('UPDATE rate SET deleted_at=NULL WHERE id=:id');
        return $stmt->execute(['id' => $id]);
    }
}
