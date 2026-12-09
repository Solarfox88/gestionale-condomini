<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Helpers.php';
require_once __DIR__ . '/../app/Tickets.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {
    // Il condominio deve essere tra quelli approvati dell'utente
    global $pdo;
    $cid = (int)($_POST['condominio_id'] ?? 0);
    $stmtCk = $pdo->prepare("SELECT COUNT(*) FROM condomini_users WHERE user_id = :uid AND condominio_id = :cid AND approved_at IS NOT NULL");
    $stmtCk->execute(['uid' => (int)$_SESSION['user']['id'], 'cid' => $cid]);
    if (!(int)$stmtCk->fetchColumn()) {
        header('Location: dashboard.php?msg=errore');
        exit;
    }
    // Se indicata, l'unita deve appartenere al condominio selezionato
    $unitaId = (int)($_POST['unita_id'] ?? 0);
    if ($unitaId > 0) {
        $stmtU = $pdo->prepare("SELECT COUNT(*) FROM unita_immobiliari WHERE id = :uid AND condominio_id = :cid AND deleted_at IS NULL");
        $stmtU->execute(['uid' => $unitaId, 'cid' => $cid]);
        if (!(int)$stmtU->fetchColumn()) {
            header('Location: dashboard.php?msg=errore');
            exit;
        }
    }
    $id = Tickets::create($_POST, (int)$_SESSION['user']['id']);
    if ($id) {
        audit_log('create', 'ticket', (int)$id, 'condomino');
        header('Location: dashboard.php?msg=ticket_creato');
    } else {
        header('Location: dashboard.php?msg=errore');
    }
} else {
    header('Location: dashboard.php');
}
exit;
