<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/app/Auth.php';
require_once __DIR__ . '/app/Helpers.php';

// Se già loggato, reindirizza
if (is_logged_in()) {
    if (is_admin()) {
        header('Location: ' . url('/admin/dashboard.php'));
    } else {
        header('Location: ' . url('/area-condomino/dashboard.php'));
    }
    exit;
}

$errors = [];
$success = false;
$token = '';
$resetRow = null;

global $pdo;

// Recupera e valida il token (da GET o dal POST del form)
$rawToken = $_POST['token'] ?? $_GET['token'] ?? '';
if ($rawToken !== '') {
    try {
        $stmt = $pdo->prepare("SELECT * FROM password_resets WHERE token_hash = :hash AND used_at IS NULL AND expires_at > NOW()");
        $stmt->execute(['hash' => hash('sha256', $rawToken)]);
        $resetRow = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($resetRow) {
            $token = $rawToken;
        }
    } catch (PDOException $e) {
        // Tabella non ancora migrata
        $resetRow = null;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';
    if (!$resetRow) {
        $errors[] = 'Il link di reset non è valido o è scaduto.';
    }
    if (strlen($password) < 8) $errors[] = 'La password deve contenere almeno 8 caratteri.';
    if ($password !== $password_confirm) $errors[] = 'Le password non coincidono.';

    if (empty($errors) && $resetRow) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $upd = $pdo->prepare("UPDATE users SET password_hash = :hash, updated_at = NOW() WHERE email = :email");
        $upd->execute(['hash' => $hash, 'email' => $resetRow['email']]);
        // Invalida tutte le sessioni esistenti dell'utente (fail-safe se la
        // colonna session_version non e' ancora stata migrata)
        try {
            $pdo->prepare("UPDATE users SET session_version = session_version + 1 WHERE email = :email")
                ->execute(['email' => $resetRow['email']]);
        } catch (PDOException $e) {
        }
        $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE id = :id")
            ->execute(['id' => $resetRow['id']]);
        $uid = $pdo->prepare("SELECT id FROM users WHERE email = :email");
        $uid->execute(['email' => $resetRow['email']]);
        audit_log('password_reset', 'users', (int)$uid->fetchColumn(), 'Reset via email token');
        $success = true;
    }
}

include __DIR__ . '/includes/header.php';
?>
<h2>Reimposta password</h2>
<?php if ($success): ?>
    <div class="alert alert-success">Password aggiornata con successo.</div>
    <p><a href="<?php echo url('/login.php'); ?>" class="btn btn-primary">Vai al login</a></p>
<?php elseif (!$resetRow): ?>
    <div class="alert alert-danger">Il link di reset non è valido, è già stato utilizzato o è scaduto.</div>
    <p><a href="<?php echo url('/forgot-password.php'); ?>">Richiedi un nuovo link</a></p>
<?php else: ?>
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?php echo htmlspecialchars($err); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    <form method="post" novalidate>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
        <div class="mb-3">
            <label for="password" class="form-label">Nuova password (min 8 caratteri)</label>
            <input type="password" class="form-control" id="password" name="password" required minlength="8">
        </div>
        <div class="mb-3">
            <label for="password_confirm" class="form-label">Conferma nuova password</label>
            <input type="password" class="form-control" id="password_confirm" name="password_confirm" required minlength="8">
        </div>
        <button type="submit" class="btn btn-primary">Reimposta password</button>
    </form>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php';
