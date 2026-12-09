<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Users.php';
require_once __DIR__ . '/../app/Helpers.php';
require_once __DIR__ . '/../app/Condomini.php';
require_once __DIR__ . '/../app/CondominiUsers.php';
require_once __DIR__ . '/../app/UnitaImmobiliari.php';
require_once __DIR__ . '/../app/Studi.php';
require_once __DIR__ . '/../app/Ruoli.php';
require_login();
require_admin();
require_permission('amministrazione', 'lettura');

global $pdo;
$msg = '';
$currentUid = (int)($_SESSION['user']['id'] ?? 0);
$currentStudioId = current_studio_id();

// Cambi di status/ruolo invalidano le sessioni esistenti dell'utente
// (fail-safe se la colonna session_version non e' stata migrata).
$bumpSessionVersion = function (int $uid) use ($pdo): void {
    try {
        $pdo->prepare("UPDATE users SET session_version = session_version + 1 WHERE id = :id")
            ->execute(['id' => $uid]);
    } catch (PDOException $e) {
    }
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {
    require_permission('amministrazione', 'scrittura');
    $azione = $_POST['azione'] ?? 'aggiorna_utente';

    if ($azione === 'aggiorna_utente') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $role = $_POST['role'] ?? 'condomino';
        $status = $_POST['status'] ?? 'pending';
        if ($userId > 0) {
            if (!user_in_my_tenant($userId)) {
                $msg = 'Utente non accessibile per il tuo studio.';
            } elseif (update_user_role_status($userId, $role, $status)) {
                $bumpSessionVersion($userId);
                audit_log('update', 'users', $userId, 'role=' . $role . ' status=' . $status);
                $msg = 'Utente aggiornato con successo.';
            } else {
                $msg = 'Errore nell\'aggiornamento dell\'utente.';
            }
        }
    } elseif ($azione === 'approva_utente') {
        $userId = (int)($_POST['user_id'] ?? 0);
        if ($userId > 0) {
            if (!user_in_my_tenant($userId)) {
                $msg = 'Utente non accessibile per il tuo studio.';
            } else {
            $stmt = $pdo->prepare("UPDATE users SET status='active', updated_at=NOW() WHERE id=:id AND status='pending'");
            if ($stmt->execute(['id' => $userId])) {
                $bumpSessionVersion($userId);
                audit_log('approve', 'users', $userId, 'status=active');
                $msg = 'Utente approvato e attivato.';
            } else {
                $msg = 'Errore nell\'approvazione dell\'utente.';
            }
            }
        }
    } elseif ($azione === 'respingi_utente') {
        $userId = (int)($_POST['user_id'] ?? 0);
        if ($userId > 0) {
            if (!user_in_my_tenant($userId)) {
                $msg = 'Utente non accessibile per il tuo studio.';
            } else {
            $stmt = $pdo->prepare("UPDATE users SET status='inactive', updated_at=NOW() WHERE id=:id AND status='pending'");
            if ($stmt->execute(['id' => $userId])) {
                $bumpSessionVersion($userId);
                audit_log('reject', 'users', $userId, 'status=inactive');
                $msg = 'Richiesta utente respinta.';
            } else {
                $msg = 'Errore nel respingimento dell\'utente.';
            }
            }
        }
    } elseif ($azione === 'approva_associazione') {
        $assocId = (int)($_POST['associazione_id'] ?? 0);
        if ($assocId > 0 && approve_user_association($assocId, $currentUid)) {
            audit_log('approve', 'condomini_users', $assocId);
            $msg = 'Associazione approvata.';
        } else {
            $msg = 'Errore nell\'approvazione dell\'associazione.';
        }
    } elseif ($azione === 'respingi_associazione') {
        $assocId = (int)($_POST['associazione_id'] ?? 0);
        if ($assocId > 0 && reject_user_association($assocId)) {
            audit_log('reject', 'condomini_users', $assocId);
            $msg = 'Associazione respinta.';
        } else {
            $msg = 'Errore nel respingimento dell\'associazione.';
        }
    } elseif ($azione === 'associa_condominio') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $condominioId = (int)($_POST['condominio_id'] ?? 0);
        if ($userId > 0 && !user_in_my_tenant($userId)) {
            $msg = 'Utente non accessibile per il tuo studio.';
        } elseif ($userId > 0 && $condominioId > 0) {
            $ok = create_user_association([
                'user_id' => $userId,
                'condominio_id' => $condominioId,
                'unita_id' => (int)($_POST['unita_id'] ?? 0) ?: null,
                'relation_type' => $_POST['relation_type'] ?? 'proprietario',
                'approved_by' => $currentUid,
            ]);
            if ($ok) {
                audit_log('create', 'condomini_users', null, 'user=' . $userId . ' cond=' . $condominioId);
                $msg = 'Utente associato al condominio (approvato).';
            } else {
                $msg = 'Errore: condominio non accessibile o unita non valida.';
            }
        } else {
            $msg = 'Selezionare utente e condominio.';
        }
    } elseif ($azione === 'aggiorna_ruolo_studio') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $ruoloId = (int)($_POST['ruolo_id'] ?? 0);
        if (!user_in_my_tenant($userId)) {
            $msg = 'Utente non accessibile per il tuo studio.';
        } elseif ($ruoloId > 0 && ($r = Ruoli::find($ruoloId)) && ($r['slug'] ?? '') === 'super_admin' && !is_super_admin()) {
            $msg = 'Il ruolo super admin non e assegnabile.';
        } elseif ($currentStudioId && $userId > 0 && $ruoloId > 0) {
            if (Studi::updateUserRole($currentStudioId, $userId, $ruoloId)) {
                $bumpSessionVersion($userId);
                audit_log('update', 'studio_users', $currentStudioId, 'user_id=' . $userId . ' ruolo_id=' . $ruoloId);
                $msg = 'Ruolo studio aggiornato.';
            } else {
                $msg = 'Errore nell\'aggiornamento del ruolo.';
            }
        } else {
            $msg = 'Nessuno studio corrente selezionato.';
        }
    } elseif ($azione === 'aggiungi_a_studio') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $ruoloId = (int)($_POST['ruolo_id'] ?? 0);
        if (!user_in_my_tenant($userId)) {
            $msg = 'Utente non accessibile per il tuo studio.';
        } elseif ($ruoloId > 0 && ($r = Ruoli::find($ruoloId)) && ($r['slug'] ?? '') === 'super_admin' && !is_super_admin()) {
            $msg = 'Il ruolo super admin non e assegnabile.';
        } elseif ($currentStudioId && $userId > 0) {
            if (Studi::addUser($currentStudioId, $userId, $ruoloId ?: null)) {
                audit_log('create', 'studio_users', $currentStudioId, 'user_id=' . $userId);
                $msg = 'Utente aggiunto allo studio corrente.';
            } else {
                $msg = 'Errore nell\'aggiunta dell\'utente allo studio.';
            }
        } else {
            $msg = 'Nessuno studio corrente selezionato.';
        }
    }
}

