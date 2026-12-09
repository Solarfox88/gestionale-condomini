<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/Helpers.php';

/**
 * Effettua il login dell'utente.
 * @param string $email
 * @param string $password
 * @return bool
 */
function login_user(string $email, string $password): bool
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :email AND status = 'active'");
    $stmt->execute(['email' => $email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user && password_verify($password, $user['password_hash'])) {
        // rigenera la sessione per prevenire fixation
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role'],
            // versione sessione per invalidazione globale (migrations/10):
            // se la colonna non esiste ancora, resta 0 e il check e' fail-safe
            'session_version' => (int)($user['session_version'] ?? 0),
        ];
        $_SESSION['last_activity'] = time();
        $upd = $pdo->prepare('UPDATE users SET last_login_at=NOW() WHERE id=:id');
        $upd->execute(['id' => $user['id']]);
        audit_log('login', 'users', (int)$user['id']);
        return true;
    }
    return false;
}

/**
 * Verifica se la coppia email+IP ha superato il numero massimo di
 * tentativi di login falliti nella finestra di lock (15 minuti).
 * @param string $email
 * @param string $ip
 * @return bool
 */
function login_too_many_attempts(string $email, string $ip): bool
{
    global $pdo;
    try {
        // Throttle per coppia email+IP: max 5 tentativi in 15 minuti
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE email = :email AND ip_address = :ip AND attempted_at > (NOW() - INTERVAL 15 MINUTE)");
        $stmt->execute(['email' => $email, 'ip' => $ip]);
        if ((int)$stmt->fetchColumn() >= 5) {
            return true;
        }
        // Throttle per-account (qualsiasi IP): max 10 tentativi in 15 minuti
        $stmtAcc = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE email = :email AND attempted_at > (NOW() - INTERVAL 15 MINUTE)");
        $stmtAcc->execute(['email' => $email]);
        return (int)$stmtAcc->fetchColumn() >= 10;
    } catch (PDOException $e) {
        error_log('login_too_many_attempts: ' . $e->getMessage());
        // 42S02 = tabella login_attempts non ancora migrata: fail-open.
        // Altri errori DB: fail-closed (blocca il login) per non disattivare
        // il throttle in caso di problemi al database.
        return $e->getCode() !== '42S02';
    }
}

/**
 * Registra un tentativo di login fallito per la coppia email+IP.
 */
function login_record_failed_attempt(string $email, string $ip): void
{
    global $pdo;
    try {
        $stmt = $pdo->prepare("INSERT INTO login_attempts (email, ip_address, attempted_at) VALUES (:email, :ip, NOW())");
        $stmt->execute(['email' => $email, 'ip' => $ip]);
        // Pulizia opportunistica dei tentativi piu vecchi di 24 ore
        $pdo->exec("DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 24 HOUR)");
    } catch (PDOException $e) {
        // Tabella non ancora migrata o errore DB: il tentativo non viene
        // tracciato (il check corrispondente e' fail-closed, vedi sopra)
        error_log('login_record_failed_attempt: ' . $e->getMessage());
    }
}

/**
 * Azzera i tentativi falliti per la coppia email+IP (dopo login riuscito).
 */
function login_clear_attempts(string $email, string $ip): void
{
    global $pdo;
    try {
        $stmt = $pdo->prepare("DELETE FROM login_attempts WHERE email = :email AND ip_address = :ip");
        $stmt->execute(['email' => $email, 'ip' => $ip]);
    } catch (PDOException $e) {
        // Tabella non ancora migrata
        error_log('login_clear_attempts: ' . $e->getMessage());
    }
}

/**
 * Registra un nuovo utente come condomino (status pending).
 * @param array $data
 * @return bool|string Ritorna l'ID dell'utente in caso di successo, false altrimenti.
 */
function register_user(array $data)
{
    global $pdo;
    $passwordHash = password_hash($data['password'], PASSWORD_DEFAULT);
    try {
        $stmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, phone, fiscal_code, role, status, created_at, updated_at) VALUES (:name, :email, :password_hash, :phone, :fiscal_code, :role, :status, NOW(), NOW())");
        $stmt->execute([
            'name' => $data['name'],
            'email' => $data['email'],
            'password_hash' => $passwordHash,
            'phone' => $data['phone'] ?? null,
            'fiscal_code' => $data['fiscal_code'] ?? null,
            'role' => 'condomino',
            'status' => 'pending'
        ]);
        return $pdo->lastInsertId();
    } catch (PDOException $e) {
        // In caso di email duplicata o altro errore, restituiamo false
        return false;
    }
}

