<?php
require_once __DIR__ . '/../config/config.php';

class Assemblee
{
    public static function all(?int $condominioId = null): array
    {
        global $pdo;
        $tf = tenant_condomini_filter();
        $sql = 'SELECT a.*, c.nome AS condominio_nome FROM assemblee a JOIN condomini c ON c.id=a.condominio_id WHERE 1=1' . $tf;
        $params = [];
        if ($condominioId) {
            $sql .= ' AND a.condominio_id=:cid';
            $params['cid'] = $condominioId;
        }
        $sql .= ' ORDER BY a.data_seconda_convocazione DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function create(array $data)
    {
        global $pdo;
        $stmt = $pdo->prepare('INSERT INTO assemblee (condominio_id,titolo,data_prima_convocazione,data_seconda_convocazione,luogo,ordine_giorno,stato) VALUES (:condominio_id,:titolo,:data_prima,:data_seconda,:luogo,:ordine_giorno,:stato)');
        $ok = $stmt->execute([
            'condominio_id' => (int)$data['condominio_id'],
            'titolo' => trim($data['titolo']),
            'data_prima' => !empty($data['data_prima_convocazione']) ? $data['data_prima_convocazione'] : null,
            'data_seconda' => $data['data_seconda_convocazione'],
            'luogo' => trim($data['luogo'] ?? ''),
            'ordine_giorno' => trim($data['ordine_giorno']),
            'stato' => $data['stato'] ?? 'bozza'
        ]);
        return $ok ? $pdo->lastInsertId() : false;
    }

    public static function find(int $id): ?array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT a.*, c.nome AS condominio_nome FROM assemblee a JOIN condomini c ON c.id=a.condominio_id WHERE a.id=:id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function update(int $id, array $data): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('UPDATE assemblee SET titolo=:titolo, data_prima_convocazione=:data_prima, data_seconda_convocazione=:data_seconda, luogo=:luogo, ordine_giorno=:ordine_giorno, verbale=:verbale, stato=:stato, updated_at=NOW() WHERE id=:id');
        return $stmt->execute([
            'id' => $id,
            'titolo' => trim($data['titolo']),
            'data_prima' => !empty($data['data_prima_convocazione']) ? $data['data_prima_convocazione'] : null,
            'data_seconda' => $data['data_seconda_convocazione'],
            'luogo' => trim($data['luogo'] ?? ''),
            'ordine_giorno' => trim($data['ordine_giorno']),
            'verbale' => trim($data['verbale'] ?? ''),
            'stato' => $data['stato'] ?? 'bozza',
        ]);
    }

