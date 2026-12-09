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
        // Transazione: INSERT prospetto + creazione scadenza fiscale collegata
        $pdo->beginTransaction();
        try {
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
            $pdo->commit();
            return $f24Id;
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('F24::create fallita: ' . $e->getMessage());
            return 0;
        }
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
            'note' => self::scadenzaNote($f24Id),
        ]);
    }

    /**
     * Nota convenzionale che lega una scadenza fiscale di tipo 'f24' al
     * prospetto che l'ha generata (vedi creaScadenzaFiscale).
     */
    private static function scadenzaNote(int $f24Id): string
    {
        return 'Creata automaticamente dal prospetto F24 #' . $f24Id;
    }

    public static function update(int $id, array $data): bool
    {
        global $pdo;
        // Se marcato 'versato' senza data, usa oggi: serve anche alle ritenute collegate
        $dataVersamento = !empty($data['data_versamento'])
            ? $data['data_versamento']
            : (($data['stato'] ?? '') === 'versato' ? date('Y-m-d') : null);
        $pdo->beginTransaction();
        try {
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
                // La scadenza fiscale collegata al prospetto diventa 'completata'
                $stmt3 = $pdo->prepare("UPDATE scadenze_fiscali SET stato='completata', completata_at=NOW(), updated_at=NOW() WHERE tipo='f24' AND note=:note AND stato <> 'completata'");
                $stmt3->execute(['note' => self::scadenzaNote($id)]);
            }
            $pdo->commit();
            return $ok;
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('F24::update fallita: ' . $e->getMessage());
            return false;
        }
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
            AND r.data_pagamento_fattura >= :inizio AND r.data_pagamento_fattura < :fine
            AND r.id NOT IN (SELECT ritenuta_id FROM f24_ritenute)
            ORDER BY r.data_pagamento_fattura ASC");
        $anno = (int)$f['anno_riferimento'];
        $mese = (int)$f['mese_riferimento'];
        $inizio = sprintf('%04d-%02d-01', $anno, $mese);
        $meseFine = $mese + 1;
        $annoFine = $anno;
        if ($meseFine > 12) { $meseFine = 1; $annoFine++; }
        $fine = sprintf('%04d-%02d-01', $annoFine, $meseFine);
        // Range (non YEAR/MONTH) per sfruttare l'indice su data_pagamento_fattura
        $stmt->execute([
            'cid' => (int)$f['condominio_id'],
            'inizio' => $inizio,
            'fine' => $fine,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function ricalcolaTotale(int $f24Id): void
    {
        global $pdo;
        $stmt = $pdo->prepare('UPDATE f24_versamenti SET totale_ritenute = (SELECT COALESCE(SUM(r.importo_ritenuta),0) FROM f24_ritenute fr JOIN ritenute r ON r.id = fr.ritenuta_id WHERE fr.f24_id = :fid AND r.deleted_at IS NULL), updated_at=NOW() WHERE id = :fid2');
        $stmt->execute(['fid' => $f24Id, 'fid2' => $f24Id]);
        // Allinea l'importo della scadenza fiscale collegata al nuovo totale
        $stmt = $pdo->prepare("UPDATE scadenze_fiscali s
            JOIN f24_versamenti f ON f.id = :fid
            SET s.importo = f.totale_ritenute, s.updated_at = NOW()
            WHERE s.tipo = 'f24' AND s.note = :note");
        $stmt->execute(['fid' => $f24Id, 'note' => self::scadenzaNote($f24Id)]);
    }

    /**
     * Elimina (soft) un prospetto F24 in transazione: scollega le ritenute
     * associate e riporta a 'da_versare' quelle marcate 'versata' quando
     * collegate a questo F24 (data_versamento azzerata), poi marca deleted_at
     * e rimuove la scadenza fiscale generata automaticamente (orfana).
     *
     * LIMITAZIONE nota: una ritenuta marcata 'versata' manualmente (non via
     * F24) e poi collegata viene comunque riportata a 'da_versare': lo stato
     * non registra chi ha effettuato il versamento, quindi il caso non e'
     * distinguibile.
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
            // Rimuove la scadenza fiscale orfana creata automaticamente (convenzione: note)
            $stmt = $pdo->prepare("DELETE FROM scadenze_fiscali WHERE tipo = 'f24' AND note = :note");
            $stmt->execute(['note' => self::scadenzaNote($id)]);
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            return false;
        }
    }
}
