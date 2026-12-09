<?php
require_once __DIR__ . '/../config/config.php';

class Movimenti
{
    public static function all(array $filters = []): array
    {
        global $pdo;
        $sql = 'SELECT m.*, c.nome AS condominio_nome, e.nome AS esercizio_nome,
                cs.nome AS categoria_nome, p.cognome AS persona_cognome, p.nome AS persona_nome
                FROM movimenti m
                JOIN condomini c ON c.id=m.condominio_id
                JOIN esercizi e ON e.id=m.esercizio_id
                LEFT JOIN categorie_spesa cs ON cs.id=m.categoria_id
                LEFT JOIN persone p ON p.id=m.persona_id';
        $where = ['m.deleted_at IS NULL'];
        $tf = tenant_condomini_filter();
        if ($tf) { $where[] = '1=1' . $tf; }
        $params = [];
        if (!empty($filters['condominio_id'])) {
            $where[] = 'm.condominio_id=:cid';
            $params['cid'] = (int)$filters['condominio_id'];
        }
        if (!empty($filters['esercizio_id'])) {
            $where[] = 'm.esercizio_id=:eid';
            $params['eid'] = (int)$filters['esercizio_id'];
        }
        if (!empty($filters['tipo'])) {
            $where[] = 'm.tipo=:tipo';
            $params['tipo'] = $filters['tipo'];
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY m.data_movimento DESC, m.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function find(int $id): ?array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT m.*, c.nome AS condominio_nome, e.nome AS esercizio_nome FROM movimenti m JOIN condomini c ON c.id=m.condominio_id JOIN esercizi e ON e.id=m.esercizio_id WHERE m.id=:id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Verifica la coerenza dei riferimenti: l'esercizio deve appartenere al
     * condominio; unita (se presente) deve appartenere al condominio;
     * persona e categoria (se presenti) devono esistere e non essere
     * eliminate — persone e categorie sono entita globali dello studio, non
     * hanno condominio_id nello schema.
     */
    private static function riferimentiValidi(array $data): bool
    {
        global $pdo;
        $condominioId = (int)($data['condominio_id'] ?? 0);
        $chk = $pdo->prepare('SELECT COUNT(*) FROM esercizi WHERE id=:id AND condominio_id=:cid');
        $chk->execute(['id' => (int)($data['esercizio_id'] ?? 0), 'cid' => $condominioId]);
        if ((int)$chk->fetchColumn() === 0) return false;
        if (!empty($data['unita_id'])) {
            $chk = $pdo->prepare('SELECT COUNT(*) FROM unita_immobiliari WHERE id=:id AND condominio_id=:cid AND deleted_at IS NULL');
            $chk->execute(['id' => (int)$data['unita_id'], 'cid' => $condominioId]);
            if ((int)$chk->fetchColumn() === 0) return false;
        }
        if (!empty($data['persona_id'])) {
            $chk = $pdo->prepare('SELECT COUNT(*) FROM persone WHERE id=:id AND deleted_at IS NULL');
            $chk->execute(['id' => (int)$data['persona_id']]);
            if ((int)$chk->fetchColumn() === 0) return false;
        }
        if (!empty($data['categoria_id'])) {
            $chk = $pdo->prepare('SELECT COUNT(*) FROM categorie_spesa WHERE id=:id');
            $chk->execute(['id' => (int)$data['categoria_id']]);
            if ((int)$chk->fetchColumn() === 0) return false;
        }
        return true;
    }

    public static function create(array $data)
    {
        global $pdo;
        if ((float)($data['importo'] ?? 0) <= 0) return false;
        if (!in_array($data['tipo'] ?? '', ['entrata', 'uscita'], true)) return false;
        if (!self::riferimentiValidi($data)) return false;
        $stmt = $pdo->prepare('INSERT INTO movimenti (esercizio_id,condominio_id,unita_id,persona_id,categoria_id,tipo,descrizione,importo,data_movimento,metodo_pagamento,riferimento) VALUES (:esercizio_id,:condominio_id,:unita_id,:persona_id,:categoria_id,:tipo,:descrizione,:importo,:data_movimento,:metodo_pagamento,:riferimento)');
        $ok = $stmt->execute([
            'esercizio_id' => (int)$data['esercizio_id'],
            'condominio_id' => (int)$data['condominio_id'],
            'unita_id' => !empty($data['unita_id']) ? (int)$data['unita_id'] : null,
            'persona_id' => !empty($data['persona_id']) ? (int)$data['persona_id'] : null,
            'categoria_id' => !empty($data['categoria_id']) ? (int)$data['categoria_id'] : null,
            'tipo' => $data['tipo'],
            'descrizione' => trim((string)($data['descrizione'] ?? '')),
            'importo' => (float)$data['importo'],
            'data_movimento' => $data['data_movimento'],
            'metodo_pagamento' => trim((string)($data['metodo_pagamento'] ?? '')),
            'riferimento' => trim((string)($data['riferimento'] ?? ''))
        ]);
        return $ok ? $pdo->lastInsertId() : false;
    }

    public static function update(int $id, array $data): bool
    {
        global $pdo;
        if ((float)($data['importo'] ?? 0) <= 0) return false;
        if (!in_array($data['tipo'] ?? '', ['entrata', 'uscita'], true)) return false;
        if (!self::riferimentiValidi($data)) return false;
        $stmt = $pdo->prepare('UPDATE movimenti SET esercizio_id=:esercizio_id, condominio_id=:condominio_id, unita_id=:unita_id, persona_id=:persona_id, categoria_id=:categoria_id, tipo=:tipo, descrizione=:descrizione, importo=:importo, data_movimento=:data_movimento, metodo_pagamento=:metodo_pagamento, riferimento=:riferimento WHERE id=:id');
        return $stmt->execute([
            'id' => $id,
            'esercizio_id' => (int)$data['esercizio_id'],
            'condominio_id' => (int)$data['condominio_id'],
            'unita_id' => !empty($data['unita_id']) ? (int)$data['unita_id'] : null,
            'persona_id' => !empty($data['persona_id']) ? (int)$data['persona_id'] : null,
            'categoria_id' => !empty($data['categoria_id']) ? (int)$data['categoria_id'] : null,
            'tipo' => $data['tipo'],
            'descrizione' => trim((string)($data['descrizione'] ?? '')),
            'importo' => (float)$data['importo'],
            'data_movimento' => $data['data_movimento'],
            'metodo_pagamento' => trim((string)($data['metodo_pagamento'] ?? '')),
            'riferimento' => trim((string)($data['riferimento'] ?? ''))
        ]);
    }

    public static function delete(int $id): bool
    {
        global $pdo;
        // Il FK ON DELETE SET NULL non scatta sul soft-delete: scollega
        // esplicitamente le ritenute collegate al movimento.
        $pdo->prepare('UPDATE ritenute SET movimento_id=NULL WHERE movimento_id=:id')->execute(['id' => $id]);
        $stmt = $pdo->prepare('UPDATE movimenti SET deleted_at=NOW() WHERE id=:id AND deleted_at IS NULL');
        return $stmt->execute(['id' => $id]);
    }

    public static function restore(int $id): bool
    {
        global $pdo;
        $stmt = $pdo->prepare('UPDATE movimenti SET deleted_at=NULL WHERE id=:id');
        return $stmt->execute(['id' => $id]);
    }

    public static function saldoCondominio(int $condominioId): float
    {
        global $pdo;
        $stmt = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN tipo='entrata' THEN importo ELSE -importo END),0) AS saldo FROM movimenti WHERE condominio_id=:cid AND deleted_at IS NULL");
        $stmt->execute(['cid' => $condominioId]);
        return (float)$stmt->fetchColumn();
    }
}
