<?php
require_once __DIR__ . '/../config/config.php';

/**
 * Restituisce i dati dell'utente corrente dalla sessione.
 */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Scrive una riga nell'audit_logs.
 */
function audit_log(string $action, ?string $entityType = null, ?int $entityId = null, ?string $details = null): void
{
    global $pdo;
    $userId = isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $stmt = $pdo->prepare('INSERT INTO audit_logs (user_id,action,entity_type,entity_id,ip_address,user_agent,details) VALUES (:uid,:action,:etype,:eid,:ip,:ua,:details)');
    $stmt->execute([
        'uid' => $userId,
        'action' => $action,
        'etype' => $entityType,
        'eid' => $entityId,
        'ip' => substr($ip, 0, 64),
        'ua' => $ua,
        'details' => $details,
    ]);
}

/**
 * Formatta un importo in euro.
 */
function format_euro(float $amount): string
{
    return number_format($amount, 2, ',', '.');
}

/**
 * Restituisce badge HTML per uno stato generico.
 */
function stato_badge(string $stato): string
{
    $map = [
        'active' => 'bg-success', 'inactive' => 'bg-secondary', 'archived' => 'bg-dark',
        'pending' => 'bg-warning text-dark',
        'bozza' => 'bg-secondary', 'aperto' => 'bg-success', 'chiuso' => 'bg-dark',
        'da_pagare' => 'bg-warning text-dark', 'parziale' => 'bg-info', 'pagata' => 'bg-success', 'scaduta' => 'bg-danger',
        'convocata' => 'bg-primary', 'svolta' => 'bg-success', 'annullata' => 'bg-dark',
        'calcolato' => 'bg-info', 'approvato' => 'bg-success', 'rate_generate' => 'bg-primary',
        'preso_in_carico' => 'bg-info', 'in_attesa' => 'bg-warning text-dark',
        'in_lavorazione' => 'bg-primary', 'risolto' => 'bg-success', 'respinto' => 'bg-dark',
    ];
    $cls = $map[$stato] ?? 'bg-secondary';
    $label = str_replace('_', ' ', $stato);
    return '<span class="badge ' . $cls . '">' . htmlspecialchars(ucfirst($label)) . '</span>';
}

/**
 * Scorciatoia per escape HTML.
 */
function h(?string $s): string
{
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Restituisce le categorie documenti previste.
 */
function categorie_documenti(): array
{
    return ['verbali','bilanci','preventivi','consuntivi','fatture','contratti','manutenzioni','assicurazioni','regolamento','comunicazioni','solleciti','altro'];
}

/**
 * Restituisce lo studio_id corrente dell'utente loggato, o null.
 * Se l'utente appartiene a piu studi, il contesto attivo e quello in
 * $_SESSION['studio_id'], selezionabile via GET ?studio_id=N
 * (validato contro studio_users). Fallback: il primo studio dell'utente.
 */
function current_studio_id(): ?int
{
    global $pdo;
    static $resolved = false;
    static $cached = null;
    if ($resolved) return $cached;
    $resolved = true;

    $uid = $_SESSION['user']['id'] ?? null;
    if (!$uid) { $cached = null; return null; }

    // Selezione esplicita via GET, validata su studio_users
    if (isset($_GET['studio_id']) && $_GET['studio_id'] !== '') {
        $sel = (int)$_GET['studio_id'];
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM studio_users WHERE user_id=:uid AND studio_id=:sid");
        $stmt->execute(['uid' => (int)$uid, 'sid' => $sel]);
        if ((int)$stmt->fetchColumn() > 0) {
            $_SESSION['studio_id'] = $sel;
        }
    }

    // Studio selezionato in sessione (se ancora valido per l'utente)
    if (!empty($_SESSION['studio_id'])) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM studio_users WHERE user_id=:uid AND studio_id=:sid");
        $stmt->execute(['uid' => (int)$uid, 'sid' => (int)$_SESSION['studio_id']]);
        if ((int)$stmt->fetchColumn() > 0) {
            $cached = (int)$_SESSION['studio_id'];
            return $cached;
        }
        unset($_SESSION['studio_id']);
    }

    $stmt = $pdo->prepare("SELECT studio_id FROM studio_users WHERE user_id=:uid ORDER BY studio_id LIMIT 1");
    $stmt->execute(['uid' => (int)$uid]);
    $sid = $stmt->fetchColumn();
    $cached = $sid ? (int)$sid : null;
    return $cached;
}

