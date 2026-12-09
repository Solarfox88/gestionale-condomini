<?php
require_once __DIR__ . '/../config/config.php';

/**
 * Frammento SQL che limita gli utenti a quelli "visibili" dal tenant corrente:
 * membri di studio_users dello studio o associati (condomini_users) a
 * condomini dello studio. Super_admin e single-studio: nessun filtro.
 * @param string $alias Alias della tabella users nella query (default 'u').
 */
function tenant_users_filter(string $alias = 'u'): string
{
    if (is_super_admin()) return '';
    $sid = current_studio_id();
    if (!$sid) return '';
    $sid = (int)$sid;
    return " AND ({$alias}.id IN (SELECT su.user_id FROM studio_users su WHERE su.studio_id = {$sid})
              OR {$alias}.id IN (SELECT cu.user_id FROM condomini_users cu JOIN condomini cc ON cc.id = cu.condominio_id WHERE cc.studio_id = {$sid}))";
}

/**
 * Verifica se un utente e' raggiungibile dal tenant corrente.
 * super_admin -> sempre true; altrimenti l'utente deve essere membro di
 * studio_users dello studio corrente oppure associato (condomini_users)
 * a un condominio dello studio. Gli utenti senza alcun legame con il
 * tenant (inclusi gli admin legacy senza studio) non sono gestibili.
 */
function user_in_my_tenant(int $userId): bool
{
    if ($userId <= 0) return false;
    if (is_super_admin()) return true;
    $sid = current_studio_id();
    if (!$sid) return true; // single-studio: nessun confine tenant
    global $pdo;
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM studio_users WHERE studio_id = :sid AND user_id = :uid");
    $stmt->execute(['sid' => $sid, 'uid' => $userId]);
    if ((int)$stmt->fetchColumn() > 0) return true;
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM condomini_users cu JOIN condomini c ON c.id = cu.condominio_id WHERE c.studio_id = :sid AND cu.user_id = :uid");
    $stmt->execute(['sid' => $sid, 'uid' => $userId]);
    return (int)$stmt->fetchColumn() > 0;
}

/**
 * Restituisce l'elenco degli utenti.
 * Se specificato un ruolo, filtra per ruolo.
 * @param string|null $status
 * @return array
 */
function get_users(?string $status = null): array
{
    global $pdo;
    $tf = tenant_users_filter('u');
    if ($status) {
        $stmt = $pdo->prepare("SELECT u.* FROM users u WHERE u.status = :status" . $tf . " ORDER BY u.created_at DESC");
        $stmt->execute(['status' => $status]);
    } else {
        $stmt = $pdo->query("SELECT u.* FROM users u WHERE 1=1" . $tf . " ORDER BY u.created_at DESC");
    }
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Restituisce gli utenti in attesa di approvazione (status='pending')
 * con il numero di associazioni condominiali non ancora approvate.
 * @return array
 */
function get_pending_users(): array
{
    global $pdo;
    $tf = tenant_users_filter('u');
    $stmt = $pdo->query("SELECT u.*, (SELECT COUNT(*) FROM condomini_users cu WHERE cu.user_id = u.id AND cu.approved_at IS NULL) AS pending_associazioni FROM users u WHERE u.status = 'pending'" . $tf . " ORDER BY u.created_at DESC");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Aggiorna lo status e il ruolo di un utente.
 * Il ruolo 'admin' (super admin legacy) e' assegnabile solo da un super_admin.
 * @param int $id
 * @param string $role
 * @param string $status
 * @return bool
 */
function update_user_role_status(int $id, string $role, string $status): bool
{
    global $pdo;
    if (!in_array($role, ['admin', 'condomino', 'fornitore'], true)) return false;
    if (!in_array($status, ['pending', 'active', 'inactive'], true)) return false;
    if ($role === 'admin' && !is_super_admin()) return false;
    $stmt = $pdo->prepare("UPDATE users SET role = :role, status = :status, updated_at = NOW() WHERE id = :id");
    return $stmt->execute([
        'id' => $id,
        'role' => $role,
        'status' => $status,
    ]);
}
