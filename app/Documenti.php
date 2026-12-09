<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/Studi.php';

/**
 * Restituisce l'elenco dei documenti per un dato condominio o per tutti.
 * @param int|null $condominioId
 * @return array
 */
function get_documenti(?int $condominioId = null, bool $includeDeleted = false): array
{
    global $pdo;
    $tf = tenant_condomini_filter();
    $del = $includeDeleted ? '' : ' AND d.deleted_at IS NULL';
    if ($condominioId) {
        $stmt = $pdo->prepare("SELECT d.*, c.nome AS condominio_nome FROM documenti d JOIN condomini c ON d.condominio_id = c.id WHERE d.condominio_id = :cid" . $del . $tf . " ORDER BY d.created_at DESC");
        $stmt->execute(['cid' => $condominioId]);
    } else {
        $stmt = $pdo->query("SELECT d.*, c.nome AS condominio_nome FROM documenti d JOIN condomini c ON d.condominio_id = c.id WHERE 1=1" . $del . $tf . " ORDER BY d.created_at DESC");
    }
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Carica un nuovo documento sul server e lo registra nel database.
 * @param array $file L'array $_FILES['file'] del documento
 * @param int $condominioId
 * @param string $titolo
 * @param string $categoria
 * @param int|null $unitaId
 * @param string $visibility
 * @param int $uploadedBy
 * @return bool|string Ritorna il file path salvato o false in caso di errore
 */
function upload_documento(array $file, int $condominioId, string $titolo, string $categoria, ?int $unitaId, string $visibility, int $uploadedBy)
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return false;
    }
    if ($file['size'] > UPLOAD_MAX_SIZE) {
        return false;
    }
    // Controllo quota storage dello studio (se il metodo e disponibile)
    if (!documento_storage_quota_ok($condominioId, (int)$file['size'])) {
        return false;
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if (!in_array($mime, UPLOAD_ALLOWED_MIME, true)) {
        return false;
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    // Estensioni coerenti con i MIME ammessi in UPLOAD_ALLOWED_MIME
    $allowedExt = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'csv'];
    // Estensioni eseguibili/pericolose: rifiutate a prescindere dal MIME rilevato
    $forbiddenExt = ['php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'phar', 'pht', 'htaccess', 'cgi', 'pl', 'asp', 'aspx', 'jsp', 'sh'];
    if (in_array($ext, $forbiddenExt, true) || !in_array($ext, $allowedExt, true)) {
        return false;
    }
    $uniqueName = uniqid('doc_', true) . '.' . $ext;
    $destDir = STORAGE_PATH . '/documents';
    if (!file_exists($destDir)) {
        mkdir($destDir, 0755, true);
    }
    $destPath = $destDir . '/' . $uniqueName;
    if (move_uploaded_file($file['tmp_name'], $destPath)) {
        global $pdo;
        $stmt = $pdo->prepare("INSERT INTO documenti (condominio_id, unita_id, titolo, categoria, descrizione, file_path, original_name, mime_type, visibility, uploaded_by, created_at) VALUES (:cid, :uid, :titolo, :categoria, :descrizione, :file_path, :original_name, :mime_type, :visibility, :uploaded_by, NOW())");
        $ok = $stmt->execute([
            'cid' => $condominioId,
            'uid' => $unitaId,
            'titolo' => $titolo,
            'categoria' => $categoria,
            'descrizione' => '',
            'file_path' => $uniqueName,
            'original_name' => $file['name'],
            'mime_type' => $mime,
            'visibility' => $visibility,
            'uploaded_by' => $uploadedBy,
        ]);
        if ($ok) {
            return $uniqueName;
        }
    }
    return false;
}

/**
 * Verifica il limite di storage dello studio proprietario del condominio.
 * Usa Studi::withinStorageLimit() se disponibile; in caso contrario (metodo
 * non ancora implementato o condominio senza studio) non blocca l'upload.
 * @param int $condominioId
 * @param int $bytes Dimensione in byte del file da caricare
 * @return bool true se il caricamento e consentito
 */
function documento_storage_quota_ok(int $condominioId, int $bytes): bool
{
    if (!method_exists('Studi', 'withinStorageLimit')) {
        return true;
    }
    global $pdo;
    $stmt = $pdo->prepare("SELECT studio_id FROM condomini WHERE id = :cid");
    $stmt->execute(['cid' => $condominioId]);
    $studioId = $stmt->fetchColumn();
    if (!$studioId) {
        return true;
    }
    return (bool)Studi::withinStorageLimit((int)$studioId, $bytes);
}

/**
 * Recupera un documento per ID.
 * @param int $id
 * @return array|null
 */
function get_documento(int $id): ?array
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT d.*, c.nome AS condominio_nome FROM documenti d JOIN condomini c ON d.condominio_id = c.id WHERE d.id = :id AND d.deleted_at IS NULL");
    $stmt->execute(['id' => $id]);
    $doc = $stmt->fetch(PDO::FETCH_ASSOC);
    return $doc ?: null;
}

/**
 * Aggiorna i metadati di un documento (titolo, categoria, visibilità, unità).
 * @param int $id
 * @param array $data Chiavi: titolo, categoria, visibility, unita_id
 * @return bool
 */
function update_documento(int $id, array $data): bool
{
    global $pdo;
    $stmt = $pdo->prepare("UPDATE documenti SET titolo = :titolo, categoria = :categoria, visibility = :visibility, unita_id = :unita_id WHERE id = :id");
    return $stmt->execute([
        'titolo' => $data['titolo'],
        'categoria' => $data['categoria'],
        'visibility' => $data['visibility'],
        'unita_id' => $data['unita_id'] ?? null,
        'id' => $id,
    ]);
}

/**
 * Soft delete di un documento (imposta deleted_at).
 */
function delete_documento(int $id): bool
{
    global $pdo;
    $stmt = $pdo->prepare("UPDATE documenti SET deleted_at = NOW() WHERE id = :id AND deleted_at IS NULL");
    return $stmt->execute(['id' => $id]);
}

/**
 * Ripristina un documento precedentemente eliminato (soft delete).
 */
function restore_documento(int $id): bool
{
    global $pdo;
    $stmt = $pdo->prepare("UPDATE documenti SET deleted_at = NULL WHERE id = :id AND deleted_at IS NOT NULL");
    return $stmt->execute(['id' => $id]);
}
