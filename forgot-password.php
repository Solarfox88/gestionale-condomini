<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/app/Auth.php';
require_once __DIR__ . '/app/Helpers.php';
require_once __DIR__ . '/app/EmailService.php';

// Se già loggato, reindirizza
if (is_logged_in()) {
    if (is_admin()) {
        header('Location: ' . url('/admin/dashboard.php'));
    } else {
        header('Location: ' . url('/area-condomino/dashboard.php'));
    }
    exit;
}

$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {
    $email = trim($_POST['email'] ?? '');
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        global $pdo;
        // Rate limit: max 5 richieste di reset/ora per coppia email+IP.
        // Riutilizza login_attempts con email prefissata 'reset:' (fail-open
        // se la tabella non e stata ancora migrata).
        $resetKey = 'reset:' . $email;
        $rateLimited = false;
        try {
            $stmtRL = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE email = :email AND ip_address = :ip AND attempted_at > (NOW() - INTERVAL 1 HOUR)");
            $stmtRL->execute(['email' => $resetKey, 'ip' => $ip]);
            $rateLimited = (int)$stmtRL->fetchColumn() >= 5;
            if (!$rateLimited) {
                $pdo->prepare("INSERT INTO login_attempts (email, ip_address, attempted_at) VALUES (:email, :ip, NOW())")
                    ->execute(['email' => $resetKey, 'ip' => $ip]);
            }
        } catch (PDOException $e) {
            error_log('forgot-password rate limit: ' . $e->getMessage());
            // 42S02 = tabella login_attempts non ancora migrata: fail-open.
            // Altri errori DB: fail-closed (richiesta limitata).
            $rateLimited = ($e->getCode() !== '42S02');
        }
        try {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email AND status = 'active'");
            $stmt->execute(['email' => $email]);
            $userId = $stmt->fetchColumn();
            if ($userId && !$rateLimited) {
                // Invalida eventuali token precedenti non utilizzati
                $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE email = :email AND used_at IS NULL")
                    ->execute(['email' => $email]);

                $token = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $token);
                $ins = $pdo->prepare("INSERT INTO password_resets (email, token_hash, expires_at, created_at) VALUES (:email, :hash, DATE_ADD(NOW(), INTERVAL 1 HOUR), NOW())");
                $ins->execute(['email' => $email, 'hash' => $tokenHash]);

                // Invio email solo se SMTP configurato e attivo
                $config = EmailService::getConfig();
                $smtpAttivo = !empty($config['smtp_attivo']) && $config['smtp_attivo'] !== '0';
                if ($smtpAttivo) {
                    // APP_URL (se configurato) evita host header poisoning;
                    // altrimenti fallback sull'host della richiesta corrente
                    if (defined('APP_URL') && APP_URL !== '') {
                        $baseUrl = rtrim(APP_URL, '/');
                    } else {
                        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                        // HTTP_HOST e' controllato dal client: whitelist per
                        // evitare host header poisoning nei link di reset
                        $host = $_SERVER['HTTP_HOST'] ?? '';
                        if (!preg_match('/^[a-z0-9]([a-z0-9.\-]*[a-z0-9])?(:\d{1,5})?$/i', $host)) {
                            error_log('forgot-password: HTTP_HOST non valido: ' . $host);
                            $host = 'localhost';
                        }
                        $baseUrl = $scheme . '://' . $host;
                    }
                    $resetLink = $baseUrl . url('/reset-password.php?token=' . $token);
                    $body = "Hai richiesto il reset della password per il Gestionale Condomini.\n\n"
                          . "Apri questo link entro 1 ora per impostare una nuova password:\n"
                          . $resetLink . "\n\n"
                          . "Se non hai richiesto tu il reset, ignora questa email.";
                    EmailService::send($email, 'Reset password - Gestionale Condomini', $body);
                } else {
                    audit_log('password_reset_email_skipped', 'users', (int)$userId, 'SMTP non attivo: email di reset non inviata');
                }
                audit_log('password_reset_request', 'users', (int)$userId);
            }
        } catch (PDOException $e) {
            // Tabella non ancora migrata: mostriamo comunque il messaggio generico
        }
    }
    // Messaggio generico anti-enumeration in ogni caso
    $sent = true;
}

include __DIR__ . '/includes/header.php';
?>
<h2>Recupero password</h2>
<?php if ($sent): ?>
    <div class="alert alert-info">Se l&apos;email esiste nel sistema riceverai le istruzioni per reimpostare la password.</div>
    <p><a href="<?php echo url('/login.php'); ?>">Torna al login</a></p>
<?php else: ?>
<form method="post" novalidate>
    <?php echo csrf_field(); ?>
    <div class="mb-3">
        <label for="email" class="form-label">Email</label>
        <input type="email" class="form-control" id="email" name="email" required>
    </div>
    <button type="submit" class="btn btn-primary">Invia istruzioni</button>
    <a href="<?php echo url('/login.php'); ?>" class="btn btn-link">Torna al login</a>
</form>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php';
