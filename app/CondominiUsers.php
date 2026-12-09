<?php
require_once __DIR__ . '/../config/config.php';

/**
 * Restituisce il condominio associato all'utente (approvato) o null.
 * @param int $userId
 * @return array|null
 */
function get_user_condominio(int $userId): ?array
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT cu.*, c.nome AS condominio_nome FROM condomini_users cu JOIN condomini c ON cu.condominio_id = c.id WHERE cu.user_id = :uid AND cu.approved_at IS NOT NULL LIMIT 1");
    $stmt->execute(['uid' => $userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Restituisce tutte le associazioni utente<->condominio di un utente.
 * @param int $userId
 * @return array
 */
function get_user_associations(int $userId): array
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT cu.*, c.nome AS condominio_nome, ui.scala, ui.piano, ui.interno FROM condomini_users cu JOIN condomini c ON c.id = cu.condominio_id LEFT JOIN unita_immobiliari ui ON ui.id = cu.unita_id WHERE cu.user_id = :uid ORDER BY cu.created_at DESC");
    $stmt->execute(['uid' => $userId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Restituisce le richieste di associazione in attesa (approved_at NULL)
 * limitate ai condomini accessibili dal tenant corrente.
 * @return array
 */
function get_pending_associations(): array
{
    global $pdo;
    $tf = tenant_condomini_filter('c');
    $sql = "SELECT cu.*, u.name AS user_name, u.email AS user_email, u.status AS user_status, c.nome AS condominio_nome, ui.scala, ui.piano, ui.interno FROM condomini_users cu JOIN users u ON u.id = cu.user_id JOIN condomini c ON c.id = cu.condominio_id LEFT JOIN unita_immobiliari ui ON ui.id = cu.unita_id WHERE cu.approved_at IS NULL" . $tf . " ORDER BY cu.created_at ASC";
    $stmt = $pdo->query($sql);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Approva una richiesta di associazione: imposta approved_at/approved_by
 * e attiva l'account utente se ancora pending.
 * @param int $id ID riga condomini_users
 * @param int $approvedBy ID dell'utente approvante
 * @return bool
 */
function approve_user_association(int $id, int $approvedBy): bool
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM condomini_users WHERE id = :id AND approved_at IS NULL");
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || !can_access_condominio((int)$row['condominio_id'])) return false;
    $upd = $pdo->prepare("UPDATE condomini_users SET approved_at = NOW(), approved_by = :by WHERE id = :id");
    $ok = $upd->execute(['by' => $approvedBy, 'id' => $id]);
    if ($ok) {
        // l'approvazione dell'associazione attiva anche l'account, se pending
        $pdo->prepare("UPDATE users SET status = 'active', updated_at = NOW() WHERE id = :uid AND status = 'pending'")
            ->execute(['uid' => (int)$row['user_id']]);
        // cambio di status: invalida eventuali sessioni preesistenti
        // (fail-safe se la colonna session_version non e' stata migrata)
        try {
            $pdo->prepare("UPDATE users SET session_version = session_version + 1 WHERE id = :uid")
                ->execute(['uid' => (int)$row['user_id']]);
        } catch (PDOException $e) {
        }
    }
    return $ok;
}

/**
 * Respinge (elimina) una richiesta di associazione non ancora approvata.
 * @param int $id ID riga condomini_users
 * @return bool
 */
function reject_user_association(int $id): bool
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM condomini_users WHERE id = :id AND approved_at IS NULL");
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || !can_access_condominio((int)$row['condominio_id'])) return false;
    $del = $pdo->prepare("DELETE FROM condomini_users WHERE id = :id AND approved_at IS NULL");
    return $del->execute(['id' => $id]) && $del->rowCount() > 0;
}

/**
 * Crea un'associazione utente<->condominio direttamente approvata
 * (approved_at = NOW(), approved_by = utente corrente se non specificato).
 * @param array $data Chiavi: user_id, condominio_id, unita_id, relation_type, approved_by
 * @return bool
 */
function create_user_association(array $data): bool
{
    global $pdo;
    $userId = (int)($data['user_id'] ?? 0);
    $condominioId = (int)($data['condominio_id'] ?? 0);
    if ($userId <= 0 || $condominioId <= 0) return false;
    if (!can_access_condominio($condominioId)) return false;
    $unitaId = !empty($data['unita_id']) ? (int)$data['unita_id'] : null;
    if ($unitaId !== null) {
        $stmt = $pdo->prepare("SELECT condominio_id FROM unita_immobiliari WHERE id = :uid");
        $stmt->execute(['uid' => $unitaId]);
        if ((int)$stmt->fetchColumn() !== $condominioId) return false;
    }
    $approvedBy = (int)($data['approved_by'] ?? ($_SESSION['user']['id'] ?? 0)) ?: null;
    $relationType = $data['relation_type'] ?? 'proprietario';
    $stmt = $pdo->prepare("INSERT INTO condomini_users (user_id, condominio_id, unita_id, relation_type, approved_by, approved_at) VALUES (:uid, :cid, :unid, :rel, :by, NOW())");
    return $stmt->execute([
        'uid' => $userId,
        'cid' => $condominioId,
        'unid' => $unitaId,
        'rel' => $relationType,
        'by' => $approvedBy,
    ]);
}
