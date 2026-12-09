<?php
require_once __DIR__ . '/../config/config.php';

class Preventivi
{
    public static function all(array $filters = []): array
    {
        global $pdo;
        $sql = 'SELECT p.*, c.nome AS condominio_nome, e.nome AS esercizio_nome
                FROM preventivi p
                JOIN condomini c ON c.id=p.condominio_id
                JOIN esercizi e ON e.id=p.esercizio_id';
        $where = [];
        $tf = tenant_condomini_filter();
        if ($tf) { $where[] = '1=1' . $tf; }
        $params = [];
        if (!empty($filters['condominio_id'])) {
            $where[] = 'p.condominio_id=:cid';
            $params['cid'] = (int)$filters['condominio_id'];
        }
        if (!empty($filters['esercizio_id'])) {
            $where[] = 'p.esercizio_id=:eid';
            $params['eid'] = (int)$filters['esercizio_id'];
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY p.created_at DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function find(int $id): ?array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT p.*, c.nome AS condominio_nome, e.nome AS esercizio_nome
                               FROM preventivi p
                               JOIN condomini c ON c.id=p.condominio_id
                               JOIN esercizi e ON e.id=p.esercizio_id
                               WHERE p.id=:id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function create(array $data)
    {
        global $pdo;
        $stmt = $pdo->prepare('INSERT INTO preventivi (esercizio_id,condominio_id,titolo,stato,note)
                               VALUES (:esercizio_id,:condominio_id,:titolo,:stato,:note)');
        $ok = $stmt->execute([
            'esercizio_id' => (int)($data['esercizio_id'] ?? 0),
            'condominio_id' => (int)($data['condominio_id'] ?? 0),
            'titolo' => trim((string)($data['titolo'] ?? '')),
            'stato' => $data['stato'] ?? 'bozza',
            'note' => trim((string)($data['note'] ?? '')),
        ]);
        return $ok ? $pdo->lastInsertId() : false;
    }

    /**
     * Motivo per cui il preventivo non puo' essere approvato, o null.
     * Lo stato 'approvato' e' unico per esercizio: rifiuta se ne esiste gia'
     * un altro approvato o se il preventivo non ha voci.
     */
    public static function motivoBloccoApprovazione(int $id): ?string
    {
        global $pdo;
        $p = self::find($id);
        if (!$p) return 'Preventivo non trovato.';
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM preventivo_voci WHERE preventivo_id=:pid');
        $stmt->execute(['pid' => $id]);
        if ((int)$stmt->fetchColumn() === 0) {
            return 'Impossibile approvare: il preventivo non ha voci.';
        }
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM preventivi WHERE esercizio_id=:eid AND stato='approvato' AND id<>:id");
        $stmt->execute(['eid' => (int)$p['esercizio_id'], 'id' => $id]);
        if ((int)$stmt->fetchColumn() > 0) {
            return 'Esiste gia un preventivo approvato per questo esercizio.';
        }
        return null;
    }

    public static function update(int $id, array $data): bool
    {
        global $pdo;
        // L'approvazione e' bloccata se il preventivo non ha voci o se esiste
        // gia' un altro preventivo approvato per lo stesso esercizio.
        if (($data['stato'] ?? 'bozza') === 'approvato' && self::motivoBloccoApprovazione($id) !== null) {
            return false;
        }
        $stmt = $pdo->prepare('UPDATE preventivi SET titolo=:titolo, stato=:stato, note=:note, updated_at=NOW() WHERE id=:id');
        return $stmt->execute([
            'id' => $id,
            'titolo' => trim((string)($data['titolo'] ?? '')),
            'stato' => $data['stato'] ?? 'bozza',
            'note' => trim((string)($data['note'] ?? '')),
        ]);
    }

    public static function delete(int $id): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('DELETE FROM preventivi WHERE id=:id');
        return $stmt->execute(['id' => $id]);
    }

    public static function voci(int $preventivoId): array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT v.*, cs.nome AS categoria_nome
                               FROM preventivo_voci v
                               LEFT JOIN categorie_spesa cs ON cs.id=v.categoria_id
                               WHERE v.preventivo_id=:pid ORDER BY v.tipo ASC, v.descrizione ASC');
        $stmt->execute(['pid' => $preventivoId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function addVoce(int $preventivoId, array $data)
    {
        global $pdo;
        $stmt = $pdo->prepare('INSERT INTO preventivo_voci (preventivo_id,categoria_id,descrizione,tipo,importo_previsto)
                               VALUES (:preventivo_id,:categoria_id,:descrizione,:tipo,:importo_previsto)');
        $ok = $stmt->execute([
            'preventivo_id' => $preventivoId,
            'categoria_id' => !empty($data['categoria_id']) ? (int)$data['categoria_id'] : null,
            'descrizione' => trim((string)($data['descrizione'] ?? '')),
            'tipo' => $data['tipo'] ?? 'uscita',
            'importo_previsto' => (float)($data['importo_previsto'] ?? 0),
        ]);
        return $ok ? $pdo->lastInsertId() : false;
    }

    public static function updateVoce(int $voceId, array $data, ?int $preventivoId = null): bool
    {
        global $pdo;
        if ($preventivoId !== null && !self::voceAppartiene($voceId, $preventivoId)) return false;
        $stmt = $pdo->prepare('UPDATE preventivo_voci SET categoria_id=:categoria_id, descrizione=:descrizione, tipo=:tipo, importo_previsto=:importo_previsto WHERE id=:id');
        return $stmt->execute([
            'id' => $voceId,
            'categoria_id' => !empty($data['categoria_id']) ? (int)$data['categoria_id'] : null,
            'descrizione' => trim((string)($data['descrizione'] ?? '')),
            'tipo' => $data['tipo'] ?? 'uscita',
            'importo_previsto' => (float)($data['importo_previsto'] ?? 0),
        ]);
    }

    public static function deleteVoce(int $voceId, ?int $preventivoId = null): bool
    {
        global $pdo;
        if ($preventivoId !== null && !self::voceAppartiene($voceId, $preventivoId)) return false;
        $stmt = $pdo->prepare('DELETE FROM preventivo_voci WHERE id=:id');
        return $stmt->execute(['id' => $voceId]);
    }

    /**
     * Verifica che una voce appartenga al preventivo indicato (anti-IDOR).
     */
    private static function voceAppartiene(int $voceId, int $preventivoId): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM preventivo_voci WHERE id=:id AND preventivo_id=:pid');
        $stmt->execute(['id' => $voceId, 'pid' => $preventivoId]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public static function totali(int $preventivoId): array
    {
        global $pdo;
        $stmt = $pdo->prepare("SELECT
            COALESCE(SUM(CASE WHEN tipo='entrata' THEN importo_previsto ELSE 0 END),0) AS entrate_previste,
            COALESCE(SUM(CASE WHEN tipo='uscita' THEN importo_previsto ELSE 0 END),0) AS uscite_previste
            FROM preventivo_voci WHERE preventivo_id=:pid");
        $stmt->execute(['pid' => $preventivoId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public static function findByEsercizio(int $esercizioId): ?array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT p.*, c.nome AS condominio_nome, e.nome AS esercizio_nome
                               FROM preventivi p
                               JOIN condomini c ON c.id=p.condominio_id
                               JOIN esercizi e ON e.id=p.esercizio_id
                               WHERE p.esercizio_id=:eid
                               ORDER BY (p.stato="approvato") DESC, p.created_at DESC LIMIT 1');
        $stmt->execute(['eid' => $esercizioId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Calcola consuntivo da movimenti reali raggruppati per categoria.
     */
    public static function consuntivo(int $esercizioId): array
    {
        global $pdo;
        $stmt = $pdo->prepare("SELECT
            cs.id AS categoria_id, cs.nome AS categoria_nome,
            COALESCE(SUM(CASE WHEN m.tipo='entrata' THEN m.importo ELSE 0 END),0) AS entrate_reali,
            COALESCE(SUM(CASE WHEN m.tipo='uscita' THEN m.importo ELSE 0 END),0) AS uscite_reali
            FROM movimenti m
            LEFT JOIN categorie_spesa cs ON cs.id=m.categoria_id
            WHERE m.esercizio_id=:eid AND m.deleted_at IS NULL
            GROUP BY cs.id, cs.nome
            ORDER BY cs.nome");
        $stmt->execute(['eid' => $esercizioId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Confronto preventivo vs consuntivo per un esercizio.
     */
    public static function confronto(int $esercizioId): array
    {
        $preventivo = self::findByEsercizio($esercizioId);
        $vociPrev = $preventivo ? self::voci($preventivo['id']) : [];
        $consuntivo = self::consuntivo($esercizioId);

        $catPrev = [];
        foreach ($vociPrev as $v) {
            $catId = $v['categoria_id'] ?? 0;
            if (!isset($catPrev[$catId])) {
                $catPrev[$catId] = ['categoria_nome' => $v['categoria_nome'] ?? 'Senza categoria', 'entrate_previste' => 0, 'uscite_previste' => 0];
            }
            if ($v['tipo'] === 'entrata') {
                $catPrev[$catId]['entrate_previste'] += (float)$v['importo_previsto'];
            } else {
                $catPrev[$catId]['uscite_previste'] += (float)$v['importo_previsto'];
            }
        }

        $catCons = [];
        foreach ($consuntivo as $c) {
            $catId = $c['categoria_id'] ?? 0;
            $catCons[$catId] = $c;
        }

        $allCats = array_unique(array_merge(array_keys($catPrev), array_keys($catCons)));
        sort($allCats);

        $result = [];
        foreach ($allCats as $catId) {
            $nome = $catPrev[$catId]['categoria_nome']
                    ?? $catCons[$catId]['categoria_nome']
                    ?? 'Senza categoria';
            $ep = $catPrev[$catId]['entrate_previste'] ?? 0;
            $up = $catPrev[$catId]['uscite_previste'] ?? 0;
            $er = (float)($catCons[$catId]['entrate_reali'] ?? 0);
            $ur = (float)($catCons[$catId]['uscite_reali'] ?? 0);
            $result[] = [
                'categoria_id' => $catId,
                'categoria_nome' => $nome,
                'entrate_previste' => $ep,
                'uscite_previste' => $up,
                'entrate_reali' => $er,
                'uscite_reali' => $ur,
                'scostamento_entrate' => $er - $ep,
                'scostamento_uscite' => $ur - $up,
            ];
        }
        return $result;
    }
}
