<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/app/Auth.php';

// Se già loggato, reindirizza
if (is_logged_in()) {
    if (is_admin()) {
        header('Location: ' . url('/admin/dashboard.php'));
    } else {
        header('Location: ' . url('/area-condomino/dashboard.php'));
    }
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (login_too_many_attempts($email, $ip)) {
        $error = 'Troppi tentativi di accesso falliti. Riprova tra 15 minuti.';
    } elseif (login_user($email, $password)) {
        // login ok: azzera il contatore dei tentativi falliti
        login_clear_attempts($email, $ip);
        if (is_admin()) {
            header('Location: ' . url('/admin/dashboard.php'));
        } else {
            header('Location: ' . url('/area-condomino/dashboard.php'));
        }
        exit;
    } else {
        login_record_failed_attempt($email, $ip);
        $error = 'Credenziali non valide o account non attivo.';
    }
}

include __DIR__ . '/includes/header.php';
?>
<h2>Login</h2>
<?php if ($error): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>
<form method="post" novalidate>
    <?php echo csrf_field(); ?>
    <div class="mb-3">
        <label for="email" class="form-label">Email</label>
        <input type="email" class="form-control" id="email" name="email" required>
    </div>
    <div class="mb-3">
        <label for="password" class="form-label">Password</label>
        <input type="password" class="form-control" id="password" name="password" required>
    </div>
    <button type="submit" class="btn btn-primary">Accedi</button>
</form>
<p class="mt-3"><a href="<?php echo url('/forgot-password.php'); ?>">Password dimenticata?</a></p>
<?php include __DIR__ . '/includes/footer.php';
