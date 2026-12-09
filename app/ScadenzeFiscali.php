<?php
require_once __DIR__ . '/../config/config.php';

class ScadenzeFiscali
{
    /**
     * Persiste lazy lo stato 'scaduta' sulle scadenze aperte e gia' scadute
     * (stesso meccanismo usato per lo stato 'scaduta' delle rate).
     */
    public static function aggiornaScadute(): void
    {
        global $pdo;
        $pdo->exec("UPDATE scadenze_fiscali SET stato='scaduta', updated_at=NOW() WHERE stato='aperta' AND data_scadenza < CURDATE()");
    }

    public static function all(array $filters = []): array
    {
        global $pdo;
        self::aggiornaScadute();
        $tf = tenant_condomini_filter();
        $sql = 'SELECT s.*, c.nome AS condominio_nome
            FROM scadenze_fiscali s
            LEFT JOIN condomini c ON c.id = s.condominio_id
            WHERE 1=1' . $tf;
        $params = [];
        if (!empty($filters['condominio_id'])) {
            $sql .= ' AND s.condominio_id = :cid';
            $params['cid'] = (int)$filters['condominio_id'];
        }
        if (!empty($filters['tipo'])) {
            $sql .= ' AND s.tipo = :tipo';
            $params['tipo'] = $filters['tipo'];
        }
        if (!empty($filters['stato'])) {
            $sql .= ' AND s.stato = :stato';
            $params['stato'] = $filters['stato'];
        }
        if (!empty($filters['anno'])) {
            $sql .= ' AND s.anno_riferimento = :anno';
            $params['anno'] = (int)$filters['anno'];
        }
        $sql .= ' ORDER BY s.data_scadenza ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function find(int $id): ?array
    {
        global $pdo;
        $tf = tenant_condomini_filter();
        $stmt = $pdo->prepare('SELECT s.*, c.nome AS condominio_nome FROM scadenze_fiscali s LEFT JOIN condomini c ON c.id = s.condominio_id WHERE s.id = :id' . $tf);
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function create(array $data): int
    {
        global $pdo;
        $stmt = $pdo->prepare('INSERT INTO scadenze_fiscali (condominio_id, tipo, descrizione, data_scadenza, stato, anno_riferimento, importo, note) VALUES (:cid, :tipo, :desc, :scad, :stato, :anno, :importo, :note)');
        $stmt->execute([
            'cid' => !empty($data['condominio_id']) ? (int)$data['condominio_id'] : null,
            'tipo' => $data['tipo'] ?? 'altro',
            'desc' => $data['descrizione'],
            'scad' => $data['data_scadenza'],
            'stato' => $data['stato'] ?? 'aperta',
            'anno' => !empty($data['anno_riferimento']) ? (int)$data['anno_riferimento'] : null,
            'importo' => !empty($data['importo']) ? (float)$data['importo'] : null,
            'note' => $data['note'] ?? null,
        ]);
        return (int)$pdo->lastInsertId();
    }

    public static function update(int $id, array $data): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('UPDATE scadenze_fiscali SET condominio_id=:cid, tipo=:tipo, descrizione=:desc, data_scadenza=:scad, stato=:stato, anno_riferimento=:anno, importo=:importo, note=:note, completata_at=:compl, updated_at=NOW() WHERE id=:id');
        return $stmt->execute([
            'id' => $id,
            'cid' => !empty($data['condominio_id']) ? (int)$data['condominio_id'] : null,
            'tipo' => $data['tipo'] ?? 'altro',
            'desc' => $data['descrizione'],
            'scad' => $data['data_scadenza'],
            'stato' => $data['stato'] ?? 'aperta',
            'anno' => !empty($data['anno_riferimento']) ? (int)$data['anno_riferimento'] : null,
            'importo' => !empty($data['importo']) ? (float)$data['importo'] : null,
            'note' => $data['note'] ?? null,
            'compl' => ($data['stato'] ?? '') === 'completata' ? date('Y-m-d H:i:s') : null,
        ]);
    }

    public static function delete(int $id): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('DELETE FROM scadenze_fiscali WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public static function prossime(int $limit = 10): array
    {
        global $pdo;
        self::aggiornaScadute();
        $tf = tenant_condomini_filter();
        $stmt = $pdo->query("SELECT s.*, c.nome AS condominio_nome
            FROM scadenze_fiscali s
            LEFT JOIN condomini c ON c.id = s.condominio_id
            WHERE s.stato = 'aperta' AND s.data_scadenza >= CURDATE()" . $tf . "
            ORDER BY s.data_scadenza ASC LIMIT " . (int)$limit);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function scadute(): array
    {
        global $pdo;
        self::aggiornaScadute();
        $tf = tenant_condomini_filter();
        $stmt = $pdo->query("SELECT s.*, c.nome AS condominio_nome
            FROM scadenze_fiscali s
            LEFT JOIN condomini c ON c.id = s.condominio_id
            WHERE s.stato = 'scaduta'" . $tf . "
            ORDER BY s.data_scadenza ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