/**
 * Renderizza una tendina per cambiare lo studio di contesto corrente.
 * Mostrata solo se l'utente (non super_admin) appartiene a piu di uno studio.
 */
function render_studio_switcher(): void
{
    $uid = $_SESSION['user']['id'] ?? null;
    if (!$uid || is_super_admin()) return;
    require_once __DIR__ . '/Studi.php';
    $studi = Studi::getUserStudi((int)$uid);
    if (count($studi) < 2) return;
    $current = current_studio_id();
    $params = $_GET;
    unset($params['studio_id']);
    echo '<form method="get" class="d-flex align-items-center gap-2 mb-3">';
    foreach ($params as $k => $v) {
        if (is_array($v)) continue;
        echo '<input type="hidden" name="' . h((string)$k) . '" value="' . h((string)$v) . '">';
    }
    echo '<label class="form-label mb-0 small text-muted">Studio:</label>';
    echo '<select name="studio_id" class="form-select form-select-sm w-auto" onchange="this.form.submit()">';
    foreach ($studi as $s) {
        $sel = (int)$s['id'] === (int)$current ? ' selected' : '';
        echo '<option value="' . (int)$s['id'] . '"' . $sel . '>' . h($s['nome']) . '</option>';
    }
    echo '</select></form>';
}

/**
 * Verifica se l'utente corrente e un super_admin.
 * Il risultato e cacheato per-request (static): il ruolo non cambia
 * nel corso di una singola richiesta.
 */
function is_super_admin(): bool
{
    static $resolved = false;
    static $cached = false;
    if ($resolved) return $cached;
    $resolved = true;

    $uid = $_SESSION['user']['id'] ?? null;
    if (!$uid) { $cached = false; return false; }
    // Legacy admin without studio => super_admin
    if (($_SESSION['user']['role'] ?? '') === 'admin') {
        global $pdo;
        $stmt = $pdo->prepare("SELECT r.slug FROM studio_users su JOIN ruoli r ON r.id=su.ruolo_id WHERE su.user_id=:uid ORDER BY (r.slug='super_admin') DESC LIMIT 1");
        $stmt->execute(['uid' => (int)$uid]);
        $slug = $stmt->fetchColumn();
        $cached = ($slug === 'super_admin' || $slug === false);
        return $cached;
    }
    $cached = false;
    return false;
}

/**
 * Filtra condomini per tenant se l'utente non e super_admin.
 * @param string $alias Alias usato per la tabella condomini nella query (default 'c').
 * In single-studio (nessun record studio_users), non filtra nulla.
 */
function tenant_condomini_filter(string $alias = 'c'): string
{
    if (is_super_admin()) return '';
    $sid = current_studio_id();
    if ($sid) return " AND {$alias}.studio_id = " . (int)$sid;
    return '';
}

/**
 * Restituisce array di ID condomini visibili dall'utente.
 * null = nessun filtro (super_admin o single-studio).
 */
function get_tenant_condomini_ids(): ?array
{
    static $resolved = false;
    static $cached = null;
    if ($resolved) return $cached;
    $resolved = true;

    if (is_super_admin()) { $cached = null; return null; }
    $sid = current_studio_id();
    if (!$sid) { $cached = null; return null; } // single-studio mode
    global $pdo;
    $stmt = $pdo->prepare("SELECT id FROM condomini WHERE studio_id = :sid");
    $stmt->execute(['sid' => $sid]);
    $cached = $stmt->fetchAll(PDO::FETCH_COLUMN);
    return $cached;
}

/**
 * Verifica che un condominio_id sia accessibile dall'utente.
 * Restituisce true se l'utente puo accedere al condominio.
 */
