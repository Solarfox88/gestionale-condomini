<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/app/Auth.php';
require_once __DIR__ . '/app/Documenti.php';
require_once __DIR__ . '/app/Helpers.php';

// Verifica login
require_login();
$docId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$documento = get_documento($docId);
if (!$documento) {
    http_response_code(404);
    echo 'Documento non trovato';
    exit;
}

// Controllo tenant: admin con studio possono scaricare solo i propri condomini
if (is_admin()) {
    require_condominio_access((int)$documento['condominio_id']);
}

// Permesso: gli admin possono scaricare tutto; i condomini solo se autorizzati
// sul condominio DEL DOCUMENTO e in base alla visibilità:
//   pubblico/condominio -> ogni condomino approvato del condominio
//   unita               -> solo se la sua unita_id coincide con quella del documento
//   privato             -> solo admin
if (!is_admin()) {
    $userId = (int)$_SESSION['user']['id'];
    $docCondominioId = (int)$documento['condominio_id'];
    $docUnitaId = (int)($documento['unita_id'] ?? 0);
    $visibility = $documento['visibility'] ?? 'condominio';

    global $pdo;
    $deny = function () {
        http_response_code(403);
        echo 'Non hai i permessi per accedere a questo documento.';
        exit;
    };

    if ($visibility === 'privato') {
        $deny();
    }

    // Verifica accesso contro il condominio_id del documento specifico
    $stmt = $pdo->prepare("SELECT unita_id FROM condomini_users WHERE user_id = :uid AND condominio_id = :cid AND approved_at IS NOT NULL");
    $stmt->execute(['uid' => $userId, 'cid' => $docCondominioId]);
    $unitaIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (!$unitaIds) {
        $deny();
    }

    if ($visibility === 'unita') {
        // unita_id NULL in condomini_users => delega sull'intero condominio:
        // accesso anche ai documenti con visibilita 'unita'
        $delegaTotale = in_array(null, $unitaIds, true);
        if (!$delegaTotale && (!$docUnitaId || !in_array($docUnitaId, array_map('intval', $unitaIds), true))) {
            $deny();
        }
    }
    // 'pubblico' e 'condominio': qualunque condomino approvato del condominio
}

// Costruisce percorso file con containment check: il file deve stare
// sotto STORAGE_PATH/documents (nessuna path traversal via file_path)
$baseDir = realpath(STORAGE_PATH . '/documents');
$filePath = $baseDir !== false ? realpath($baseDir . '/' . $documento['file_path']) : false;
if ($filePath === false || strpos($filePath, $baseDir . DIRECTORY_SEPARATOR) !== 0 || !is_file($filePath)) {
    http_response_code(404);
    echo 'File non trovato';
    exit;
}
audit_log('download', 'documenti', $docId, $documento['titolo'] ?? '');
// Invia file
header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
// Sanitizza il nome file per l'header Content-Disposition
$downloadName = !empty($documento['original_name']) ? $documento['original_name'] : basename($documento['file_path']);
$downloadName = basename(str_replace(["\r", "\n", '"'], '', $downloadName));
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($filePath));
readfile($filePath);
exit;
