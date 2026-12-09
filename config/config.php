<?php
// Configurazione principale del progetto.
// Impostare qui i parametri di connessione al database.

// --------------- Error handling ---------------
// Produzione: nessun errore a video, tutto nel log PHP.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Host del database (di solito localhost su servizi di hosting condiviso)
$host = 'localhost';
// Nome del database
$dbname = 'condomini_db';
// Utente del database
$user = 'db_user';
// Password del database
$password = 'db_password';

// --------------- Base URL ---------------
// Impostare se il gestionale è installato in una sottocartella.
// Es: '/gestionale' se raggiungibile da example.com/gestionale
// Lasciare vuoto '' se installato nella root del dominio.
if (!defined('BASE_URL')) {
    define('BASE_URL', '');
}

// --------------- App URL ---------------
// URL pubblico base del gestionale (scheme + host, senza slash finale).
// Se impostato viene usato per i link inviati via email (es. reset password)
// al posto di $_SERVER['HTTP_HOST'], evitando host header poisoning.
// Esempio: define('APP_URL', 'https://condomini.example.com');
// Lasciare vuoto '' per usare l'host della richiesta corrente (validato con
// whitelist in forgot-password.php). FORTEMENTE RACCOMANDATO in produzione:
// il fallback su HTTP_HOST resta un punto debole se il web server non
// restringe gli Host accettati.
if (!defined('APP_URL')) {
    define('APP_URL', '');
}

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die('Impossibile connettersi al database. Verifica la configurazione.');
}

// Avvia la sessione se non già avviata
if (session_status() == PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    // GC sessione: file di sessione oltre 1 ora considerati scaduti
    ini_set('session.gc_maxlifetime', '3600');
    // Cookie di sessione solo su HTTPS quando la connessione e cifrata
    // (incluso il caso reverse proxy che termina TLS: X-Forwarded-Proto)
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443)
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    ini_set('session.cookie_secure', $isHttps ? '1' : '0');
    session_start();
}

// --------------- Security headers ---------------
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// Definizione del percorso per la directory storage
define('STORAGE_PATH', __DIR__ . '/../storage');

// --------------- CSRF helpers ---------------
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token()) . '">';
}

function csrf_verify(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return hash_equals(csrf_token(), $token);
}

// --------------- Upload validation ---------------
define('UPLOAD_MAX_SIZE', 10 * 1024 * 1024); // 10 MB
define('UPLOAD_ALLOWED_MIME', [
    'application/pdf',
    'image/jpeg',
    'image/png',
    'image/gif',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'text/plain',
    'text/csv',
]);

// --------------- URL helper ---------------
function url(string $path = ''): string
{
    return BASE_URL . $path;
}
