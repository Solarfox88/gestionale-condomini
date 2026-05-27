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
            WHERE 1=1' . $tf;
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
        $stmt = $pdo->prepare('SELECT f.*, c.nome AS condominio_nome FROM f24_versamenti f JOIN condomini c ON c.id = f.condominio_id WHERE f.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function create(array $data): int
    {
        global $pdo;
        $stmt = $pdo->prepare('INSERT INTO f24_versamenti (condominio_id, periodo_riferimento, anno_riferimento, mese_riferimento, totale_ritenute, data_scadenza, stato, note) VALUES (:cid, :periodo, :anno, :mese, :totale, :scadenza, :stato, :note)');
        $stmt->execute([
            'cid' => (int)$data['condominio_id'],
            'periodo' => $data['anno_riferimento'] . '-' . str_pad($data['mese_riferimento'], 2, '0', STR_PAD_LEFT),
            'anno' => (int)$data['anno_riferimento'],
            'mese' => (int)$data['mese_riferimento'],
            'totale' => (float)($data['totale_ritenute'] ?? 0),
            'scadenza' => $data['data_scadenza'],
            'stato' => $data['stato'] ?? 'da_versare',
            'note' => $data['note'] ?? null,
        ]);
        return (int)$pdo->lastInsertId();
    }

    public static function update(int $id, array $data): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('UPDATE f24_versamenti SET data_versamento=:dv, stato=:stato, ricevuta_path=:ricevuta, note=:note, updated_at=NOW() WHERE id=:id');
        return $stmt->execute([
            'id' => $id,
            'dv' => $data['data_versamento'] ?: null,
            'stato' => $data['stato'] ?? 'da_versare',
            'ricevuta' => $data['ricevuta_path'] ?? null,
            'note' => $data['note'] ?? null,
        ]);
    }

    public static function ritenutePerId(int $f24Id): array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT r.*, p.cognome AS fornitore_cognome, p.nome AS fornitore_nome
            FROM f24_ritenute fr
            JOIN ritenute r ON r.id = fr.ritenuta_id
            JOIN persone p ON p.id = r.fornitore_id
            WHERE fr.f24_id = :fid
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

    public static function ricalcolaTotale(int $f24Id): void
    {
        global $pdo;
        $stmt = $pdo->prepare('UPDATE f24_versamenti SET totale_ritenute = (SELECT COALESCE(SUM(r.importo_ritenuta),0) FROM f24_ritenute fr JOIN ritenute r ON r.id = fr.ritenuta_id WHERE fr.f24_id = :fid), updated_at=NOW() WHERE id = :fid2');
        $stmt->execute(['fid' => $f24Id, 'fid2' => $f24Id]);
    }

    public static function delete(int $id): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('DELETE FROM f24_versamenti WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }
}
