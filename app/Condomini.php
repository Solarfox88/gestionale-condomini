<?php
require_once __DIR__ . '/../config/config.php';

/**
 * Restituisce l'elenco dei condomini visibili dall'utente.
 * @return array
 */
function get_condomini(): array
{
    global $pdo;
    $filter = tenant_condomini_filter();
    $sql = "SELECT c.* FROM condomini c WHERE 1=1" . $filter . " ORDER BY c.nome ASC";
    $stmt = $pdo->query($sql);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Recupera un singolo condominio per ID.
 * @param int $id
 * @return array|null
 */
function get_condominio(int $id): ?array
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM condomini WHERE id = :id");
    $stmt->execute(['id' => $id]);
    $condominio = $stmt->fetch(PDO::FETCH_ASSOC);
    return $condominio ?: null;
}

/**
 * Crea un nuovo condominio.
 * @param array $data
 * @return bool
 */
function create_condominio(array $data): bool
{
    global $pdo;
    // Tenant: assegna lo studio dell'utente corrente se membro di uno studio
    // (super_admin senza studio => NULL, condominio "globale").
    $studioId = $data['studio_id'] ?? current_studio_id();
    $stmt = $pdo->prepare("INSERT INTO condomini (studio_id, nome, codice_fiscale, indirizzo, comune, provincia, cap, iban, banca, email, pec, note, status, created_at, updated_at) VALUES (:studio_id, :nome, :codice_fiscale, :indirizzo, :comune, :provincia, :cap, :iban, :banca, :email, :pec, :note, :status, NOW(), NOW())");
    return $stmt->execute([
        'studio_id' => $studioId,
        'nome' => $data['nome'],
        'codice_fiscale' => $data['codice_fiscale'] ?? null,
        'indirizzo' => $data['indirizzo'] ?? null,
        'comune' => $data['comune'] ?? null,
        'provincia' => $data['provincia'] ?? null,
        'cap' => $data['cap'] ?? null,
        'iban' => $data['iban'] ?? null,
        'banca' => $data['banca'] ?? null,
        'email' => $data['email'] ?? null,
        'pec' => $data['pec'] ?? null,
        'note' => $data['note'] ?? null,
        'status' => $data['status'] ?? 'active'
    ]);
}

/**
 * Aggiorna un condominio esistente.
 * @param int $id
 * @param array $data
 * @return bool
 */
function update_condominio(int $id, array $data): bool
{
    global $pdo;
    // Tenant: COALESCE valorizza studio_id se NULL o se passato esplicitamente
    // in $data; non azzera mai uno studio_id esistente con valore NULL.
    $studioId = $data['studio_id'] ?? current_studio_id();
    $stmt = $pdo->prepare("UPDATE condomini SET studio_id = COALESCE(:studio_id, studio_id), nome = :nome, codice_fiscale = :codice_fiscale, indirizzo = :indirizzo, comune = :comune, provincia = :provincia, cap = :cap, iban = :iban, banca = :banca, email = :email, pec = :pec, note = :note, status = :status, updated_at = NOW() WHERE id = :id");
    return $stmt->execute([
        'id' => $id,
        'studio_id' => $studioId,
        'nome' => $data['nome'],
        'codice_fiscale' => $data['codice_fiscale'] ?? null,
        'indirizzo' => $data['indirizzo'] ?? null,
        'comune' => $data['comune'] ?? null,
        'provincia' => $data['provincia'] ?? null,
        'cap' => $data['cap'] ?? null,
        'iban' => $data['iban'] ?? null,
        'banca' => $data['banca'] ?? null,
        'email' => $data['email'] ?? null,
        'pec' => $data['pec'] ?? null,
        'note' => $data['note'] ?? null,
        'status' => $data['status'] ?? 'active'
    ]);
}

/**
 * Archivia un condominio (soft delete).
 *
 * NOTA: fino alla versione precedente questa funzione eseguiva un hard
 * DELETE che, per via delle FK ON DELETE CASCADE, distruggeva TUTTI i dati
 * collegati (unita', esercizi, rate, movimenti, documenti, ecc.). Poiche'
 * nessuna UI la invocava per una cancellazione deliberata, e' stata
 * convertita in soft-delete: imposta status='archived' (valore ENUM gia'
 * previsto dallo schema) senza rimuovere alcun dato. Il nome del metodo e'
 * mantenuto per compatibilita' con i chiamanti esistenti.
 *
 * @param int $id
 * @return bool
 */
function delete_condominio(int $id): bool
{
    global $pdo;
    // Soft delete: archiviazione reversibile dalla scheda condominio
    $stmt = $pdo->prepare("UPDATE condomini SET status = 'archived', updated_at = NOW() WHERE id = :id AND status <> 'archived'");
    return $stmt->execute(['id' => $id]);
}
