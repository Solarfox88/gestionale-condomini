<?php

class Comunicazioni
{
    public static function all(?int $condominioId = null, ?string $stato = null): array
    {
        global $pdo;
        $tf = tenant_condomini_filter('co');
        $sql = 'SELECT c.*, co.nome AS condominio_nome, u.name AS creato_da_nome
                FROM comunicazioni c
                JOIN condomini co ON co.id = c.condominio_id
                LEFT JOIN users u ON u.id = c.created_by
                WHERE 1=1' . $tf;
        $params = [];
        if ($condominioId) { $sql .= ' AND c.condominio_id = :cid'; $params['cid'] = $condominioId; }
        if ($stato) { $sql .= ' AND c.stato = :stato'; $params['stato'] = $stato; }
        $sql .= ' ORDER BY c.created_at DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function find(int $id): ?array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT c.*, co.nome AS condominio_nome, co.email AS condominio_email,
                               co.iban AS condominio_iban, u.name AS creato_da_nome,
                               a.titolo AS assemblea_titolo
                               FROM comunicazioni c
                               JOIN condomini co ON co.id = c.condominio_id
                               LEFT JOIN users u ON u.id = c.created_by
                               LEFT JOIN assemblee a ON a.id = c.assemblea_id
                               WHERE c.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function create(array $data): int
    {
        global $pdo;
        $stmt = $pdo->prepare('INSERT INTO comunicazioni (condominio_id, oggetto, corpo, tipo, destinatari_tipo, destinatari_filtro, stato, template_id, assemblea_id, created_by)
                               VALUES (:cid, :oggetto, :corpo, :tipo, :dest_tipo, :dest_filtro, :stato, :tid, :aid, :uid)');
        $stmt->execute([
            'cid' => (int)$data['condominio_id'],
            'oggetto' => trim($data['oggetto'] ?? ''),
            'corpo' => trim($data['corpo'] ?? ''),
            'tipo' => $data['tipo'] ?? 'comunicazione',
            'dest_tipo' => $data['destinatari_tipo'] ?? 'tutti',
            'dest_filtro' => !empty($data['destinatari_filtro']) ? trim($data['destinatari_filtro']) : null,
            'stato' => 'bozza',
            'tid' => !empty($data['template_id']) ? (int)$data['template_id'] : null,
            'aid' => self::validaAssembleaId($data, (int)$data['condominio_id']),
            'uid' => !empty($data['created_by']) ? (int)$data['created_by'] : null,
        ]);
        return (int)$pdo->lastInsertId();
    }

    public static function update(int $id, array $data): bool
    {
        global $pdo;
        $condominioId = (int)($data['condominio_id'] ?? 0);
        if (!$condominioId) {
            $st = $pdo->prepare('SELECT condominio_id FROM comunicazioni WHERE id=:id');
            $st->execute(['id' => $id]);
            $condominioId = (int)$st->fetchColumn();
        }
        $stmt = $pdo->prepare('UPDATE comunicazioni SET oggetto=:oggetto, corpo=:corpo, tipo=:tipo,
                               destinatari_tipo=:dest_tipo, destinatari_filtro=:dest_filtro, assemblea_id=:aid, updated_at=NOW()
                               WHERE id=:id AND stato="bozza"');
        return $stmt->execute([
            'id' => $id,
            'oggetto' => trim($data['oggetto'] ?? ''),
            'corpo' => trim($data['corpo'] ?? ''),
            'tipo' => $data['tipo'] ?? 'comunicazione',
            'dest_tipo' => $data['destinatari_tipo'] ?? 'tutti',
            'dest_filtro' => !empty($data['destinatari_filtro']) ? trim($data['destinatari_filtro']) : null,
            'aid' => self::validaAssembleaId($data, $condominioId),
        ]);
    }

    /**
     * Verifica che l'assemblea_id indicato esista e appartenga al condominio
     * della comunicazione; in caso contrario restituisce null.
     */
    private static function validaAssembleaId(array $data, int $condominioId): ?int
    {
        global $pdo;
        if (empty($data['assemblea_id'])) return null;
        $aid = (int)$data['assemblea_id'];
        $stmt = $pdo->prepare('SELECT condominio_id FROM assemblee WHERE id=:id');
        $stmt->execute(['id' => $aid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        if ($condominioId && (int)$row['condominio_id'] !== $condominioId) return null;
        return $aid;
    }

    public static function delete(int $id): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('DELETE FROM comunicazioni WHERE id=:id AND stato="bozza"');
        return $stmt->execute(['id' => $id]);
    }

    public static function archivia(int $id): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('UPDATE comunicazioni SET stato="archiviata", updated_at=NOW() WHERE id=:id');
        return $stmt->execute(['id' => $id]);
    }

    public static function getDestinatari(int $comId): array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT cd.*, p.nome AS p_nome, p.cognome AS p_cognome
                               FROM comunicazioni_destinatari cd
                               LEFT JOIN persone p ON p.id = cd.persona_id
                               WHERE cd.comunicazione_id = :cid ORDER BY cd.id');
        $stmt->execute(['cid' => $comId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function calcolaDestinatari(int $comId): int
    {
        global $pdo;
        $com = self::find($comId);
        if (!$com) return 0;

        $pdo->prepare('DELETE FROM comunicazioni_destinatari WHERE comunicazione_id=:cid')->execute(['cid' => $comId]);

        $sql = 'SELECT DISTINCT p.id, p.nome, p.cognome, p.email
                FROM unita_persone up
                JOIN persone p ON p.id = up.persona_id
                JOIN unita_immobiliari ui ON ui.id = up.unita_id
                WHERE ui.condominio_id = :cid AND p.deleted_at IS NULL AND ui.deleted_at IS NULL
                  AND (up.data_fine IS NULL OR up.data_fine >= CURDATE())';
        $params = ['cid' => $com['condominio_id']];

        if ($com['destinatari_tipo'] === 'scala' && $com['destinatari_filtro']) {
            $sql .= ' AND ui.scala = :scala';
            $params['scala'] = $com['destinatari_filtro'];
        } elseif ($com['destinatari_tipo'] === 'unita' && $com['destinatari_filtro']) {
            $sql .= ' AND ui.id = :uid';
            $params['uid'] = (int)$com['destinatari_filtro'];
        } elseif ($com['destinatari_tipo'] === 'persona' && $com['destinatari_filtro']) {
            $sql .= ' AND p.id = :pid';
            $params['pid'] = (int)$com['destinatari_filtro'];
        } elseif ($com['destinatari_tipo'] === 'morosi') {
            $sql .= ' AND EXISTS (
                        SELECT 1 FROM unita_persone up2
                        JOIN rate r ON r.unita_id = up2.unita_id
                        WHERE up2.persona_id = p.id AND r.condominio_id = :cid_m
                          AND r.deleted_at IS NULL
                          AND r.stato IN ("da_pagare","parziale","scaduta")
                          AND r.scadenza < CURDATE()
                          AND (up2.data_fine IS NULL OR up2.data_fine >= CURDATE())
                          AND (r.importo - COALESCE((SELECT SUM(pg.importo) FROM pagamenti pg WHERE pg.rata_id = r.id AND pg.deleted_at IS NULL),0)) > 0
                      )';
            $params['cid_m'] = $com['condominio_id'];
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $persone = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Transazione: DELETE + INSERT dei destinatari devono essere atomiche
        // (un fallimento a meta' lascerebbe una lista parziale)
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM comunicazioni_destinatari WHERE comunicazione_id=:cid')->execute(['cid' => $comId]);
            $count = 0;
            $ins = $pdo->prepare('INSERT INTO comunicazioni_destinatari (comunicazione_id, persona_id, email, nome, stato) VALUES (:cid, :pid, :email, :nome, "pending")');
            foreach ($persone as $p) {
                $ins->execute([
                    'cid' => $comId,
                    'pid' => $p['id'],
                    'email' => $p['email'] ?? '',
                    'nome' => trim(($p['cognome'] ?? '') . ' ' . ($p['nome'] ?? '')),
                ]);
                $count++;
            }
            $pdo->commit();
            return $count;
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('Comunicazioni::calcolaDestinatari fallita: ' . $e->getMessage());
            return 0;
        }
    }

    public static function invia(int $comId): array
    {
        global $pdo;
        require_once __DIR__ . '/EmailService.php';

        $com = self::find($comId);
        if (!$com) return ['ok' => 0, 'errori' => 0, 'msg' => 'Comunicazione non trovata'];

        // Claim atomico: solo una richiesta puo' marcare la bozza come
        // 'inviata'; un secondo invio concorrente (doppio submit, retry)
        // trova rowCount=0 e viene rifiutato.
        $claim = $pdo->prepare('UPDATE comunicazioni SET stato="inviata", updated_at=NOW() WHERE id=:id AND stato="bozza"');
        $claim->execute(['id' => $comId]);
        if ($claim->rowCount() === 0) {
            return ['ok' => 0, 'errori' => 0, 'msg' => 'Invio rifiutato: la comunicazione non e\' in stato bozza (gia\' inviata o archiviata).'];
        }

        $destinatari = self::getDestinatari($comId);
        if (empty($destinatari)) {
            $pdo->prepare('UPDATE comunicazioni SET stato="bozza", updated_at=NOW() WHERE id=:id')->execute(['id' => $comId]);
            return ['ok' => 0, 'errori' => 0, 'msg' => 'Nessun destinatario'];
        }

        // Assemblea collegata (opzionale) per le variabili convocazione/verbale
        $assemblea = null;
        if (!empty($com['assemblea_id'])) {
            $st = $pdo->prepare('SELECT * FROM assemblee WHERE id=:id AND condominio_id=:cid');
            $st->execute(['id' => (int)$com['assemblea_id'], 'cid' => (int)$com['condominio_id']]);
            $assemblea = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        // Le variabili di morosita' richiedono una query per destinatario:
        // le si calcola solo se oggetto/corpo le usano davvero (evita N+1)
        $usaRate = strpos($com['oggetto'], '{dettaglio_rate}') !== false
            || strpos($com['corpo'], '{dettaglio_rate}') !== false
            || strpos($com['oggetto'], '{totale_dovuto}') !== false
            || strpos($com['corpo'], '{totale_dovuto}') !== false;

        // Statement preparati una sola volta fuori dal loop
        $updInviato = $pdo->prepare('UPDATE comunicazioni_destinatari SET stato="inviato", inviato_at=NOW() WHERE id=:id');
        $updErrore  = $pdo->prepare('UPDATE comunicazioni_destinatari SET stato="errore", errore=:err WHERE id=:id');

        $ok = 0; $errori = 0;
        foreach ($destinatari as $d) {
            if (empty($d['email'])) {
                $updErrore->execute(['id' => $d['id'], 'err' => 'Email mancante']);
                EmailService::log($comId, $d['email'] ?? '', $com['oggetto'], 'errore', 'Email mancante');
                $errori++;
                continue;
            }

            $map = self::mappaVariabili($com, $d, $assemblea, $usaRate);
            $oggetto = strtr($com['oggetto'], $map);
            $map['{oggetto}'] = $oggetto;
            $corpo = strtr($com['corpo'], $map);

            // Placeholder residui non risolti: non inviare email con variabili
            // letterali ({xxx}) nel testo; marca il destinatario in errore.
            if (preg_match_all('/\{[a-z_]+\}/', $oggetto . "\n" . $corpo, $residui) && !empty($residui[0])) {
                $errResidui = 'Variabile non risolta: ' . implode(', ', array_unique($residui[0]));
                $updErrore->execute(['id' => $d['id'], 'err' => $errResidui]);
                EmailService::log($comId, $d['email'], $oggetto, 'errore', $errResidui);
                error_log("Comunicazioni::invia #$comId - $errResidui");
                $errori++;
                continue;
            }

            $result = EmailService::send($d['email'], $oggetto, $corpo);

            if ($result === true) {
                $updInviato->execute(['id' => $d['id']]);
                EmailService::log($comId, $d['email'], $oggetto, 'inviato');
                $ok++;
            } else {
                $updErrore->execute(['id' => $d['id'], 'err' => $result]);
                EmailService::log($comId, $d['email'], $oggetto, 'errore', $result);
                $errori++;
            }
        }

        // Stato 'inviata' solo se almeno un invio e' riuscito; con zero
        // successi la comunicazione torna 'bozza' (l'ENUM non prevede 'errore').
        if ($ok > 0) {
            $pdo->prepare('UPDATE comunicazioni SET stato="inviata", inviata_at=NOW(), updated_at=NOW() WHERE id=:id')->execute(['id' => $comId]);
            return ['ok' => $ok, 'errori' => $errori, 'msg' => "$ok inviati, $errori errori"];
        }
        $pdo->prepare('UPDATE comunicazioni SET stato="bozza", updated_at=NOW() WHERE id=:id')->execute(['id' => $comId]);
        return ['ok' => 0, 'errori' => $errori, 'msg' => "Nessun invio riuscito ($errori errori): la comunicazione resta in bozza."];
    }

    /**
     * Rate scoperte (stato da_pagare/parziale/scaduta con residuo > 0) delle
     * unita' dove la persona e' associata nel condominio indicato.
     */
    private static function rateScopertePersona(int $personaId, int $condominioId): array
    {
        global $pdo;
        $stmt = $pdo->prepare(
            'SELECT DISTINCT r.id, r.descrizione, r.importo, r.scadenza, r.stato,
                    ui.scala, ui.piano, ui.interno,
                    COALESCE((SELECT SUM(pg.importo) FROM pagamenti pg WHERE pg.rata_id = r.id AND pg.deleted_at IS NULL),0) AS pagato
             FROM unita_persone up
             JOIN unita_immobiliari ui ON ui.id = up.unita_id
             JOIN rate r ON r.unita_id = ui.id
             WHERE up.persona_id = :pid AND r.condominio_id = :cid
               AND r.deleted_at IS NULL AND ui.deleted_at IS NULL
               AND r.stato IN ("da_pagare","parziale","scaduta")
               AND (up.data_fine IS NULL OR up.data_fine >= CURDATE())
             ORDER BY r.scadenza ASC'
        );
        $stmt->execute(['pid' => $personaId, 'cid' => $condominioId]);
        $rate = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $residuo = (float)$r['importo'] - (float)$r['pagato'];
            if ($residuo <= 0) continue;
            $r['residuo'] = $residuo;
            $rate[] = $r;
        }
        return $rate;
    }

    /**
     * Costruisce la mappa placeholder => valore per un destinatario.
     * Le variabili senza dato vengono sostituite con '-' o stringa vuota,
     * mai lasciate letterali nel messaggio inviato.
     */
    private static function mappaVariabili(array $com, array $dest, ?array $assemblea, bool $usaRate = true): array
    {
        $personaId = !empty($dest['persona_id']) ? (int)$dest['persona_id'] : 0;
        $rate = ($usaRate && $personaId) ? self::rateScopertePersona($personaId, (int)$com['condominio_id']) : [];

        $totale = 0.0;
        $righe = [];
        foreach ($rate as $r) {
            $totale += (float)$r['residuo'];
            $unita = trim(($r['scala'] ?? '') . ' ' . ($r['piano'] ?? '') . ' ' . ($r['interno'] ?? ''));
            $righe[] = '- ' . $r['descrizione']
                . ($unita !== '' ? ' (' . $unita . ')' : '')
                . ', scadenza ' . date('d/m/Y', strtotime($r['scadenza']))
                . ': EUR ' . self::euro((float)$r['residuo']);
        }

        $nomeCondominio = $com['condominio_nome'] ?? '';
        $dataPrima = ($assemblea && !empty($assemblea['data_prima_convocazione']))
            ? date('d/m/Y H:i', strtotime($assemblea['data_prima_convocazione'])) : '-';
        $dataSeconda = ($assemblea && !empty($assemblea['data_seconda_convocazione'])
            && strtotime($assemblea['data_seconda_convocazione']))
            ? date('d/m/Y H:i', strtotime($assemblea['data_seconda_convocazione'])) : '-';

        return [
            '{nome_destinatario}' => $dest['nome'] ?? '',
            '{totale_dovuto}' => 'EUR ' . self::euro($totale),
            '{dettaglio_rate}' => $righe ? implode("\n", $righe) : '-',
            '{iban_condominio}' => !empty($com['condominio_iban']) ? $com['condominio_iban'] : '-',
            '{nome_condominio}' => $nomeCondominio,
            '{causale}' => trim('Rate condominiali ' . $nomeCondominio),
            '{data_prima}' => $dataPrima,
            '{data_seconda}' => $dataSeconda,
            '{luogo}' => ($assemblea && !empty($assemblea['luogo'])) ? $assemblea['luogo'] : '-',
            '{ordine_giorno}' => ($assemblea && !empty($assemblea['ordine_giorno'])) ? $assemblea['ordine_giorno'] : '-',
            '{data_assemblea}' => ($dataSeconda !== '-') ? $dataSeconda : $dataPrima,
            '{corpo_messaggio}' => '',
        ];
    }

    private static function euro(float $v): string
    {
        return function_exists('format_euro') ? format_euro($v) : number_format($v, 2, ',', '.');
    }

    public static function perCondomino(int $personaId): array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT c.oggetto, c.corpo, c.tipo, c.inviata_at, cd.stato AS dest_stato, cd.letto_at,
                               co.nome AS condominio_nome
                               FROM comunicazioni_destinatari cd
                               JOIN comunicazioni c ON c.id = cd.comunicazione_id
                               JOIN condomini co ON co.id = c.condominio_id
                               WHERE cd.persona_id = :pid AND c.stato = "inviata"
                               ORDER BY c.inviata_at DESC');
        $stmt->execute(['pid' => $personaId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Template methods
    public static function allTemplate(): array
    {
        global $pdo;
        return $pdo->query('SELECT * FROM template_comunicazioni ORDER BY tipo, nome')->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function findTemplate(int $id): ?array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT * FROM template_comunicazioni WHERE id=:id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function createTemplate(array $data): int
    {
        global $pdo;
        $stmt = $pdo->prepare('INSERT INTO template_comunicazioni (nome, oggetto, corpo, tipo) VALUES (:nome, :oggetto, :corpo, :tipo)');
        $stmt->execute([
            'nome' => trim($data['nome'] ?? ''),
            'oggetto' => trim($data['oggetto'] ?? ''),
            'corpo' => trim($data['corpo'] ?? ''),
            'tipo' => $data['tipo'] ?? 'generico',
        ]);
        return (int)$pdo->lastInsertId();
    }

    public static function updateTemplate(int $id, array $data): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('UPDATE template_comunicazioni SET nome=:nome, oggetto=:oggetto, corpo=:corpo, tipo=:tipo, updated_at=NOW() WHERE id=:id');
        return $stmt->execute([
            'id' => $id,
            'nome' => trim($data['nome'] ?? ''),
            'oggetto' => trim($data['oggetto'] ?? ''),
            'corpo' => trim($data['corpo'] ?? ''),
            'tipo' => $data['tipo'] ?? 'generico',
        ]);
    }

    public static function deleteTemplate(int $id): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('DELETE FROM template_comunicazioni WHERE id=:id');
        return $stmt->execute(['id' => $id]);
    }
}
