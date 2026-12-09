<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/Helpers.php';

function get_persone(): array
{
    global $pdo;
    $tenantIds = get_tenant_condomini_ids();
    if ($tenantIds !== null) {
        // Tenant: persone collegate a condomini dello studio, fornitori di
        // ritenute dello studio, oppure orfane (non collegate ad alcun
        // condominio; include i fornitori_fiscale appena creati, ancora
        // senza unita/ritenute). Stessa logica di admin/persone.php.
        $orphanCond = "NOT EXISTS (SELECT 1 FROM unita_persone up2 JOIN unita_immobiliari ui2 ON ui2.id = up2.unita_id WHERE up2.persona_id = p.id)
                       AND NOT EXISTS (SELECT 1 FROM ritenute r2 WHERE r2.fornitore_id = p.id)";
        if (count($tenantIds) > 0) {
            $placeholders = implode(',', array_fill(0, count($tenantIds), '?'));
            $stmt = $pdo->prepare("SELECT p.* FROM persone p
                WHERE p.deleted_at IS NULL AND (
                    EXISTS (SELECT 1 FROM unita_persone up JOIN unita_immobiliari u ON u.id = up.unita_id WHERE up.persona_id = p.id AND u.condominio_id IN ($placeholders))
                    OR EXISTS (SELECT 1 FROM ritenute r WHERE r.fornitore_id = p.id AND r.condominio_id IN ($placeholders))
                    OR ($orphanCond)
                ) ORDER BY p.cognome ASC, p.nome ASC");
            $stmt->execute(array_merge(array_values($tenantIds), array_values($tenantIds)));
        } else {
            // Studio senza condomini: restano raggiungibili solo le orfane
            $stmt = $pdo->query("SELECT p.* FROM persone p WHERE p.deleted_at IS NULL AND $orphanCond ORDER BY p.cognome ASC, p.nome ASC");
        }
    } else {
        $stmt = $pdo->query("SELECT * FROM persone WHERE deleted_at IS NULL ORDER BY cognome ASC, nome ASC");
    }
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function get_persona(int $id): ?array
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM persone WHERE id = :id");
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function create_persona(array $data): bool
{
    global $pdo;
    $stmt = $pdo->prepare("INSERT INTO persone (nome, cognome, ragione_sociale, tipo, codice_fiscale, partita_iva, email, pec, telefono, indirizzo, note, created_at, updated_at) VALUES (:nome, :cognome, :ragione_sociale, :tipo, :codice_fiscale, :partita_iva, :email, :pec, :telefono, :indirizzo, :note, NOW(), NOW())");
    return $stmt->execute([
        'nome' => $data['nome'],
        'cognome' => $data['cognome'],
        'ragione_sociale' => $data['ragione_sociale'] ?? null,
        'tipo' => $data['tipo'] ?? 'persona',
        'codice_fiscale' => $data['codice_fiscale'] ?? null,
        'partita_iva' => $data['partita_iva'] ?? null,
        'email' => $data['email'] ?? null,
        'pec' => $data['pec'] ?? null,
        'telefono' => $data['telefono'] ?? null,
        'indirizzo' => $data['indirizzo'] ?? null,
        'note' => $data['note'] ?? null,
    ]);
}

function update_persona(int $id, array $data): bool
{
    global $pdo;
    $stmt = $pdo->prepare("UPDATE persone SET nome = :nome, cognome = :cognome, ragione_sociale = :ragione_sociale, tipo = :tipo, codice_fiscale = :codice_fiscale, partita_iva = :partita_iva, email = :email, pec = :pec, telefono = :telefono, indirizzo = :indirizzo, note = :note, updated_at = NOW() WHERE id = :id");
    return $stmt->execute([
        'id' => $id,
        'nome' => $data['nome'],
        'cognome' => $data['cognome'],
        'ragione_sociale' => $data['ragione_sociale'] ?? null,
        'tipo' => $data['tipo'] ?? 'persona',
        'codice_fiscale' => $data['codice_fiscale'] ?? null,
        'partita_iva' => $data['partita_iva'] ?? null,
        'email' => $data['email'] ?? null,
        'pec' => $data['pec'] ?? null,
        'telefono' => $data['telefono'] ?? null,
        'indirizzo' => $data['indirizzo'] ?? null,
        'note' => $data['note'] ?? null,
    ]);
}

function delete_persona(int $id): bool
{
    global $pdo;
    $stmt = $pdo->prepare("UPDATE persone SET deleted_at=NOW() WHERE id = :id AND deleted_at IS NULL");
    return $stmt->execute(['id' => $id]);
}

function restore_persona(int $id): bool
{
    global $pdo;
    $stmt = $pdo->prepare("UPDATE persone SET deleted_at=NULL WHERE id = :id");
    return $stmt->execute(['id' => $id]);
}
