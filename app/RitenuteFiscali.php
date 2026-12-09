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
            $sql .= ' AND YEAR(r.data_fattura) = :anno';
            $params['anno'] = (int)$filters['anno'];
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

    public static function create(array $data): int
    {
        global $pdo;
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
            'df' => $data['data_fattura'] ?: null,
            'nf' => $data['numero_fattura'] ?? null,
            'dpf' => $data['data_pagamento_fattura'] ?: null,
            'stato' => $data['stato'] ?? 'da_versare',
            'note' => $data['note'] ?? null,
        ]);
        return (int)$pdo->lastInsertId();
    }

    public static function update(int $id, array $data): bool
    {
        global $pdo;
        $imponibile = (float)$data['imponibile_ritenuta'];
        $aliquota = (float)$data['aliquota'];
        $importoRitenuta = round($imponibile * $aliquota / 100, 2);
        $nettoPagare = (float)$data['importo_lordo'] - $importoRitenuta;

        $stmt = $pdo->prepare('UPDATE ritenute SET condominio_id=:cid, esercizio_id=:eid, movimento_id=:mid, fornitore_id=:fid, importo_lordo=:lordo, imponibile_ritenuta=:imponibile, aliquota=:aliq, importo_ritenuta=:ritenuta, netto_pagare=:netto, codice_tributo=:codice, causale_pagamento=:causale, data_fattura=:df, numero_fattura=:nf, data_pagamento_fattura=:dpf, data_versamento=:dv, stato=:stato, note=:note, updated_at=NOW() WHERE id=:id');
        return $stmt->execute([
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
            'df' => $data['data_fattura'] ?: null,
            'nf' => $data['numero_fattura'] ?? null,
            'dpf' => $data['data_pagamento_fattura'] ?: null,
            'dv' => $data['data_versamento'] ?: null,
            'stato' => $data['stato'] ?? 'da_versare',
            'note' => $data['note'] ?? null,
        ]);
    }

    public static function delete(int $id): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('UPDATE ritenute SET deleted_at = NOW() WHERE id = :id AND deleted_at IS NULL');
        return $stmt->execute(['id' => $id]);
    }

    /**
     * Ritenute di un fornitore per anno fiscale (principio di cassa:
     * aggrega su data_pagamento_fattura). Esclude ritenute 'esclusa' e soft-deleted.
     */
    public static function perFornitoreAnno(int $fornitoreId, int $anno, ?int $condominioId = null): array
    {
        global $pdo;
        $tf = tenant_condomini_filter();
        $sql = "SELECT r.*, c.nome AS condominio_nome FROM ritenute r
            JOIN condomini c ON c.id = r.condominio_id
            WHERE r.fornitore_id = :fid AND YEAR(r.data_pagamento_fattura) = :anno
            AND r.stato <> 'esclusa' AND r.deleted_at IS NULL" . $tf;
        $params = ['fid' => $fornitoreId, 'anno' => $anno];
        if ($condominioId) {
            $sql .= ' AND r.condominio_id = :cid';
            $params['cid'] = $condominioId;
        }
        $sql .= ' ORDER BY r.data_fattura ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function riepilogoPerPeriodo(int $anno, int $mese, ?int $condominioId = null): array
    {
        global $pdo;
        $tf = tenant_condomini_filter();
        $sql = "SELECT r.*, c.nome AS condominio_nome, p.cognome AS fornitore_cognome, p.nome AS fornitore_nome
            FROM ritenute r
            JOIN condomini c ON c.id = r.condominio_id
            JOIN persone p ON p.id = r.fornitore_id
            WHERE YEAR(r.data_pagamento_fattura) = :anno AND MONTH(r.data_pagamento_fattura) = :mese
            AND r.stato = 'da_versare' AND r.deleted_at IS NULL" . $tf;
        $params = ['anno' => $anno, 'mese' => $mese];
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
            WHERE YEAR(r.data_fattura) = :anno AND r.deleted_at IS NULL" . $tf;
        $params = ['anno' => $anno];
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
