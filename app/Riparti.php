<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/Esercizi.php';

class Riparti
{
    public static function all(?int $condominioId = null): array
    {
        global $pdo;
        $tf = tenant_condomini_filter();
        $sql = 'SELECT r.*, c.nome AS condominio_nome, e.nome AS esercizio_nome,
                cs.nome AS categoria_nome, tm.nome AS tabella_nome
                FROM riparti r
                JOIN condomini c ON c.id = r.condominio_id
                JOIN esercizi e ON e.id = r.esercizio_id
                LEFT JOIN categorie_spesa cs ON cs.id = r.categoria_id
                LEFT JOIN tabelle_millesimali tm ON tm.id = r.tabella_personalizzata_id
                WHERE 1=1' . $tf;
        $params = [];
        if ($condominioId) {
            $sql .= ' AND r.condominio_id = :cid';
            $params['cid'] = $condominioId;
        }
        $sql .= ' ORDER BY r.created_at DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function find(int $id): ?array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT r.*, c.nome AS condominio_nome, e.nome AS esercizio_nome,
                               cs.nome AS categoria_nome, tm.nome AS tabella_nome
                               FROM riparti r
                               JOIN condomini c ON c.id = r.condominio_id
                               JOIN esercizi e ON e.id = r.esercizio_id
                               LEFT JOIN categorie_spesa cs ON cs.id = r.categoria_id
                               LEFT JOIN tabelle_millesimali tm ON tm.id = r.tabella_personalizzata_id
                               WHERE r.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function create(array $data)
    {
        global $pdo;
        $condominioId = (int)($data['condominio_id'] ?? 0);
        // L'esercizio e la tabella personalizzata devono appartenere al
        // condominio indicato (anti cross-condominio).
        $chk = $pdo->prepare('SELECT COUNT(*) FROM esercizi WHERE id=:id AND condominio_id=:cid');
        $chk->execute(['id' => (int)($data['esercizio_id'] ?? 0), 'cid' => $condominioId]);
        if ((int)$chk->fetchColumn() === 0) return false;
        if (!empty($data['tabella_personalizzata_id'])) {
            $chk = $pdo->prepare('SELECT COUNT(*) FROM tabelle_millesimali WHERE id=:id AND condominio_id=:cid');
            $chk->execute(['id' => (int)$data['tabella_personalizzata_id'], 'cid' => $condominioId]);
            if ((int)$chk->fetchColumn() === 0) return false;
        }
        $stmt = $pdo->prepare('INSERT INTO riparti (condominio_id, esercizio_id, descrizione, tipo_millesimi, tabella_personalizzata_id, importo_totale, tipo_spesa, categoria_id, scala_filtro, stato, num_rate, note)
                               VALUES (:condominio_id, :esercizio_id, :descrizione, :tipo_millesimi, :tabella_personalizzata_id, :importo_totale, :tipo_spesa, :categoria_id, :scala_filtro, :stato, :num_rate, :note)');
        $ok = $stmt->execute([
            'condominio_id' => $condominioId,
            'esercizio_id' => (int)$data['esercizio_id'],
            'descrizione' => trim((string)($data['descrizione'] ?? '')),
            'tipo_millesimi' => $data['tipo_millesimi'] ?? 'proprieta',
            'tabella_personalizzata_id' => !empty($data['tabella_personalizzata_id']) ? (int)$data['tabella_personalizzata_id'] : null,
            'importo_totale' => (float)($data['importo_totale'] ?? 0),
            'tipo_spesa' => $data['tipo_spesa'] ?? 'ordinaria',
            'categoria_id' => !empty($data['categoria_id']) ? (int)$data['categoria_id'] : null,
            'scala_filtro' => !empty($data['scala_filtro']) ? trim((string)$data['scala_filtro']) : null,
            'stato' => 'bozza',
            'num_rate' => max(1, (int)($data['num_rate'] ?? 1)),
            'note' => trim((string)($data['note'] ?? ''))
        ]);
        return $ok ? $pdo->lastInsertId() : false;
    }

    public static function update(int $id, array $data): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('UPDATE riparti SET descrizione = :descrizione, tipo_millesimi = :tipo_millesimi,
                               tabella_personalizzata_id = :tabella_personalizzata_id,
                               importo_totale = :importo_totale, tipo_spesa = :tipo_spesa,
                               categoria_id = :categoria_id, scala_filtro = :scala_filtro,
                               num_rate = :num_rate, note = :note, updated_at = NOW() WHERE id = :id');
        return $stmt->execute([
            'id' => $id,
            'descrizione' => trim((string)($data['descrizione'] ?? '')),
            'tipo_millesimi' => $data['tipo_millesimi'] ?? 'proprieta',
            'tabella_personalizzata_id' => !empty($data['tabella_personalizzata_id']) ? (int)$data['tabella_personalizzata_id'] : null,
            'importo_totale' => (float)($data['importo_totale'] ?? 0),
            'tipo_spesa' => $data['tipo_spesa'] ?? 'ordinaria',
            'categoria_id' => !empty($data['categoria_id']) ? (int)$data['categoria_id'] : null,
            'scala_filtro' => !empty($data['scala_filtro']) ? trim((string)$data['scala_filtro']) : null,
            'num_rate' => max(1, (int)($data['num_rate'] ?? 1)),
            'note' => trim((string)($data['note'] ?? ''))
        ]);
    }

    /**
     * Elimina un riparto solo se non ha gia generato rate: in quel caso la
     * delete svuoterebbe riparti_dettaglio (CASCADE) lasciando rate orfane.
     */
    public static function delete(int $id): bool
    {
        global $pdo;
        $riparto = self::find($id);
        if (!$riparto) return false;
        if ($riparto['stato'] === 'rate_generate') return false;
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM rate WHERE riparto_id = :id AND deleted_at IS NULL');
        $stmt->execute(['id' => $id]);
        if ((int)$stmt->fetchColumn() > 0) return false;
        $stmt = $pdo->prepare('DELETE FROM riparti WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public static function updateStato(int $id, string $stato): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('UPDATE riparti SET stato = :stato, updated_at = NOW() WHERE id = :id');
        return $stmt->execute(['id' => $id, 'stato' => $stato]);
    }

    /**
     * Calcola il riparto: per ogni unita del condominio (filtrata per scala se impostato),
     * determina la quota in base alla tabella millesimale scelta.
     * Supporta: esclusioni, tabelle personalizzate, spese individuali, scala filtro.
     */
    public static function calcola(int $ripartoId): bool
    {
        global $pdo;
        $riparto = self::find($ripartoId);
        if (!$riparto) return false;

        // Non si ricalcola un riparto le cui rate sono gia state emesse:
        // il ricalcolo svuoterebbe il dettaglio mentre le rate restano.
        if ($riparto['stato'] === 'rate_generate') return false;

        $importoTotale = (float)$riparto['importo_totale'];
        $condominioId = (int)$riparto['condominio_id'];

        // Get units filtered by scala if set
        $sqlUnita = "SELECT id, scala, piano, interno, millesimi_proprieta, millesimi_scale, millesimi_ascensore, millesimi_riscaldamento
                     FROM unita_immobiliari WHERE condominio_id = :cid AND status = 'active' AND deleted_at IS NULL";
        $paramsUnita = ['cid' => $condominioId];
        if (!empty($riparto['scala_filtro'])) {
            $sqlUnita .= ' AND scala = :scala';
            $paramsUnita['scala'] = $riparto['scala_filtro'];
        }
        $sqlUnita .= ' ORDER BY scala, piano, interno';
        $stmt = $pdo->prepare($sqlUnita);
        $stmt->execute($paramsUnita);
        $unita = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($unita)) return false;

        // Get millesimi values
        $millesimi = [];
        if ($riparto['tipo_millesimi'] === 'personalizzato' && !empty($riparto['tabella_personalizzata_id'])) {
            $stmtP = $pdo->prepare('SELECT unita_id, valore FROM millesimi_personalizzati WHERE tabella_id = :tid');
            $stmtP->execute(['tid' => (int)$riparto['tabella_personalizzata_id']]);
            foreach ($stmtP->fetchAll(PDO::FETCH_ASSOC) as $mp) {
                $millesimi[(int)$mp['unita_id']] = (float)$mp['valore'];
            }
        }

        $colonna = self::colonnaMillesimi($riparto['tipo_millesimi']);

        // Check for existing exclusions
        $existingExclusions = [];
        $stmtExcl = $pdo->prepare('SELECT unita_id FROM riparti_dettaglio WHERE riparto_id = :rid AND esclusa = 1');
        $stmtExcl->execute(['rid' => $ripartoId]);
        foreach ($stmtExcl->fetchAll(PDO::FETCH_ASSOC) as $ex) {
            $existingExclusions[(int)$ex['unita_id']] = true;
        }

        // Cache delle rettifiche manuali per unita: al ricalcolo il dettaglio
        // viene rigenerato e le rettifiche verrebbero perse senza ripristino.
        $existingRettifiche = [];
        $stmtRett = $pdo->prepare('SELECT unita_id, importo_rettificato FROM riparti_dettaglio WHERE riparto_id = :rid AND importo_rettificato IS NOT NULL');
        $stmtRett->execute(['rid' => $ripartoId]);
        foreach ($stmtRett->fetchAll(PDO::FETCH_ASSOC) as $rt) {
            $existingRettifiche[(int)$rt['unita_id']] = (float)$rt['importo_rettificato'];
        }

        $pdo->beginTransaction();
        try {
            $del = $pdo->prepare('DELETE FROM riparti_dettaglio WHERE riparto_id = :rid');
            $del->execute(['rid' => $ripartoId]);

            $ins = $pdo->prepare('INSERT INTO riparti_dettaglio (riparto_id, unita_id, millesimi, importo, esclusa, importo_rettificato) VALUES (:rid, :uid, :mill, :imp, :escl, :rett)');
            $insRow = function (int $uid, float $mill, float $imp, int $escl) use ($ins, $ripartoId, $existingRettifiche) {
                $ins->execute([
                    'rid' => $ripartoId,
                    'uid' => $uid,
                    'mill' => $mill,
                    'imp' => $imp,
                    'escl' => $escl,
                    'rett' => $existingRettifiche[$uid] ?? null,
                ]);
            };

            // For individual expenses, assign 100% to first unit (user picks unit in detail)
            if ($riparto['tipo_spesa'] === 'individuale') {
                foreach ($unita as $i => $u) {
                    $imp = ($i === 0) ? $importoTotale : 0;
                    $insRow((int)$u['id'], 0, $imp, 0);
                }
                self::updateStato($ripartoId, 'calcolato');
                $pdo->commit();
                return true;
            }

            // Collect millesimi per unit, respecting exclusions
            $unitaConMillesimi = [];
            $totaleMillesimi = 0;
            foreach ($unita as $u) {
                $uid = (int)$u['id'];
                $esclusa = isset($existingExclusions[$uid]) ? 1 : 0;
                if ($riparto['tipo_millesimi'] === 'personalizzato') {
                    $mill = $millesimi[$uid] ?? 0;
                } else {
                    $mill = (float)$u[$colonna];
                }
                $unitaConMillesimi[] = ['id' => $uid, 'millesimi' => $mill, 'esclusa' => $esclusa];
                if (!$esclusa) $totaleMillesimi += $mill;
            }

            $sommaImporti = 0;
            $nonEscluse = array_filter($unitaConMillesimi, fn($u) => !$u['esclusa']);
            $nonEscluseKeys = array_keys($nonEscluse);
            $lastKey = end($nonEscluseKeys);

            foreach ($unitaConMillesimi as $i => $u) {
                if ($u['esclusa']) {
                    $insRow($u['id'], $u['millesimi'], 0, 1);
                    continue;
                }
                if ($totaleMillesimi > 0) {
                    $quota = round($importoTotale * $u['millesimi'] / $totaleMillesimi, 2);
                } else {
                    $quota = round($importoTotale / count($nonEscluse), 2);
                }
                // Last non-excluded unit gets remainder for rounding
                if ($i === $lastKey) {
                    $quota = round($importoTotale - $sommaImporti, 2);
                }
                $sommaImporti += $quota;
                $insRow($u['id'], $u['millesimi'], $quota, 0);
            }

            self::updateStato($ripartoId, 'calcolato');
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            return false;
        }
    }

    public static function getDettaglio(int $ripartoId): array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT rd.*, ui.scala, ui.piano, ui.interno, ui.descrizione AS unita_desc,
                               ui.millesimi_proprieta, ui.millesimi_scale, ui.millesimi_ascensore, ui.millesimi_riscaldamento
                               FROM riparti_dettaglio rd
                               JOIN unita_immobiliari ui ON ui.id = rd.unita_id
                               WHERE rd.riparto_id = :rid
                               ORDER BY ui.scala, ui.piano, ui.interno');
        $stmt->execute(['rid' => $ripartoId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Toggle exclusion of a unit from riparto.
     * Esclusione (esclusa=1): la quota viene azzerata.
     * Reinserimento (esclusa=0): la quota teorica della riga viene ricalcolata
     * con lo stesso algoritmo di calcola() (proporzione sui millesimi delle
     * righe non escluse, ripartizione equa se il totale millesimi e' zero).
     * Nota: i totali delle altre righe non sono ribilanciati qui — la pagina
     * di dettaglio invoca comunque calcola() subito dopo il toggle, che
     * rigenera l'intero dettaglio con le quote definitive.
     */
    public static function toggleEsclusione(int $ripartoId, int $unitaId): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT esclusa, millesimi FROM riparti_dettaglio WHERE riparto_id = :rid AND unita_id = :uid');
        $stmt->execute(['rid' => $ripartoId, 'uid' => $unitaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return false;

        if (!$row['esclusa']) {
            // Esclusione: importo azzerato.
            $upd = $pdo->prepare('UPDATE riparti_dettaglio SET esclusa = 1, importo = 0 WHERE riparto_id = :rid AND unita_id = :uid');
            return $upd->execute(['rid' => $ripartoId, 'uid' => $unitaId]);
        }

        // Reinserimento: ricalcolo della quota teorica per questa riga.
        $riparto = self::find($ripartoId);
        if (!$riparto) return false;
        $importoTotale = (float)$riparto['importo_totale'];

        // Millesimi e numero delle righe attualmente non escluse: questa riga
        // torna attiva e va conteggiata nel denominatore.
        $totStmt = $pdo->prepare('SELECT COALESCE(SUM(millesimi),0) AS tm, COUNT(*) AS n FROM riparti_dettaglio WHERE riparto_id = :rid AND esclusa = 0');
        $totStmt->execute(['rid' => $ripartoId]);
        $totRow = $totStmt->fetch(PDO::FETCH_ASSOC);
        $totaleMillesimi = (float)$totRow['tm'] + (float)$row['millesimi'];
        $numNonEscluse = (int)$totRow['n'] + 1;

        if ($totaleMillesimi > 0) {
            $quota = round($importoTotale * (float)$row['millesimi'] / $totaleMillesimi, 2);
        } else {
            $quota = round($importoTotale / max(1, $numNonEscluse), 2);
        }

        $upd = $pdo->prepare('UPDATE riparti_dettaglio SET esclusa = 0, importo = :imp WHERE riparto_id = :rid AND unita_id = :uid');
        return $upd->execute(['imp' => $quota, 'rid' => $ripartoId, 'uid' => $unitaId]);
    }

    /**
     * Manually adjust (rettifica) the importo for a specific unit in the riparto.
     */
    public static function rettificaQuota(int $dettaglioId, float $nuovoImporto): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('UPDATE riparti_dettaglio SET importo_rettificato = :imp WHERE id = :id');
        return $stmt->execute(['imp' => $nuovoImporto, 'id' => $dettaglioId]);
    }

    /**
     * Get the effective importo for a dettaglio row (rettificato if set, else importo).
     */
    public static function importoEffettivo(array $dettaglio): float
    {
        if ($dettaglio['importo_rettificato'] !== null) {
            return (float)$dettaglio['importo_rettificato'];
        }
        return (float)$dettaglio['importo'];
    }

    /**
     * Genera le rate dal riparto calcolato, linking them back to riparto.
     */
    public static function generaRate(int $ripartoId, string $dataInizioScadenza): bool
    {
        global $pdo;
        $riparto = self::find($ripartoId);
        if (!$riparto || !in_array($riparto['stato'], ['calcolato', 'approvato'])) return false;

        // Blocco: non si possono emettere rate su un esercizio chiuso.
        if (Esercizi::isChiuso((int)$riparto['esercizio_id'])) return false;

        $dettaglio = self::getDettaglio($ripartoId);
        if (empty($dettaglio)) return false;

        $numRate = max(1, (int)$riparto['num_rate']);

        $pdo->beginTransaction();
        try {
            // Claim atomico: solo una esecuzione puo' transitare il riparto da
            // calcolato/approvato a rate_generate; le altre falliscono qui.
            $claim = $pdo->prepare("UPDATE riparti SET stato='rate_generate', updated_at=NOW() WHERE id=:id AND stato IN ('calcolato','approvato')");
            $claim->execute(['id' => $ripartoId]);
            if ($claim->rowCount() === 0) {
                $pdo->rollBack();
                return false;
            }

            // Scadenze ancorate al giorno del mese della prima rata: si parte dal
            // primo del mese + N mesi e poi si imposta il giorno a
            // min(giorno_origine, giorni del mese). Evita slittamenti tipo
            // 31 gennaio -> 3 marzo.
            $baseDate = new DateTime($dataInizioScadenza);
            $giornoOrigine = (int)$baseDate->format('d');
            $primoDelMese = (clone $baseDate)->modify('first day of this month');

            $ins = $pdo->prepare('INSERT INTO rate (esercizio_id, condominio_id, unita_id, descrizione, importo, scadenza, stato, riparto_id)
                                  VALUES (:eid, :cid, :uid, :desc, :imp, :scad, :stato, :rid)');

            foreach ($dettaglio as $d) {
                if ($d['esclusa']) continue;
                $importoUnita = self::importoEffettivo($d);
                if ($importoUnita <= 0) continue;

                $importoRata = round($importoUnita / $numRate, 2);
                $somma = 0;

                for ($r = 0; $r < $numRate; $r++) {
                    $scadDate = (clone $primoDelMese)->modify('+' . $r . ' months');
                    $scadDate->setDate((int)$scadDate->format('Y'), (int)$scadDate->format('m'), min($giornoOrigine, (int)$scadDate->format('t')));
                    $scadenza = $scadDate->format('Y-m-d');
                    $imp = ($r === $numRate - 1) ? round($importoUnita - $somma, 2) : $importoRata;
                    $somma += $imp;

                    $unitaLabel = trim(($d['scala'] ?? '') . ' ' . ($d['piano'] ?? '') . ' ' . ($d['interno'] ?? ''));
                    $desc = $riparto['descrizione'] . ' - ' . ($unitaLabel ?: 'Unita ' . $d['unita_id']);
                    if ($numRate > 1) {
                        $desc .= ' (rata ' . ($r + 1) . '/' . $numRate . ')';
                    }

                    $ins->execute([
                        'eid' => (int)$riparto['esercizio_id'],
                        'cid' => (int)$riparto['condominio_id'],
                        'uid' => (int)$d['unita_id'],
                        'desc' => $desc,
                        'imp' => $imp,
                        'scad' => $scadenza,
                        'stato' => 'da_pagare',
                        'rid' => $ripartoId
                    ]);
                }
            }

            // Lo stato e' gia 'rate_generate' dal claim atomico iniziale.
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            return false;
        }
    }

    /**
     * Riepilogo millesimi per condominio.
     */
    public static function riepilogoMillesimi(int $condominioId): array
    {
        global $pdo;
        $stmt = $pdo->prepare("SELECT
            SUM(millesimi_proprieta) AS tot_proprieta,
            SUM(millesimi_scale) AS tot_scale,
            SUM(millesimi_ascensore) AS tot_ascensore,
            SUM(millesimi_riscaldamento) AS tot_riscaldamento,
            COUNT(*) AS num_unita
            FROM unita_immobiliari WHERE condominio_id = :cid AND status = 'active' AND deleted_at IS NULL");
        $stmt->execute(['cid' => $condominioId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Get distinct scala values for a condominio.
     */
    public static function scaleCondominio(int $condominioId): array
    {
        global $pdo;
        $stmt = $pdo->prepare("SELECT DISTINCT scala FROM unita_immobiliari WHERE condominio_id = :cid AND status = 'active' AND deleted_at IS NULL AND scala IS NOT NULL AND scala != '' ORDER BY scala");
        $stmt->execute(['cid' => $condominioId]);
        return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'scala');
    }

    /**
     * Rate generate da un riparto.
     */
    public static function rateGenerate(int $ripartoId): array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT r.*, ui.scala, ui.piano, ui.interno FROM rate r JOIN unita_immobiliari ui ON ui.id = r.unita_id WHERE r.riparto_id = :rid AND r.deleted_at IS NULL ORDER BY ui.scala, ui.piano, ui.interno, r.scadenza');
        $stmt->execute(['rid' => $ripartoId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // --- Tabelle millesimali personalizzate ---

    public static function tabelleMillesimali(int $condominioId): array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT * FROM tabelle_millesimali WHERE condominio_id = :cid ORDER BY nome');
        $stmt->execute(['cid' => $condominioId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function findTabella(int $id): ?array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT tm.*, c.nome AS condominio_nome FROM tabelle_millesimali tm JOIN condomini c ON c.id = tm.condominio_id WHERE tm.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function createTabella(int $condominioId, string $nome, string $descrizione = ''): int
    {
        global $pdo;
        $stmt = $pdo->prepare('INSERT INTO tabelle_millesimali (condominio_id, nome, descrizione) VALUES (:cid, :nome, :desc)');
        $stmt->execute(['cid' => $condominioId, 'nome' => trim($nome), 'desc' => trim($descrizione)]);
        return (int)$pdo->lastInsertId();
    }

    public static function deleteTabella(int $id): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('DELETE FROM tabelle_millesimali WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public static function getMillesimiPersonalizzati(int $tabellaId): array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT mp.*, ui.scala, ui.piano, ui.interno, ui.descrizione AS unita_desc
                               FROM millesimi_personalizzati mp
                               JOIN unita_immobiliari ui ON ui.id = mp.unita_id
                               WHERE mp.tabella_id = :tid
                               ORDER BY ui.scala, ui.piano, ui.interno');
        $stmt->execute(['tid' => $tabellaId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function salvaMillesimiPersonalizzati(int $tabellaId, array $unitaIds, array $valori): bool
    {
        global $pdo;
        $pdo->beginTransaction();
        try {
            $del = $pdo->prepare('DELETE FROM millesimi_personalizzati WHERE tabella_id = :tid');
            $del->execute(['tid' => $tabellaId]);
            $ins = $pdo->prepare('INSERT INTO millesimi_personalizzati (tabella_id, unita_id, valore) VALUES (:tid, :uid, :val)');
            foreach ($unitaIds as $i => $uid) {
                $val = (float)($valori[$i] ?? 0);
                if ($val > 0) {
                    $ins->execute(['tid' => $tabellaId, 'uid' => (int)$uid, 'val' => $val]);
                }
            }
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            return false;
        }
    }

    public static function totaleMillesimiTabella(int $tabellaId): float
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT COALESCE(SUM(valore), 0) FROM millesimi_personalizzati WHERE tabella_id = :tid');
        $stmt->execute(['tid' => $tabellaId]);
        return (float)$stmt->fetchColumn();
    }

    private static function colonnaMillesimi(string $tipo): string
    {
        $map = [
            'proprieta' => 'millesimi_proprieta',
            'scale' => 'millesimi_scale',
            'ascensore' => 'millesimi_ascensore',
            'riscaldamento' => 'millesimi_riscaldamento',
            'personalizzato' => 'millesimi_proprieta',
        ];
        return $map[$tipo] ?? 'millesimi_proprieta';
    }
}
