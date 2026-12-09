<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/Rate.php';

class Esercizi
{
    public static function all(?int $condominioId = null): array
    {
        global $pdo;
        $tf = tenant_condomini_filter();
        if ($condominioId) {
            $stmt = $pdo->prepare('SELECT e.*, c.nome AS condominio_nome FROM esercizi e JOIN condomini c ON c.id=e.condominio_id WHERE e.condominio_id=:cid' . $tf . ' ORDER BY e.data_inizio DESC');
            $stmt->execute(['cid' => $condominioId]);
        } else {
            $stmt = $pdo->query('SELECT e.*, c.nome AS condominio_nome FROM esercizi e JOIN condomini c ON c.id=e.condominio_id WHERE 1=1' . $tf . ' ORDER BY e.data_inizio DESC');
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function find(int $id): ?array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT e.*, c.nome AS condominio_nome FROM esercizi e JOIN condomini c ON c.id=e.condominio_id WHERE e.id=:id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function create(array $data)
    {
        global $pdo;
        // Le date si confrontano solo se presenti (evita deprecazioni PHP 8.2
        // su strtotime(null)); i campi restano comunque NOT NULL a DB.
        if (!empty($data['data_inizio']) && !empty($data['data_fine'])
            && strtotime((string)$data['data_fine']) < strtotime((string)$data['data_inizio'])) return false;
        $stmt = $pdo->prepare('INSERT INTO esercizi (condominio_id,nome,data_inizio,data_fine,stato) VALUES (:condominio_id,:nome,:data_inizio,:data_fine,:stato)');
        $ok = $stmt->execute([
            'condominio_id' => (int)($data['condominio_id'] ?? 0),
            'nome' => trim((string)($data['nome'] ?? '')),
            'data_inizio' => $data['data_inizio'] ?? null,
            'data_fine' => $data['data_fine'] ?? null,
            'stato' => $data['stato'] ?? 'bozza'
        ]);
        return $ok ? $pdo->lastInsertId() : false;
    }

    public static function update(int $id, array $data): bool
    {
        global $pdo;
        if (!empty($data['data_inizio']) && !empty($data['data_fine'])
            && strtotime((string)$data['data_fine']) < strtotime((string)$data['data_inizio'])) return false;
        $stmt = $pdo->prepare('UPDATE esercizi SET nome=:nome, data_inizio=:data_inizio, data_fine=:data_fine, stato=:stato, updated_at=NOW() WHERE id=:id');
        return $stmt->execute([
            'id' => $id,
            'nome' => trim((string)($data['nome'] ?? '')),
            'data_inizio' => $data['data_inizio'] ?? null,
            'data_fine' => $data['data_fine'] ?? null,
            'stato' => $data['stato'] ?? 'bozza',
        ]);
    }

    /**
     * Elimina un esercizio solo se non ha entita collegate (movimenti, rate,
     * preventivi, conguagli): le FK sono ON DELETE CASCADE e una delete su un
     * esercizio con figli distruggerebbe i dati contabili.
     */
    public static function delete(int $id): bool
    {
        global $pdo;
        $figli = 0;
        // I figli soft-deleted bloccano comunque la delete (CASCADE fisico).
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM movimenti WHERE esercizio_id=:id');
        $stmt->execute(['id' => $id]);
        $figli += (int)$stmt->fetchColumn();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM rate WHERE esercizio_id=:id');
        $stmt->execute(['id' => $id]);
        $figli += (int)$stmt->fetchColumn();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM preventivi WHERE esercizio_id=:id');
        $stmt->execute(['id' => $id]);
        $figli += (int)$stmt->fetchColumn();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM conguagli WHERE esercizio_id=:id');
        $stmt->execute(['id' => $id]);
        $figli += (int)$stmt->fetchColumn();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM riparti WHERE esercizio_id=:id');
        $stmt->execute(['id' => $id]);
        $figli += (int)$stmt->fetchColumn();
        if ($figli > 0) return false;
        $stmt = $pdo->prepare('DELETE FROM esercizi WHERE id=:id');
        return $stmt->execute(['id' => $id]);
    }

    public static function riepilogo(int $id): array
    {
        global $pdo;
        $stmt = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN tipo='entrata' THEN importo ELSE 0 END),0) AS entrate, COALESCE(SUM(CASE WHEN tipo='uscita' THEN importo ELSE 0 END),0) AS uscite FROM movimenti WHERE esercizio_id=:id AND deleted_at IS NULL");
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public static function isChiuso(int $id): bool
    {
        $e = self::find($id);
        return $e && $e['stato'] === 'chiuso';
    }

    public static function chiudi(int $id): bool
    {
        global $pdo;
        $stmt = $pdo->prepare("UPDATE esercizi SET stato='chiuso', updated_at=NOW() WHERE id=:id AND stato='aperto'");
        return $stmt->execute(['id' => $id]) && $stmt->rowCount() > 0;
    }

    public static function riapri(int $id): bool
    {
        global $pdo;
        $stmt = $pdo->prepare("UPDATE esercizi SET stato='aperto', updated_at=NOW() WHERE id=:id AND stato='chiuso'");
        return $stmt->execute(['id' => $id]) && $stmt->rowCount() > 0;
    }

    /**
     * Quadrature contabili per un esercizio.
     */
    public static function quadrature(int $id): array
    {
        global $pdo;
        $riepilogo = self::riepilogo($id);

        $stmt = $pdo->prepare("SELECT COALESCE(SUM(importo),0) AS totale_rate FROM rate WHERE esercizio_id=:id AND deleted_at IS NULL");
        $stmt->execute(['id' => $id]);
        $totaleRate = (float)$stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COALESCE(SUM(pg.importo),0) AS totale_incassato FROM pagamenti pg JOIN rate r ON r.id=pg.rata_id WHERE r.esercizio_id=:id AND r.deleted_at IS NULL AND pg.deleted_at IS NULL");
        $stmt->execute(['id' => $id]);
        $totaleIncassato = (float)$stmt->fetchColumn();

        $entrate = (float)$riepilogo['entrate'];
        $uscite = (float)$riepilogo['uscite'];
        $saldo = $entrate - $uscite;
        $residuo = $totaleRate - $totaleIncassato;

        // Coerenza contabile (tolleranza 1 centesimo per gli arrotondamenti):
        // 1) l'incassato registrato analiticamente sulle rate non puo superare
        //    le entrate registrate in prima nota (altrimenti manca il movimento
        //    di entrata corrispondente);
        // 2) non si puo incassare piu di quanto emesso (residuo >= 0).
        // Se una delle due condizioni fallisce i dati sono incoerenti.
        $coerente = ($totaleIncassato <= $entrate + 0.01) && ($residuo >= -0.01);

        return [
            'entrate' => $entrate,
            'uscite' => $uscite,
            'saldo' => $saldo,
            'totale_rate' => $totaleRate,
            'totale_incassato' => $totaleIncassato,
            'residuo' => $residuo,
            'coerente' => $coerente,
        ];
    }

    /**
     * Calcola e salva conguagli per un esercizio.
     * Nota: il consuntivo (totale uscite) e' ripartito per millesimi_proprieta
     * delle unita attive; non viene fatta una ripartizione per tabella o per
     * categoria di spesa perche' i movimenti di prima nota non sono legati a
     * una tabella millesimale specifica.
     */
    public static function calcolaConguagli(int $esercizioId): array
    {
        global $pdo;
        $esercizio = self::find($esercizioId);
        if (!$esercizio) return [];

        // Non si ricalcolano conguagli su un esercizio chiuso.
        if (self::isChiuso($esercizioId)) return [];

        $condId = (int)$esercizio['condominio_id'];
        $riepilogo = self::riepilogo($esercizioId);
        $totaleUscite = (float)$riepilogo['uscite'];

        $stmt = $pdo->prepare("SELECT u.id, u.millesimi_proprieta FROM unita_immobiliari u WHERE u.condominio_id=:cid AND u.status='active' AND u.deleted_at IS NULL");
        $stmt->execute(['cid' => $condId]);
        $unita = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totMillesimi = 0;
        foreach ($unita as $u) $totMillesimi += (float)$u['millesimi_proprieta'];
        if ($totMillesimi <= 0) return [];

        // Somma delle rate emesse (non archiviate) per unita nell'esercizio:
        // rappresenta quanto gia addebitato a titolo di preventivo.
        // Sono escluse le rate generate da conguagli precedenti (referenziate
        // in conguagli.rata_id), altrimenti verrebbero contate due volte.
        $stmtAddebitato = $pdo->prepare("SELECT COALESCE(SUM(r.importo),0) FROM rate r WHERE r.esercizio_id=:eid AND r.unita_id=:uid AND r.deleted_at IS NULL AND r.id NOT IN (SELECT rata_id FROM conguagli WHERE esercizio_id=:eid2 AND rata_id IS NOT NULL)");
        // Somma dei pagamenti effettivi per unita nell'esercizio (informativo).
        $stmtPag = $pdo->prepare("SELECT COALESCE(SUM(pg.importo),0) FROM pagamenti pg JOIN rate r ON r.id=pg.rata_id WHERE r.esercizio_id=:eid AND r.unita_id=:uid AND r.deleted_at IS NULL AND pg.deleted_at IS NULL");

        $results = [];
        $pdo->beginTransaction();
        try {
            // Preserva i conguagli gia convertiti in rata (rata_id NOT NULL):
            // vengono aggiornati invece che cancellati e ricreati.
            $stmt = $pdo->prepare("DELETE FROM conguagli WHERE esercizio_id=:eid AND rata_id IS NULL");
            $stmt->execute(['eid' => $esercizioId]);

            $insert = $pdo->prepare("INSERT INTO conguagli (esercizio_id,condominio_id,unita_id,importo_previsto,importo_consuntivo,importo_conguaglio) VALUES (:eid,:cid,:uid,:prev,:cons,:cong)");
            $updPres = $pdo->prepare("UPDATE conguagli SET importo_previsto=:prev, importo_consuntivo=:cons, importo_conguaglio=:cong WHERE esercizio_id=:eid AND unita_id=:uid AND rata_id IS NOT NULL");
            $chkPres = $pdo->prepare("SELECT COUNT(*) FROM conguagli WHERE esercizio_id=:eid AND unita_id=:uid AND rata_id IS NOT NULL");

            foreach ($unita as $u) {
                // Quota spettante a consuntivo: uscite reali ripartite per millesimi.
                $quota = $totaleUscite * ((float)$u['millesimi_proprieta'] / $totMillesimi);

                $stmtAddebitato->execute(['eid' => $esercizioId, 'uid' => $u['id'], 'eid2' => $esercizioId]);
                $addebitato = (float)$stmtAddebitato->fetchColumn();

                $stmtPag->execute(['eid' => $esercizioId, 'uid' => $u['id']]);
                $pagato = (float)$stmtPag->fetchColumn();

                // Conguaglio = quota consuntivo - quanto gia addebitato a preventivo:
                // positivo = l'unita deve ancora versare; negativo = credito.
                // Eventuali rate non pagate restano dovute a parte.
                $conguaglio = round($quota - $addebitato, 2);

                $params = [
                    'eid' => $esercizioId,
                    'uid' => $u['id'],
                    'prev' => round($addebitato, 2),
                    'cons' => round($quota, 2),
                    'cong' => $conguaglio,
                ];
                $chkPres->execute(['eid' => $esercizioId, 'uid' => $u['id']]);
                if ((int)$chkPres->fetchColumn() > 0) {
                    $updPres->execute($params);
                } else {
                    $insert->execute($params + ['cid' => $condId]);
                }

                $results[] = [
                    'unita_id' => $u['id'],
                    'quota_spettante' => round($quota, 2),
                    'addebitato' => round($addebitato, 2),
                    'pagato' => $pagato,
                    'conguaglio' => $conguaglio,
                ];
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            return [];
        }
        return $results;
    }

    /**
     * Esercizio "aperto" piu recente del condominio: e' il target su cui
     * emettere le rate di conguaglio di un esercizio consuntivato.
     */
    public static function esercizioApertoCorrente(int $condominioId): ?array
    {
        global $pdo;
        $stmt = $pdo->prepare("SELECT * FROM esercizi WHERE condominio_id=:cid AND stato='aperto' ORDER BY data_inizio DESC, id DESC LIMIT 1");
        $stmt->execute(['cid' => $condominioId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Genera rate dai conguagli non ancora convertiti (rata_id IS NULL).
     * Le rate vengono emesse sull'esercizio APERTO corrente del condominio
     * (non sull'esercizio consuntivato, che puo essere chiuso): se non esiste
     * un esercizio aperto ritorna -1 (errore esplicito per il chiamante).
     * Per i conguagli NEGATIVI (credito del condomino) viene emessa una rata
     * di storno con importo negativo: aggiornaStato() la marca 'pagata'
     * (totale pagato 0 >= importo negativo), scelta voluta cosi' che il
     * credito riduca il dovuto complessivo senza risultare insoluta.
     * Il claim su ogni conguaglio e' atomico (UPDATE ... AND rata_id IS NULL):
     * in caso di doppia esecuzione concorrente la rata appena creata viene
     * rimossa e il conguaglio saltato.
     * Ritorna il numero di rate generate, 0 in caso di nessuna generazione,
     * -1 se manca un esercizio aperto.
     */
    public static function generaRateConguaglio(int $esercizioId, string $scadenza): int
    {
        global $pdo;
        // Blocco: non si generano rate di conguaglio da un esercizio chiuso.
        if (self::isChiuso($esercizioId)) return 0;

        $esercizio = self::find($esercizioId);
        if (!$esercizio) return 0;

        // Le rate si emettono sull'esercizio aperto corrente del condominio.
        $esercizioAperto = self::esercizioApertoCorrente((int)$esercizio['condominio_id']);
        if (!$esercizioAperto) return -1;
        $targetEsercizioId = (int)$esercizioAperto['id'];

        $stmt = $pdo->prepare("SELECT cg.*, u.scala, u.piano, u.interno FROM conguagli cg JOIN unita_immobiliari u ON u.id=cg.unita_id WHERE cg.esercizio_id=:eid AND cg.importo_conguaglio <> 0 AND cg.rata_id IS NULL");
        $stmt->execute(['eid' => $esercizioId]);
        $conguagli = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $count = 0;

        $insRata = $pdo->prepare('INSERT INTO rate (esercizio_id,condominio_id,unita_id,descrizione,importo,scadenza,stato) VALUES (:eid,:cid,:uid,:desc,:imp,:scad,:stato)');
        $updCong = $pdo->prepare('UPDATE conguagli SET rata_id=:rid WHERE id=:id AND rata_id IS NULL');
        $delRata = $pdo->prepare('DELETE FROM rate WHERE id=:id');

        $pdo->beginTransaction();
        try {
            foreach ($conguagli as $cg) {
                $cong = (float)$cg['importo_conguaglio'];
                $unitaLabel = ' - Sc.' . ($cg['scala'] ?? '') . ' P.' . ($cg['piano'] ?? '') . ' Int.' . ($cg['interno'] ?? '');
                if ($cong < 0) {
                    // Credito del condomino: rata di storno a importo negativo.
                    $desc = 'Storno credito conguaglio ' . $esercizio['nome'] . $unitaLabel;
                } else {
                    $desc = 'Conguaglio ' . $esercizio['nome'] . $unitaLabel;
                }
                $insRata->execute([
                    'eid' => $targetEsercizioId,
                    'cid' => (int)$cg['condominio_id'],
                    'uid' => (int)$cg['unita_id'],
                    'desc' => $desc,
                    'imp' => $cong,
                    'scad' => $scadenza,
                    'stato' => 'da_pagare',
                ]);
                $rataId = (int)$pdo->lastInsertId();
                // Claim atomico: se un'altra esecuzione ha gia collegato una
                // rata a questo conguaglio, la rata appena inserita e' orfana
                // e va rimossa; il conguaglio si salta.
                $updCong->execute(['rid' => $rataId, 'id' => $cg['id']]);
                if ($updCong->rowCount() === 0) {
                    $delRata->execute(['id' => $rataId]);
                    continue;
                }
                if ($cong < 0) {
                    // Marca la rata di storno come 'pagata' (credito, non dovuta).
                    Rate::aggiornaStato($rataId);
                }
                $count++;
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            return 0;
        }
        return $count;
    }

    /**
     * Restituisce i conguagli salvati per un esercizio.
     */
    public static function conguagli(int $esercizioId): array
    {
        global $pdo;
        $stmt = $pdo->prepare("SELECT cg.*, u.scala, u.piano, u.interno FROM conguagli cg JOIN unita_immobiliari u ON u.id=cg.unita_id WHERE cg.esercizio_id=:eid ORDER BY u.scala, u.piano, u.interno");
        $stmt->execute(['eid' => $esercizioId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