    public static function delete(int $id): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('DELETE FROM assemblee WHERE id=:id');
        return $stmt->execute(['id' => $id]);
    }

    public static function getPresenze(int $assembleaId): array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT ap.*, p.nome, p.cognome, p.ragione_sociale, d.nome AS delegante_nome, d.cognome AS delegante_cognome, u.scala, u.piano, u.interno, u.descrizione AS unita_descrizione FROM assemblee_presenze ap JOIN persone p ON p.id=ap.persona_id LEFT JOIN persone d ON d.id=ap.delegato_da LEFT JOIN unita_immobiliari u ON u.id=ap.unita_id WHERE ap.assemblea_id=:aid ORDER BY p.cognome, p.nome');
        $stmt->execute(['aid' => $assembleaId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Registra/aggiorna una presenza. Verifiche:
     * - persona e delegante devono essere associati al condominio
     *   dell'assemblea (via unita_persone), l'unita deve appartenere al
     *   condominio: niente ID estranei;
     * - se il delegante e' gia' presente in assemblea la delega viene
     *   rifiutata (doppio conteggio dei millesimi);
     * - i millesimi della delega sono la SOMMA dei millesimi_proprieta di
     *   tutte le unita del delegante nel condominio, non solo della prima.
     */
    public static function salvaPresenza(int $assembleaId, int $personaId, ?int $unitaId, bool $presente, ?int $delegatoDa, float $millesimi): bool
    {
        global $pdo;
        $stmtA = $pdo->prepare('SELECT condominio_id FROM assemblee WHERE id=:aid');
        $stmtA->execute(['aid' => $assembleaId]);
        $condominioId = (int)$stmtA->fetchColumn();
        if (!$condominioId) return false;

        // La persona presente/delegata deve essere associata al condominio.
        $stmtBel = $pdo->prepare("SELECT COUNT(*) FROM unita_persone up JOIN unita_immobiliari ui ON ui.id = up.unita_id WHERE up.persona_id = :pid AND ui.condominio_id = :cid AND ui.deleted_at IS NULL");
        $stmtBel->execute(['pid' => $personaId, 'cid' => $condominioId]);
        if ((int)$stmtBel->fetchColumn() === 0) return false;

        // L'unita indicata deve appartenere al condominio dell'assemblea.
        if ($unitaId) {
            $stmtU = $pdo->prepare('SELECT condominio_id FROM unita_immobiliari WHERE id = :uid AND deleted_at IS NULL');
            $stmtU->execute(['uid' => $unitaId]);
            if ((int)$stmtU->fetchColumn() !== $condominioId) return false;
        }

        if ($delegatoDa) {
            if ($delegatoDa === $personaId) return false;
            // Il delegante deve essere associato al condominio.
            $stmtBel->execute(['pid' => $delegatoDa, 'cid' => $condominioId]);
            if ((int)$stmtBel->fetchColumn() === 0) return false;
            // Blocco doppio conteggio: delegante gia' presente in assemblea.
            $stmtDup = $pdo->prepare('SELECT COUNT(*) FROM assemblee_presenze WHERE assemblea_id=:aid AND persona_id=:pid AND presente=1');
            $stmtDup->execute(['aid' => $assembleaId, 'pid' => $delegatoDa]);
            if ((int)$stmtDup->fetchColumn() > 0) return false;

            // Default: unita (prima) e millesimi (somma di TUTTE le unita
            // del delegante nel condominio).
            if (!$unitaId) {
                $stmtDU = $pdo->prepare("SELECT up.unita_id FROM unita_persone up JOIN unita_immobiliari ui ON ui.id = up.unita_id WHERE up.persona_id = :pid AND ui.condominio_id = :cid AND ui.deleted_at IS NULL LIMIT 1");
                $stmtDU->execute(['pid' => $delegatoDa, 'cid' => $condominioId]);
                $du = $stmtDU->fetchColumn();
                if ($du) $unitaId = (int)$du;
            }
            if ($millesimi <= 0) {
                $stmtSM = $pdo->prepare("SELECT COALESCE(SUM(ui.millesimi_proprieta),0) FROM unita_persone up JOIN unita_immobiliari ui ON ui.id = up.unita_id WHERE up.persona_id = :pid AND ui.condominio_id = :cid AND ui.deleted_at IS NULL AND up.ruolo IN ('proprietario','comproprietario')");
                $stmtSM->execute(['pid' => $delegatoDa, 'cid' => $condominioId]);
                $millesimi = (float)$stmtSM->fetchColumn();
            }
        } elseif ($millesimi <= 0 && $unitaId) {
            $stmtM = $pdo->prepare('SELECT millesimi_proprieta FROM unita_immobiliari WHERE id = :id');
            $stmtM->execute(['id' => $unitaId]);
            $millesimi = (float)$stmtM->fetchColumn();
        }

        $check = $pdo->prepare('SELECT id FROM assemblee_presenze WHERE assemblea_id=:aid AND persona_id=:pid');
        $check->execute(['aid' => $assembleaId, 'pid' => $personaId]);
        if ($check->fetch()) {
            $stmt = $pdo->prepare('UPDATE assemblee_presenze SET unita_id=:uid, presente=:presente, delegato_da=:del, millesimi_presenti=:mill WHERE assemblea_id=:aid AND persona_id=:pid');
        } else {
            $stmt = $pdo->prepare('INSERT INTO assemblee_presenze (assemblea_id,persona_id,unita_id,presente,delegato_da,millesimi_presenti) VALUES (:aid,:pid,:uid,:presente,:del,:mill)');
        }
        return $stmt->execute([
            'aid' => $assembleaId,
            'pid' => $personaId,
            'uid' => $unitaId,
            'presente' => $presente ? 1 : 0,
            'del' => $delegatoDa,
            'mill' => $millesimi,
        ]);
    }

    public static function totaleMillesimiPresenti(int $assembleaId): float
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT COALESCE(SUM(millesimi_presenti),0) FROM assemblee_presenze WHERE assemblea_id=:aid AND presente=1');
        $stmt->execute(['aid' => $assembleaId]);
        return (float)$stmt->fetchColumn();
    }

    public static function prossime(int $limit = 5): array
    {
        global $pdo;
        $stmt = $pdo->prepare("SELECT a.*, c.nome AS condominio_nome FROM assemblee a JOIN condomini c ON c.id=a.condominio_id WHERE a.data_seconda_convocazione >= CURDATE() AND a.stato IN ('bozza','convocata') ORDER BY a.data_seconda_convocazione ASC LIMIT " . (int)$limit);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