$statusFilter = $_GET['status'] ?? null;
$users = get_users($statusFilter);
$allUsers = $statusFilter ? get_users() : $users;
$pendingUsers = get_pending_users();
$pendingAssociazioni = get_pending_associations();
$condomini = get_condomini();
$unitaList = get_unita();
$relationTypes = ['proprietario','comproprietario','inquilino','usufruttuario','delegato','altro'];
$ruoli = Ruoli::all();
if (!is_super_admin()) {
    $ruoli = array_values(array_filter($ruoli, fn($r) => ($r['slug'] ?? '') !== 'super_admin'));
}
$studioMembers = $currentStudioId ? Studi::getUsers($currentStudioId) : [];
$canWrite = user_can('amministrazione', 'scrittura');

include __DIR__ . '/../includes/header.php';
?>
<h2>Gestione Utenti</h2>
<?php render_studio_switcher(); ?>
<?php if ($msg): ?>
    <div class="alert alert-info"><?php echo htmlspecialchars($msg); ?></div>
<?php endif; ?>

<?php if ($pendingUsers || $pendingAssociazioni): ?>
<div class="card mb-4 border-warning">
    <div class="card-header bg-warning text-dark"><strong>Richieste in attesa di approvazione</strong></div>
    <div class="card-body">
        <?php if ($pendingUsers): ?>
        <h6>Utenti registrati in attesa</h6>
        <table class="table table-sm table-striped">
            <thead><tr><th>Nome</th><th>Email</th><th>Registrato il</th><th>Azioni</th></tr></thead>
            <tbody>
            <?php foreach ($pendingUsers as $pu): ?>
            <tr>
                <td><?php echo h($pu['name']); ?></td>
                <td><?php echo h($pu['email']); ?></td>
                <td><?php echo h($pu['created_at']); ?></td>
                <td>
                    <?php if ($canWrite): ?>
                    <form method="post" class="d-inline">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="azione" value="approva_utente">
                        <input type="hidden" name="user_id" value="<?php echo (int)$pu['id']; ?>">
                        <button class="btn btn-sm btn-success">Approva</button>
                    </form>
                    <form method="post" class="d-inline">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="azione" value="respingi_utente">
                        <input type="hidden" name="user_id" value="<?php echo (int)$pu['id']; ?>">
                        <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Respingere questa richiesta?')">Respingi</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <?php if ($pendingAssociazioni): ?>
        <h6>Associazioni condominio in attesa</h6>
        <table class="table table-sm table-striped">
            <thead><tr><th>Utente</th><th>Condominio</th><th>Unita</th><th>Relazione</th><th>Richiesta il</th><th>Azioni</th></tr></thead>
            <tbody>
            <?php foreach ($pendingAssociazioni as $pa): ?>
            <tr>
                <td><?php echo h($pa['user_name'] . ' (' . $pa['user_email'] . ')'); ?></td>
                <td><?php echo h($pa['condominio_nome']); ?></td>
                <td><?php echo h(trim(($pa['scala'] ?? '') . ' ' . ($pa['piano'] ?? '') . ' ' . ($pa['interno'] ?? '')) ?: '-'); ?></td>
                <td><?php echo h($pa['relation_type']); ?></td>
                <td><?php echo h($pa['created_at']); ?></td>
                <td>
                    <?php if ($canWrite): ?>
                    <form method="post" class="d-inline">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="azione" value="approva_associazione">
                        <input type="hidden" name="associazione_id" value="<?php echo (int)$pa['id']; ?>">
                        <button class="btn btn-sm btn-success">Approva</button>
                    </form>
                    <form method="post" class="d-inline">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="azione" value="respingi_associazione">
                        <input type="hidden" name="associazione_id" value="<?php echo (int)$pa['id']; ?>">
                        <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Respingere questa associazione?')">Respingi</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($canWrite): ?>
