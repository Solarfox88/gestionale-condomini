<?php
require_once __DIR__ . '/../config/config.php';

class F24
{
    public static function all(array $filters = []): array
    {
        global $pdo;
        $tf = tenant_condomini_filter();
        $sql = 'SELECT f.*, c.nome AS condominio_nome
            FROM f24_versamenti f
            JOIN condomini c ON c.id = f.condominio_id
            WHERE f.deleted_at IS NULL' . $tf;
        $params = [];
        if (!empty($filters['condominio_id'])) {
            $sql .= ' AND f.condominio_id = :cid';
            $params['cid'] = (int)$filters['condominio_id'];
        }
        if (!empty($filters['anno'])) {
            $sql .= ' AND f.anno_riferimento = :anno';
            $params['anno'] = (int)$filters['anno'];
        }
        if (!empty($filters['stato'])) {
            $sql .= ' AND f.stato = :stato';
            $params['stato'] = $filters['stato'];
        }
        $sql .= ' ORDER BY f.data_scadenza DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function find(int $id): ?array
    {
        global $pdo;
        $tf = tenant_condomini_filter();
        $stmt = $pdo->prepare('SELECT f.*, c.nome AS condominio_nome FROM f24_versamenti f JOIN condomini c ON c.id = f.condominio_id WHERE f.id = :id AND f.deleted_at IS NULL' . $tf);
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function create(array $data): int
    {
        global $pdo;
        $anno = (int)$data['anno_riferimento'];
        $mese = (int)$data['mese_riferimento'];
        // Default: scadenza al 16 del mese successivo al periodo di riferimento
        $scadenza = !empty($data['data_scadenza'])
            ? $data['data_scadenza']
            : self::scadenzaDefault($anno, $mese);
        $stmt = $pdo->prepare('INSERT INTO f24_versamenti (condominio_id, periodo_riferimento, anno_riferimento, mese_riferimento, totale_ritenute, data_scadenza, stato, note) VALUES (:cid, :periodo, :anno, :mese, :totale, :scadenza, :stato, :note)');
        $stmt->execute([
            'cid' => (int)$data['condominio_id'],
            'periodo' => $anno . '-' . str_pad($mese, 2, '0', STR_PAD_LEFT),
            'anno' => $anno,
            'mese' => $mese,
            'totale' => (float)($data['totale_ritenute'] ?? 0),
            'scadenza' => $scadenza,
            'stato' => $data['stato'] ?? 'da_versare',
            'note' => $data['note'] ?? null,
        ]);
        $f24Id = (int)$pdo->lastInsertId();
        if ($f24Id) {
            self::creaScadenzaFiscale($f24Id);
        }
        return $f24Id;
    }

    /**
     * Scadenza predefinita F24: il 16 del mese successivo al periodo.
     */
    public static function scadenzaDefault(int $anno, int $mese): string
    {
        $mese++;
        if ($mese > 12) { $mese = 1; $anno++; }
        return sprintf('%04d-%02d-16', $anno, $mese);
    }

    /**
     * Crea automaticamente una scadenza fiscale di tipo 'f24'
     * allineata alla data_scadenza del prospetto.
     */
    protected static function creaScadenzaFiscale(int $f24Id): void
    {
        require_once __DIR__ . '/ScadenzeFiscali.php';
        $f = self::find($f24Id);
        if (!$f) return;
        ScadenzeFiscali::create([
            'condominio_id' => (int)$f['condominio_id'],
            'tipo' => 'f24',
            'descrizione' => 'Versamento F24 ritenute ' . $f['periodo_riferimento'],
            'data_scadenza' => $f['data_scadenza'],
            'anno_riferimento' => (int)$f['anno_riferimento'],
            'importo' => (float)$f['totale_ritenute'],
            'note' => 'Creata automaticamente dal prospetto F24 #' . $f24Id,
        ]);
    }

    public static function update(int $id, array $data): bool
    {
        global $pdo;
        // Se marcato 'versato' senza data, usa oggi: serve anche alle ritenute collegate
        $dataVersamento = !empty($data['data_versamento'])
            ? $data['data_versamento']
            : (($data['stato'] ?? '') === 'versato' ? date('Y-m-d') : null);
        $stmt = $pdo->prepare('UPDATE f24_versamenti SET data_versamento=:dv, stato=:stato, ricevuta_path=:ricevuta, note=:note, updated_at=NOW() WHERE id=:id');
        $ok = $stmt->execute([
            'id' => $id,
            'dv' => $dataVersamento,
            'stato' => $data['stato'] ?? 'da_versare',
            'ricevuta' => $data['ricevuta_path'] ?? null,
            'note' => $data['note'] ?? null,
        ]);
        // Quando l'F24 risulta versato, le ritenute collegate diventano 'versata'
        if ($ok && ($data['stato'] ?? '') === 'versato') {
            $stmt2 = $pdo->prepare("UPDATE ritenute r
                JOIN f24_ritenute fr ON fr.ritenuta_id = r.id
                SET r.stato = 'versata', r.data_versamento = :dv, r.updated_at = NOW()
                WHERE fr.f24_id = :fid AND r.deleted_at IS NULL");
            $stmt2->execute([
                'fid' => $id,
                'dv' => $dataVersamento,
            ]);
        }
        return $ok;
    }

    public static function ritenutePerId(int $f24Id): array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT r.*, p.cognome AS fornitore_cognome, p.nome AS fornitore_nome, p.ragione_sociale
            FROM f24_ritenute fr
            JOIN ritenute r ON r.id = fr.ritenuta_id
            JOIN persone p ON p.id = r.fornitore_id
            WHERE fr.f24_id = :fid AND r.deleted_at IS NULL
            ORDER BY r.data_fattura ASC');
        $stmt->execute(['fid' => $f24Id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function collegaRitenuta(int $f24Id, int $ritenutaId): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('INSERT IGNORE INTO f24_ritenute (f24_id, ritenuta_id) VALUES (:fid, :rid)');
        return $stmt->execute(['fid' => $f24Id, 'rid' => $ritenutaId]);
    }

    public static function scollegaRitenuta(int $f24Id, int $ritenutaId): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('DELETE FROM f24_ritenute WHERE f24_id = :fid AND ritenuta_id = :rid');
        return $stmt->execute(['fid' => $f24Id, 'rid' => $ritenutaId]);
    }

    /**
     * Ritenute 'da_versare' collegabili a questo F24: stesso condominio e
     * data_pagamento_fattura nel mese di riferimento del prospetto.
     * Esclude le ritenute gia' collegate a un qualunque F24 e quelle
     * soft-deleted.
     */
    public static function ritenuteEleggibili(int $f24Id): array
    {
        global $pdo;
        $f = self::find($f24Id);
        if (!$f) return [];
        $stmt = $pdo->prepare("SELECT r.*, p.cognome AS fornitore_cognome, p.nome AS fornitore_nome, p.ragione_sociale
            FROM ritenute r
            JOIN persone p ON p.id = r.fornitore_id
            WHERE r.condominio_id = :cid
            AND r.stato = 'da_versare' AND r.deleted_at IS NULL
            AND YEAR(r.data_pagamento_fattura) = :anno AND MONTH(r.data_pagamento_fattura) = :mese
            AND r.id NOT IN (SELECT ritenuta_id FROM f24_ritenute)
            ORDER BY r.data_pagamento_fattura ASC");
        $stmt->execute([
            'cid' => (int)$f['condominio_id'],
            'anno' => (int)$f['anno_riferimento'],
            'mese' => (int)$f['mese_riferimento'],
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function ricalcolaTotale(int $f24Id): void
    {
        global $pdo;
        $stmt = $pdo->prepare('UPDATE f24_versamenti SET totale_ritenute = (SELECT COALESCE(SUM(r.importo_ritenuta),0) FROM f24_ritenute fr JOIN ritenute r ON r.id = fr.ritenuta_id WHERE fr.f24_id = :fid AND r.deleted_at IS NULL), updated_at=NOW() WHERE id = :fid2');
        $stmt->execute(['fid' => $f24Id, 'fid2' => $f24Id]);
    }

    /**
     * Elimina (soft) un prospetto F24 in transazione: scollega le ritenute
     * associate e riporta a 'da_versare' solo quelle marcate 'versata' da
     * questo F24 (data_versamento azzerata), poi marca deleted_at.
     */
    public static function delete(int $id): bool
    {
        global $pdo;
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("UPDATE ritenute r
                JOIN f24_ritenute fr ON fr.ritenuta_id = r.id
                SET r.stato = 'da_versare', r.data_versamento = NULL, r.updated_at = NOW()
                WHERE fr.f24_id = :fid AND r.stato = 'versata' AND r.deleted_at IS NULL");
            $stmt->execute(['fid' => $id]);
            $stmt = $pdo->prepare('DELETE FROM f24_ritenute WHERE f24_id = :fid');
            $stmt->execute(['fid' => $id]);
            $stmt = $pdo->prepare('UPDATE f24_versamenti SET deleted_at = NOW() WHERE id = :id AND deleted_at IS NULL');
            $stmt->execute(['id' => $id]);
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            return false;
        }
    }
}
