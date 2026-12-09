<?php
require_once __DIR__ . '/../config/config.php';

class RitenuteFiscali
{
    public static function all(array $filters = []): array
    {
        global $pdo;
        $tf = tenant_condomini_filter();
        $sql = 'SELECT r.*, c.nome AS condominio_nome, e.nome AS esercizio_nome,
                p.cognome AS fornitore_cognome, p.nome AS fornitore_nome, p.ragione_sociale
                FROM ritenute r
                JOIN condomini c ON c.id = r.condominio_id
                JOIN esercizi e ON e.id = r.esercizio_id
                JOIN persone p ON p.id = r.fornitore_id
                WHERE r.deleted_at IS NULL' . $tf;
        $params = [];
        if (!empty($filters['condominio_id'])) {
            $sql .= ' AND r.condominio_id = :cid';
            $params['cid'] = (int)$filters['condominio_id'];
        }
        if (!empty($filters['esercizio_id'])) {
            $sql .= ' AND r.esercizio_id = :eid';
            $params['eid'] = (int)$filters['esercizio_id'];
        }
        if (!empty($filters['fornitore_id'])) {
            $sql .= ' AND r.fornitore_id = :fid';
            $params['fid'] = (int)$filters['fornitore_id'];
        }
        if (!empty($filters['stato'])) {
            $sql .= ' AND r.stato = :stato';
            $params['stato'] = $filters['stato'];
        }
        if (!empty($filters['anno'])) {
            // Range (non YEAR) per sfruttare l'indice su data_fattura
            $sql .= ' AND r.data_fattura >= :inizio AND r.data_fattura < :fine';
            $params['inizio'] = (int)$filters['anno'] . '-01-01';
            $params['fine'] = ((int)$filters['anno'] + 1) . '-01-01';
        }
        $sql .= ' ORDER BY r.data_fattura DESC, r.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function find(int $id): ?array
    {
        global $pdo;
        $tf = tenant_condomini_filter();
        $stmt = $pdo->prepare('SELECT r.*, c.nome AS condominio_nome, e.nome AS esercizio_nome,
            p.cognome AS fornitore_cognome, p.nome AS fornitore_nome, p.ragione_sociale,
            p.codice_fiscale AS fornitore_cf, p.partita_iva AS fornitore_piva
            FROM ritenute r
            JOIN condomini c ON c.id = r.condominio_id
            JOIN esercizi e ON e.id = r.esercizio_id
            JOIN persone p ON p.id = r.fornitore_id
            WHERE r.id = :id AND r.deleted_at IS NULL' . $tf);
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Validazioni di coerenza sui dati di una ritenuta:
     * - l'esercizio deve esistere e appartenere al condominio indicato;
     * - il movimento collegato, se presente, deve appartenere allo stesso condominio;
     * - l'aliquota e' una percentuale 0-100;
     * - gli importi non possono essere negativi.
     */
    private static function validaDati(array $data): bool
    {
        global $pdo;
        $cid = (int)($data['condominio_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT condominio_id FROM esercizi WHERE id = :eid');
        $stmt->execute(['eid' => (int)($data['esercizio_id'] ?? 0)]);
        $eCid = $stmt->fetchColumn();
        if (!$eCid || (int)$eCid !== $cid) {
            return false;
        }
        if (!empty($data['movimento_id'])) {
            $stmt = $pdo->prepare('SELECT condominio_id FROM movimenti WHERE id = :mid AND deleted_at IS NULL');
            $stmt->execute(['mid' => (int)$data['movimento_id']]);
            $mCid = $stmt->fetchColumn();
            if (!$mCid || (int)$mCid !== $cid) {
                return false;
            }
        }
        $aliquota = (float)($data['aliquota'] ?? 0);
        if ($aliquota < 0 || $aliquota > 100) {
            return false;
        }
        if ((float)($data['importo_lordo'] ?? 0) < 0 || (float)($data['imponibile_ritenuta'] ?? 0) < 0) {
            return false;
        }
        return true;
    }

    public static function create(array $data): int
    {
        global $pdo;
        if (!self::validaDati($data)) {
            return 0;
        }
        $imponibile = (float)$data['imponibile_ritenuta'];
        $aliquota = (float)$data['aliquota'];
        $importoRitenuta = round($imponibile * $aliquota / 100, 2);
        $nettoPagare = (float)$data['importo_lordo'] - $importoRitenuta;

        $stmt = $pdo->prepare('INSERT INTO ritenute (condominio_id, esercizio_id, movimento_id, fornitore_id, importo_lordo, imponibile_ritenuta, aliquota, importo_ritenuta, netto_pagare, codice_tributo, causale_pagamento, data_fattura, numero_fattura, data_pagamento_fattura, stato, note)
            VALUES (:cid, :eid, :mid, :fid, :lordo, :imponibile, :aliq, :ritenuta, :netto, :codice, :causale, :df, :nf, :dpf, :stato, :note)');
        $stmt->execute([
            'cid' => (int)$data['condominio_id'],
            'eid' => (int)$data['esercizio_id'],
            'mid' => !empty($data['movimento_id']) ? (int)$data['movimento_id'] : null,
            'fid' => (int)$data['fornitore_id'],
            'lordo' => (float)$data['importo_lordo'],
            'imponibile' => $imponibile,
            'aliq' => $aliquota,
            'ritenuta' => $importoRitenuta,
            'netto' => $nettoPagare,
            'codice' => $data['codice_tributo'] ?? '1040',
            'causale' => $data['causale_pagamento'] ?? 'A',
            'df' => !empty($data['data_fattura']) ? $data['data_fattura'] : null,
            'nf' => $data['numero_fattura'] ?? null,
            'dpf' => !empty($data['data_pagamento_fattura']) ? $data['data_pagamento_fattura'] : null,
            'stato' => $data['stato'] ?? 'da_versare',
            'note' => $data['note'] ?? null,
        ]);
        return (int)$pdo->lastInsertId();
    }

    public static function update(int $id, array $data): bool
    {
        global $pdo;
        if (!self::validaDati($data)) {
            return false;
        }
        $imponibile = (float)$data['imponibile_ritenuta'];
        $aliquota = (float)$data['aliquota'];
        $importoRitenuta = round($imponibile * $aliquota / 100, 2);
        $nettoPagare = (float)$data['importo_lordo'] - $importoRitenuta;

        // Transazione: UPDATE ritenuta + ricalcolo dei prospetti F24 collegati
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('UPDATE ritenute SET condominio_id=:cid, esercizio_id=:eid, movimento_id=:mid, fornitore_id=:fid, importo_lordo=:lordo, imponibile_ritenuta=:imponibile, aliquota=:aliq, importo_ritenuta=:ritenuta, netto_pagare=:netto, codice_tributo=:codice, causale_pagamento=:causale, data_fattura=:df, numero_fattura=:nf, data_pagamento_fattura=:dpf, data_versamento=:dv, stato=:stato, note=:note, updated_at=NOW() WHERE id=:id');
            $ok = $stmt->execute([
                'id' => $id,
                'cid' => (int)$data['condominio_id'],
                'eid' => (int)$data['esercizio_id'],
                'mid' => !empty($data['movimento_id']) ? (int)$data['movimento_id'] : null,
                'fid' => (int)$data['fornitore_id'],
                'lordo' => (float)$data['importo_lordo'],
                'imponibile' => $imponibile,
                'aliq' => $aliquota,
                'ritenuta' => $importoRitenuta,
                'netto' => $nettoPagare,
                'codice' => $data['codice_tributo'] ?? '1040',
                'causale' => $data['causale_pagamento'] ?? 'A',
                'df' => !empty($data['data_fattura']) ? $data['data_fattura'] : null,
                'nf' => $data['numero_fattura'] ?? null,
                'dpf' => !empty($data['data_pagamento_fattura']) ? $data['data_pagamento_fattura'] : null,
                'dv' => !empty($data['data_versamento']) ? $data['data_versamento'] : null,
                'stato' => $data['stato'] ?? 'da_versare',
                'note' => $data['note'] ?? null,
            ]);
            // L'importo della ritenuta puo' essere cambiato: ricalcola i
            // totali degli eventuali prospetti F24 a cui e' collegata.
            if ($ok) {
                require_once __DIR__ . '/F24.php';
                $stmtF = $pdo->prepare('SELECT f24_id FROM f24_ritenute WHERE ritenuta_id = :id');
                $stmtF->execute(['id' => $id]);
                foreach ($stmtF->fetchAll(PDO::FETCH_COLUMN) as $f24Id) {
                    F24::ricalcolaTotale((int)$f24Id);
                }
            }
            $pdo->commit();
            return $ok;
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('RitenuteFiscali::update fallita: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Soft delete in transazione. Se la ritenuta e' collegata a un prospetto
     * F24: prospetto 'versato' => eliminazione rifiutata; altrimenti il join
     * viene rimosso e il totale del prospetto ricalcolato.
     */
    public static function delete(int $id): bool
    {
        global $pdo;
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("SELECT fr.f24_id, f.stato
                FROM f24_ritenute fr
                JOIN f24_versamenti f ON f.id = fr.f24_id
                WHERE fr.ritenuta_id = :id AND f.deleted_at IS NULL");
            $stmt->execute(['id' => $id]);
            $links = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($links as $l) {
                if ($l['stato'] === 'versato') {
                    $pdo->rollBack();
                    return false;
                }
            }
            if ($links) {
                $stmt = $pdo->prepare('DELETE FROM f24_ritenute WHERE ritenuta_id = :id');
                $stmt->execute(['id' => $id]);
                require_once __DIR__ . '/F24.php';
                foreach ($links as $l) {
                    F24::ricalcolaTotale((int)$l['f24_id']);
                }
            }
            $stmt = $pdo->prepare('UPDATE ritenute SET deleted_at = NOW() WHERE id = :id AND deleted_at IS NULL');
            $stmt->execute(['id' => $id]);
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('RitenuteFiscali::delete fallita: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Ritenute di un fornitore per anno fiscale (principio di cassa:
     * aggrega su data_pagamento_fattura). Esclude ritenute 'esclusa' e soft-deleted.
     * Le ritenute senza data_pagamento_fattura NON rientrano in nessun anno:
     * il parametro out $mancanti (se passato) ne restituisce il conteggio,
     * cosi' il chiamante puo' segnalare i dati esclusi invece di ignorarli.
     */
    public static function perFornitoreAnno(int $fornitoreId, int $anno, ?int $condominioId = null, ?int &$mancanti = null): array
    {
        global $pdo;
        $tf = tenant_condomini_filter();
        $sql = "SELECT r.*, c.nome AS condominio_nome FROM ritenute r
            JOIN condomini c ON c.id = r.condominio_id
            WHERE r.fornitore_id = :fid
            AND r.data_pagamento_fattura >= :inizio AND r.data_pagamento_fattura < :fine
            AND r.stato <> 'esclusa' AND r.deleted_at IS NULL" . $tf;
        $params = ['fid' => $fornitoreId, 'inizio' => $anno . '-01-01', 'fine' => ($anno + 1) . '-01-01'];
        if ($condominioId) {
            $sql .= ' AND r.condominio_id = :cid';
            $params['cid'] = $condominioId;
        }
        $sql .= ' ORDER BY r.data_fattura ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (func_num_args() > 3) {
            $mancanti = self::senzaDataPagamento($condominioId)[$fornitoreId] ?? 0;
        }
        return $rows;
    }

    /**
     * Tutte le ritenute dell'anno fiscale (principio di cassa su
     * data_pagamento_fattura) per tutti i fornitori: usata da admin/cu.php
     * per evitare una query per fornitore (N+1).
     */
    public static function perAnno(int $anno, ?int $condominioId = null): array
    {
        global $pdo;
        $tf = tenant_condomini_filter();
        $sql = "SELECT r.*, c.nome AS condominio_nome FROM ritenute r
            JOIN condomini c ON c.id = r.condominio_id
            WHERE r.data_pagamento_fattura >= :inizio AND r.data_pagamento_fattura < :fine
            AND r.stato <> 'esclusa' AND r.deleted_at IS NULL" . $tf;
        $params = ['inizio' => $anno . '-01-01', 'fine' => ($anno + 1) . '-01-01'];
        if ($condominioId) {
            $sql .= ' AND r.condominio_id = :cid';
            $params['cid'] = $condominioId;
        }
        $sql .= ' ORDER BY r.fornitore_id, r.data_fattura ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Conteggio per fornitore delle ritenute con data_pagamento_fattura NULL
     * (escluse dai riepiloghi per anno in quanto non attribuibili a un periodo).
     * Restituisce una mappa fornitore_id => numero ritenute senza data.
     */
    public static function senzaDataPagamento(?int $condominioId = null): array
    {
        global $pdo;
        $tf = tenant_condomini_filter();
        $sql = "SELECT r.fornitore_id, COUNT(*) AS n FROM ritenute r
            JOIN condomini c ON c.id = r.condominio_id
            WHERE r.data_pagamento_fattura IS NULL
            AND r.stato <> 'esclusa' AND r.deleted_at IS NULL" . $tf;
        $params = [];
        if ($condominioId) {
            $sql .= ' AND r.condominio_id = :cid';
            $params['cid'] = $condominioId;
        }
        $sql .= ' GROUP BY r.fornitore_id';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int)$row['fornitore_id']] = (int)$row['n'];
        }
        return $map;
    }

    public static function riepilogoPerPeriodo(int $anno, int $mese, ?int $condominioId = null): array
    {
        global $pdo;
        $tf = tenant_condomini_filter();
        $sql = "SELECT r.*, c.nome AS condominio_nome, p.cognome AS fornitore_cognome, p.nome AS fornitore_nome
            FROM ritenute r
            JOIN condomini c ON c.id = r.condominio_id
            JOIN persone p ON p.id = r.fornitore_id
            WHERE r.data_pagamento_fattura >= :inizio AND r.data_pagamento_fattura < :fine
            AND r.stato = 'da_versare' AND r.deleted_at IS NULL" . $tf;
        $meseFine = $mese + 1;
        $annoFine = $anno;
        if ($meseFine > 12) { $meseFine = 1; $annoFine++; }
        $params = [
            'inizio' => sprintf('%04d-%02d-01', $anno, $mese),
            'fine' => sprintf('%04d-%02d-01', $annoFine, $meseFine),
        ];
        if ($condominioId) {
            $sql .= ' AND r.condominio_id = :cid';
            $params['cid'] = $condominioId;
        }
        $sql .= ' ORDER BY r.data_pagamento_fattura ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function totaliPerAnno(int $anno, ?int $condominioId = null): array
    {
        global $pdo;
        $tf = tenant_condomini_filter();
        $sql = "SELECT
            COUNT(*) AS num_ritenute,
            COALESCE(SUM(r.importo_lordo), 0) AS totale_lordo,
            COALESCE(SUM(r.importo_ritenuta), 0) AS totale_ritenute,
            COALESCE(SUM(r.netto_pagare), 0) AS totale_netto,
            COALESCE(SUM(CASE WHEN r.stato='da_versare' THEN r.importo_ritenuta ELSE 0 END), 0) AS da_versare,
            COALESCE(SUM(CASE WHEN r.stato='versata' THEN r.importo_ritenuta ELSE 0 END), 0) AS versate
            FROM ritenute r
            JOIN condomini c ON c.id = r.condominio_id
            WHERE r.data_fattura >= :inizio AND r.data_fattura < :fine AND r.deleted_at IS NULL" . $tf;
        $params = ['inizio' => $anno . '-01-01', 'fine' => ($anno + 1) . '-01-01'];
        if ($condominioId) {
            $sql .= ' AND r.condominio_id = :cid';
            $params['cid'] = $condominioId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Movimenti di tipo 'uscita' associati a un fornitore (persona),
     * per collegare una ritenuta al movimento contabile.
     * Restituisce tutti i record del tenant: il filtro per
     * condominio/esercizio/fornitore avviene lato client.
     */
    public static function movimentiUscita(): array
    {
        global $pdo;
        $tf = tenant_condomini_filter();
        $stmt = $pdo->query("SELECT m.id, m.condominio_id, m.esercizio_id, m.persona_id,
                m.data_movimento, m.importo, m.descrizione
            FROM movimenti m
            JOIN condomini c ON c.id = m.condominio_id
            WHERE m.tipo = 'uscita' AND m.deleted_at IS NULL
            AND m.persona_id IS NOT NULL" . $tf . "
            ORDER BY m.data_movimento DESC, m.id DESC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
