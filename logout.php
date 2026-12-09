<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/app/Auth.php';

// Il logout e' un'azione mutante: solo via POST con token CSRF.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
    header('Location: ' . url('/'));
    exit;
}

logout_user();
// Dopo il logout torniamo alla home
header('Location: ' . url('/'));
exit;