<div class="card mb-4">
    <div class="card-header"><strong>Associa utente a condominio (approvazione diretta)</strong></div>
    <div class="card-body">
        <form method="post" class="row g-2 align-items-end">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="azione" value="associa_condominio">
            <div class="col-md-3">
                <label class="form-label">Utente*</label>
                <select name="user_id" class="form-select form-select-sm" required>
                    <option value="">Seleziona...</option>
                    <?php foreach ($allUsers as $u): ?>
                    <option value="<?php echo (int)$u['id']; ?>"><?php echo h($u['name'] . ' (' . $u['email'] . ')'); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Condominio*</label>
                <select name="condominio_id" class="form-select form-select-sm" required>
                    <option value="">Seleziona...</option>
                    <?php foreach ($condomini as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>"><?php echo h($c['nome']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Unita (opzionale)</label>
                <select name="unita_id" class="form-select form-select-sm">
                    <option value="">Nessuna</option>
                    <?php foreach ($unitaList as $un): ?>
                    <option value="<?php echo (int)$un['id']; ?>"><?php echo h($un['condominio_nome'] . ' - ' . trim(($un['scala'] ?? '') . ' ' . ($un['piano'] ?? '') . ' ' . ($un['interno'] ?? ''))); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Relazione</label>
                <select name="relation_type" class="form-select form-select-sm">
                    <?php foreach ($relationTypes as $rt): ?>
                    <option value="<?php echo h($rt); ?>"><?php echo h(ucfirst($rt)); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1"><button class="btn btn-sm btn-primary">Associa</button></div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($currentStudioId): ?>
<div class="card mb-4">
    <div class="card-header"><strong>Membri dello studio corrente e ruoli</strong></div>
    <div class="card-body">
        <?php if ($studioMembers): ?>
        <table class="table table-sm">
            <thead><tr><th>Nome</th><th>Email</th><th>Ruolo studio</th></tr></thead>
            <tbody>
            <?php foreach ($studioMembers as $sm): ?>
            <tr>
                <td><?php echo h($sm['name']); ?></td>
                <td><?php echo h($sm['email']); ?></td>
                <td>
                    <?php if ($canWrite): ?>
                    <form method="post" class="d-inline">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="azione" value="aggiorna_ruolo_studio">
                        <input type="hidden" name="user_id" value="<?php echo (int)$sm['user_id']; ?>">
                        <select name="ruolo_id" class="form-select form-select-sm d-inline w-auto" onchange="this.form.submit()">
                            <?php foreach ($ruoli as $r): ?>
                            <option value="<?php echo (int)$r['id']; ?>" <?php echo (int)($sm['ruolo_id'] ?? 0) === (int)$r['id'] ? 'selected' : ''; ?>><?php echo h($r['nome']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <?php else: ?>
                    <?php echo h($sm['ruolo_nome'] ?? '-'); ?>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?><p class="text-muted small">Nessun membro nello studio corrente.</p><?php endif; ?>
        <?php if ($canWrite): ?>
        <form method="post" class="row g-2 align-items-end">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="azione" value="aggiungi_a_studio">
            <div class="col-auto">
                <select name="user_id" class="form-select form-select-sm" required>
                    <option value="">Utente...</option>
                    <?php foreach ($allUsers as $u): ?>
                    <option value="<?php echo (int)$u['id']; ?>"><?php echo h($u['name'] . ' (' . $u['email'] . ')'); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <select name="ruolo_id" class="form-select form-select-sm">
                    <?php foreach ($ruoli as $r): ?>
                    <option value="<?php echo (int)$r['id']; ?>"><?php echo h($r['nome']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto"><button class="btn btn-sm btn-primary">Aggiungi allo studio</button></div>
        </form>
        <?php endif; ?>
        <p class="text-muted small mt-2 mb-0">La gestione completa membri/ruoli di tutti gli studi resta in <a href="studi.php">Gestione Studi</a>.</p>
    </div>
</div>
<?php endif; ?>

<form method="get" class="mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label">Filtro stato</label>
            <select name="status" class="form-select" onchange="this.form.submit()">
                <option value="">Tutti</option>
                <option value="pending" <?php echo $statusFilter === 'pending' ? 'selected' : ''; ?>>In attesa</option>
                <option value="active" <?php echo $statusFilter === 'active' ? 'selected' : ''; ?>>Attivi</option>
                <option value="inactive" <?php echo $statusFilter === 'inactive' ? 'selected' : ''; ?>>Inattivi</option>
            </select>
        </div>
    </div>
</form>

<table class="table table-bordered table-striped">
    <thead>
        <tr>
            <th>ID</th>
            <th>Nome</th>
            <th>Email</th>
            <th>Telefono</th>
            <th>Ruolo</th>
            <th>Stato</th>
            <th>Registrato il</th>
            <th>Azioni</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><?php echo (int)$u['id']; ?></td>
                <td><?php echo htmlspecialchars($u['name']); ?></td>
                <td><?php echo htmlspecialchars($u['email']); ?></td>
                <td><?php echo htmlspecialchars($u['phone'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($u['role']); ?></td>
                <td>
                    <?php if ($u['status'] === 'pending'): ?>
                        <span class="badge bg-warning text-dark">In attesa</span>
                    <?php elseif ($u['status'] === 'active'): ?>
                        <span class="badge bg-success">Attivo</span>
                    <?php else: ?>
                        <span class="badge bg-secondary">Inattivo</span>
                    <?php endif; ?>
                </td>
                <td><?php echo htmlspecialchars($u['created_at']); ?></td>
                <td>
                    <?php if ($canWrite): ?>
                    <form method="post" class="d-flex gap-1 align-items-center">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="azione" value="aggiorna_utente">
                        <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
                        <select name="role" class="form-select form-select-sm" style="width:auto">
                            <?php if (is_super_admin() || $u['role'] === 'admin'): ?>
                            <option value="admin" <?php echo $u['role'] === 'admin' ? 'selected' : ''; ?>>Admin</option>
                            <?php endif; ?>
                            <option value="condomino" <?php echo $u['role'] === 'condomino' ? 'selected' : ''; ?>>Condomino</option>
                            <option value="fornitore" <?php echo $u['role'] === 'fornitore' ? 'selected' : ''; ?>>Fornitore</option>
                        </select>
                        <select name="status" class="form-select form-select-sm" style="width:auto">
                            <option value="active" <?php echo $u['status'] === 'active' ? 'selected' : ''; ?>>Attivo</option>
                            <option value="pending" <?php echo $u['status'] === 'pending' ? 'selected' : ''; ?>>In attesa</option>
                            <option value="inactive" <?php echo $u['status'] === 'inactive' ? 'selected' : ''; ?>>Inattivo</option>
                        </select>
                        <button class="btn btn-sm btn-primary">Salva</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php include __DIR__ . '/../includes/footer.php';