function can_access_condominio(int $condominioId): bool
{
    $ids = get_tenant_condomini_ids();
    if ($ids === null) return true;
    return in_array($condominioId, $ids);
}

/**
 * Persone non ha condominio_id: una persona e' raggiungibile dal tenant
 * se e' collegata (unita_persone) a unita di condomini dello studio,
 * e' fornitore di ritenute dello studio, oppure non e' collegata ad
 * alcun condominio (orfana). super_admin/single-studio -> sempre true.
 */
function persona_accessible(int $personaId): bool
{
    if (is_super_admin()) return true;
    $ids = get_tenant_condomini_ids();
    if ($ids === null) return true;
    if (!$ids) return false;
    global $pdo;
    $in = implode(',', array_map('intval', $ids));
    $pid = (int)$personaId;
    if ((int)$pdo->query("SELECT COUNT(*) FROM unita_persone up JOIN unita_immobiliari ui ON ui.id = up.unita_id WHERE up.persona_id = $pid AND ui.condominio_id IN ($in)")->fetchColumn() > 0) return true;
    if ((int)$pdo->query("SELECT COUNT(*) FROM ritenute r WHERE r.fornitore_id = $pid AND r.condominio_id IN ($in)")->fetchColumn() > 0) return true;
    $anyLink = (int)$pdo->query("SELECT COUNT(*) FROM unita_persone up JOIN unita_immobiliari ui ON ui.id = up.unita_id WHERE up.persona_id = $pid")->fetchColumn();
    $anyRit = (int)$pdo->query("SELECT COUNT(*) FROM ritenute r WHERE r.fornitore_id = $pid")->fetchColumn();
    return $anyLink === 0 && $anyRit === 0;
}

/**
 * Blocca con 403 se il condominio non e accessibile.
 */
function require_condominio_access(int $condominioId): void
{
    if (!can_access_condominio($condominioId)) {
        http_error_page(403, 'Accesso negato a questo condominio.');
    }
}

/**
 * Renderizza una pagina di errore minimale e termina la richiesta.
 * Non include header.php perche potrebbe non essere ancora caricato.
 */
function http_error_page(int $status, string $message): void
{
    http_response_code($status);
    $title = $status === 403 ? 'Accesso negato' : 'Errore ' . $status;
    echo '<!DOCTYPE html><html lang="it"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . h($title) . '</title>'
        . '<style>'
        . 'body{font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:#f5f6f8;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;}'
        . '.err-box{background:#fff;border:1px solid #dee2e6;border-radius:8px;padding:32px 40px;max-width:460px;text-align:center;box-shadow:0 2px 8px rgba(0,0,0,.08);}'
        . '.err-box h1{font-size:22px;margin:0 0 12px;color:#842029;}'
        . '.err-box p{color:#555;margin:0 0 20px;}'
        . '.err-box a{display:inline-block;padding:8px 18px;background:#0d6efd;color:#fff;border-radius:5px;text-decoration:none;}'
        . '.err-box a:hover{background:#0b5ed7;}'
        . '</style></head><body>'
        . '<div class="err-box"><h1>' . h($title) . '</h1>'
        . '<p>' . h($message) . '</p>'
        . '<a href="javascript:history.back()">Torna indietro</a>'
        . '</div></body></html>';
    exit;
}

/**
 * Verifica se l'utente ha permesso su un modulo.
 */
function user_can(string $modulo, string $azione = 'lettura'): bool
{
    $uid = $_SESSION['user']['id'] ?? null;
    if (!$uid) return false;
    if (($_SESSION['user']['role'] ?? '') === 'admin') return true;
    require_once __DIR__ . '/Ruoli.php';
    return Ruoli::userHasPermission((int)$uid, $modulo, $azione);
}

/**
 * Blocca se l'utente non ha il permesso richiesto.
 */
function require_permission(string $modulo, string $azione = 'lettura'): void
{
    if (!user_can($modulo, $azione)) {
        http_error_page(403, 'Non hai i permessi per questa operazione.');
    }
}
