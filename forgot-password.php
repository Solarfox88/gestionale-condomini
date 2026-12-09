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
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        global $pdo;
        try {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email AND status = 'active'");
            $stmt->execute(['email' => $email]);
            $userId = $stmt->fetchColumn();
            if ($userId) {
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
                    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                    $resetLink = $scheme . '://' . $host . url('/reset-password.php?token=' . $token);
                    $body = "Hai richiesto il reset della password per il Gestionale Condomini.\n\n"
                          . "Apri questo link entro 1 ora per impostare una nuova password:\n"
                          . $resetLink . "\n\n"
                          . "Se non hai richiesto tu il reset, ignora questa email.";
                    EmailService::send($email, 'Reset password - Gestionale Condomini', $body);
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