/**
 * Verifica se l'utente è loggato.
 * @return bool
 */
function is_logged_in(): bool
{
    if (!isset($_SESSION['user'])) return false;

    // Idle timeout sliding: oltre 3600s di inattivita' la sessione scade
    $now = time();
    if (isset($_SESSION['last_activity']) && ($now - (int)$_SESSION['last_activity']) > 3600) {
        logout_user();
        return false;
    }
    $_SESSION['last_activity'] = $now;

    // Verifica (una sola volta per request) che l'utente sia ancora attivo e
    // che session_version non sia stato incrementato (invalidazione globale).
    // Fail-safe: se la colonna non esiste ancora si mantiene il comportamento
    // precedente (sessione valida).
    static $validated = null;
    if ($validated === null) {
        $validated = true;
        try {
            global $pdo;
            $stmt = $pdo->prepare("SELECT status, session_version FROM users WHERE id = :id");
            $stmt->execute(['id' => (int)$_SESSION['user']['id']]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row
                || $row['status'] !== 'active'
                || (int)$row['session_version'] !== (int)($_SESSION['user']['session_version'] ?? 0)) {
                logout_user();
                $validated = false;
            }
        } catch (PDOException $e) {
            // Colonna session_version non ancora migrata: comportamento precedente
        }
    }
    return $validated;
}

/**
 * Verifica se l'utente loggato ha il ruolo di amministratore.
 * Include: legacy admin, super_admin, admin_studio, e utenti con ruolo studio.
 * @return bool
 */
function is_admin(): bool
{
    if (!is_logged_in()) return false;
    if ($_SESSION['user']['role'] === 'admin') return true;
    // utenti con ruolo studio (collaboratore, contabile, tecnico, sola_lettura, etc.)
    if (current_studio_id() !== null) return true;
    return false;
}

/**
 * Effettua il logout dell'utente.
 */
function logout_user(): void
{
    // distrugge tutti i dati della sessione
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

/**
 * Protegge le pagine che richiedono autenticazione.  
 * Se l'utente non è loggato, viene reindirizzato al login.
 */
function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: ' . url('/login.php'));
        exit;
    }
}

/**
 * Protegge le pagine riservate agli amministratori.
 */
function require_admin(): void
{
    if (!is_admin()) {
        if (function_exists('http_error_page')) {
            http_error_page(403, 'Accesso negato.');
        }
        header('HTTP/1.1 403 Forbidden');
        echo 'Accesso negato';
        exit;
    }
}

/**
 * Cambia la password dell'utente.
 */
function change_password(int $userId, string $currentPassword, string $newPassword): bool
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id=:id');
    $stmt->execute(['id' => $userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || !password_verify($currentPassword, $row['password_hash'])) {
        return false;
    }
    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $upd = $pdo->prepare('UPDATE users SET password_hash=:hash, updated_at=NOW() WHERE id=:id');
    $upd->execute(['hash' => $hash, 'id' => $userId]);
    // Invalida le altre sessioni dell'utente (fail-safe se colonna assente);
    // la sessione corrente resta valida aggiornando la versione memorizzata.
    try {
        $pdo->prepare('UPDATE users SET session_version = session_version + 1 WHERE id=:id')
            ->execute(['id' => $userId]);
        if (isset($_SESSION['user']) && (int)$_SESSION['user']['id'] === $userId) {
            $_SESSION['user']['session_version'] = (int)($_SESSION['user']['session_version'] ?? 0) + 1;
        }
    } catch (PDOException $e) {
    }
    audit_log('change_password', 'users', $userId);
    return true;
}

/**
 * Restituisce un utente per ID.
 */
function get_user(int $id): ?array
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id=:id');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Aggiorna il profilo utente.
 */
function update_user_profile(int $id, array $data): bool
{
    global $pdo;
    $stmt = $pdo->prepare('UPDATE users SET name=:name, phone=:phone, fiscal_code=:fiscal_code, updated_at=NOW() WHERE id=:id');
    return $stmt->execute([
        'id' => $id,
        'name' => $data['name'],
        'phone' => $data['phone'] ?? null,
        'fiscal_code' => $data['fiscal_code'] ?? null,
    ]);
}
