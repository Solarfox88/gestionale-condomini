<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Condomini.php';
require_once __DIR__ . '/../app/Documenti.php';
require_once __DIR__ . '/../app/Helpers.php';
require_login();
require_admin();
require_permission('documenti', 'lettura');
global $pdo;

$condominioFilter = isset($_GET['condominio_id']) ? (int)$_GET['condominio_id'] : null;
$showDeleted = !empty($_GET['deleted']);
$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$condomini = get_condomini();
$visibilitaOptions = ['pubblico', 'condominio', 'unita', 'privato'];

$msg = '';
// Gestione azioni POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {
    $azione = $_POST['azione'] ?? '';

    if ($azione === 'upload' && isset($_FILES['file'])) {
        require_permission('documenti', 'scrittura');
        $cid = (int)($_POST['condominio_id'] ?? 0);
        $titolo = trim($_POST['titolo'] ?? '');
        $categoria = trim($_POST['categoria'] ?? '');
        $visibility = $_POST['visibility'] ?? 'condominio';
        $unitaId = !empty($_POST['unita_id']) ? (int)$_POST['unita_id'] : null;
        if (!in_array($categoria, categorie_documenti(), true)) {
            $categoria = 'altro';
        }
        if (!in_array($visibility, $visibilitaOptions, true)) {
            $visibility = 'condominio';
        }
        if ($cid > 0 && $titolo !== '') {
            require_condominio_access($cid);
            // L'unita selezionata deve esistere, appartenere al condominio
            // indicato e non essere soft-deleted
            $unitaOk = true;
            if ($unitaId !== null) {
                $stmtChk = $pdo->prepare("SELECT COUNT(*) FROM unita_immobiliari WHERE id = :uid AND condominio_id = :cid AND deleted_at IS NULL");
                $stmtChk->execute(['uid' => $unitaId, 'cid' => $cid]);
                $unitaOk = (int)$stmtChk->fetchColumn() > 0;
            }
            if (!$unitaOk) {
                $msg = 'Unita non valida per il condominio selezionato.';
            // Controllo quota storage dello studio (se disponibile)
            } elseif (!documento_storage_quota_ok($cid, (int)($_FILES['file']['size'] ?? 0))) {
                $msg = 'Limite di storage dello studio raggiunto: impossibile caricare il documento.';
            } else {
                $result = upload_documento($_FILES['file'], $cid, $titolo, $categoria, $unitaId, $visibility, $_SESSION['user']['id']);
                if ($result) {
                    audit_log('upload', 'documenti', null, $titolo);
                    $msg = 'Documento caricato con successo.';
                } else {
                    $msg = 'Errore nel caricamento del documento.';
                }
            }
        } else {
            $msg = 'Selezionare condominio e inserire il titolo.';
        }
    } elseif ($azione === 'update') {
        require_permission('documenti', 'scrittura');
        $id = (int)($_POST['id'] ?? 0);
        $titolo = trim($_POST['titolo'] ?? '');
        $categoria = trim($_POST['categoria'] ?? '');
        $visibility = $_POST['visibility'] ?? 'condominio';
        $unitaId = !empty($_POST['unita_id']) ? (int)$_POST['unita_id'] : null;
        if (!in_array($categoria, categorie_documenti(), true)) {
            $categoria = 'altro';
        }
        if (!in_array($visibility, $visibilitaOptions, true)) {
            $visibility = 'condominio';
        }
        if ($id > 0 && $titolo !== '') {
            $doc = get_documento($id);
            if (!$doc) {
                $msg = 'Documento non trovato.';
            } else {
                require_condominio_access((int)$doc['condominio_id']);
                // L'unita selezionata deve appartenere al condominio del
                // documento e non essere soft-deleted: un'unita non valida
                // produce errore esplicito (niente azzeramento silenzioso)
                $unitaOk = true;
                if ($unitaId !== null) {
                    $stmtChk = $pdo->prepare("SELECT COUNT(*) FROM unita_immobiliari WHERE id = :uid AND condominio_id = :cid AND deleted_at IS NULL");
                    $stmtChk->execute(['uid' => $unitaId, 'cid' => (int)$doc['condominio_id']]);
                    $unitaOk = (int)$stmtChk->fetchColumn() > 0;
                }
                if (!$unitaOk) {
                    $msg = 'Unita non valida per il condominio del documento.';
                } elseif (update_documento($id, ['titolo' => $titolo, 'categoria' => $categoria, 'visibility' => $visibility, 'unita_id' => $unitaId])) {
                    audit_log('update', 'documenti', $id, $titolo);
                    $msg = 'Documento aggiornato.';
                    $editId = 0;
                } else {
                    $msg = 'Errore aggiornamento documento.';
                }
            }
        } else {
            $msg = 'Titolo obbligatorio.';
        }
    } elseif ($azione === 'delete') {
        require_permission('documenti', 'scrittura');
        $id = (int)($_POST['id'] ?? 0);
        $docCid = 0;
        if ($id > 0) {
            $stmtChk = $pdo->prepare("SELECT condominio_id FROM documenti WHERE id = :id");
            $stmtChk->execute(['id' => $id]);
            $docCid = (int)$stmtChk->fetchColumn();
        }
        if ($docCid > 0) require_condominio_access($docCid);
        if ($id > 0 && $docCid > 0 && delete_documento($id)) {
            audit_log('soft_delete', 'documenti', $id);
            $msg = 'Documento eliminato.';
        } else {
            $msg = 'Errore eliminazione documento.';
        }
    } elseif ($azione === 'restore') {
        require_permission('documenti', 'scrittura');
        $id = (int)($_POST['id'] ?? 0);
        $docCid = 0;
        if ($id > 0) {
            // get_documento() esclude i soft-deleted: query diretta per il restore
            $stmtChk = $pdo->prepare("SELECT condominio_id FROM documenti WHERE id = :id");
            $stmtChk->execute(['id' => $id]);
            $docCid = (int)$stmtChk->fetchColumn();
        }
        if ($docCid > 0) require_condominio_access($docCid);
        if ($id > 0 && $docCid > 0 && restore_documento($id)) {
            audit_log('restore', 'documenti', $id);
            $msg = 'Documento ripristinato.';
        } else {
            $msg = 'Errore ripristino documento.';
        }
    }
}

// Carica documenti (inclusi gli eliminati se richiesto)
$documenti = get_documenti($condominioFilter, $showDeleted);
if ($showDeleted) {
    $documenti = array_values(array_filter($documenti, fn($d) => $d['deleted_at'] !== null));
}

// Documento in modifica
$editDoc = null;
$editUnita = [];
if ($editId) {
    $editDoc = get_documento($editId);
    if ($editDoc) {
        require_condominio_access((int)$editDoc['condominio_id']);
        $stmtEU = $pdo->prepare("SELECT id, scala, piano, interno FROM unita_immobiliari WHERE condominio_id = :cid AND deleted_at IS NULL ORDER BY scala, piano, interno");
        $stmtEU->execute(['cid' => (int)$editDoc['condominio_id']]);
        $editUnita = $stmtEU->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Unita per il form di upload (visibilita = unita)
$stmtU = $pdo->query("SELECT ui.id, ui.condominio_id, ui.scala, ui.piano, ui.interno, c.nome AS condominio_nome
                        FROM unita_immobiliari ui JOIN condomini c ON c.id = ui.condominio_id
                        WHERE ui.deleted_at IS NULL" . tenant_condomini_filter('c') . " ORDER BY c.nome, ui.scala, ui.piano, ui.interno");
$allUnita = $stmtU->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . '/../includes/header.php';
?>
<h2>Gestione Documenti</h2>
<?php if ($msg): ?>
    <div class="alert alert-info"><?php echo htmlspecialchars($msg); ?></div>
<?php endif; ?>

<?php if ($editDoc && user_can('documenti', 'scrittura')): ?>
<div class="card mb-4">
<div class="card-header"><strong>Modifica documento #<?php echo (int)$editDoc['id']; ?> — <?php echo h($editDoc['condominio_nome']); ?></strong></div>
<div class="card-body">
<form method="post">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="azione" value="update">
    <input type="hidden" name="id" value="<?php echo (int)$editDoc['id']; ?>">
    <div class="row g-2">
        <div class="col-md-4">
            <label class="form-label">Titolo</label>
            <input type="text" class="form-control" name="titolo" required value="<?php echo h($editDoc['titolo']); ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label">Categoria</label>
            <select name="categoria" class="form-select">
                <?php foreach (categorie_documenti() as $cat): ?>
                    <option value="<?php echo h($cat); ?>" <?php echo $editDoc['categoria'] === $cat ? 'selected' : ''; ?>><?php echo h(ucfirst($cat)); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">Visibilità</label>
            <select name="visibility" class="form-select">
                <?php foreach ($visibilitaOptions as $v): ?>
                    <option value="<?php echo h($v); ?>" <?php echo $editDoc['visibility'] === $v ? 'selected' : ''; ?>><?php echo h(ucfirst($v)); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label">Unità</label>
            <select name="unita_id" class="form-select">
                <option value="">—</option>
                <?php foreach ($editUnita as $u): ?>
                    <option value="<?php echo (int)$u['id']; ?>" <?php echo (int)$editDoc['unita_id'] === (int)$u['id'] ? 'selected' : ''; ?>>
                        <?php echo h(trim($u['scala'] . ' / ' . $u['piano'] . ' / int. ' . $u['interno'])); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="mt-3">
        <button type="submit" class="btn btn-primary">Salva modifiche</button>
        <a href="documenti.php" class="btn btn-secondary">Annulla</a>
    </div>
</form>
</div>
</div>
<?php endif; ?>

<h4>Elenco documenti</h4>
<form method="get" class="mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label">Filtro per condominio</label>
            <select name="condominio_id" class="form-select" onchange="this.form.submit()">
                <option value="">Tutti</option>
                <?php foreach ($condomini as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>" <?php echo $condominioFilter == $c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['nome']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-auto">
            <?php if ($showDeleted): ?>
                <a href="documenti.php<?php echo $condominioFilter ? '?condominio_id=' . (int)$condominioFilter : ''; ?>" class="btn btn-outline-secondary">Mostra attivi</a>
            <?php else: ?>
                <a href="?deleted=1<?php echo $condominioFilter ? '&condominio_id=' . (int)$condominioFilter : ''; ?>" class="btn btn-outline-secondary">Mostra eliminati</a>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($showDeleted): ?><input type="hidden" name="deleted" value="1"><?php endif; ?>
</form>
<table class="table table-bordered table-striped">
    <thead>
        <tr>
            <th>ID</th>
            <th>Condominio</th>
            <th>Titolo</th>
            <th>Categoria</th>
            <th>Visibilità</th>
            <th>Caricato il</th>
            <?php if ($showDeleted): ?><th>Eliminato il</th><?php endif; ?>
            <th>Azione</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($documenti as $doc): ?>
        <tr>
            <td><?php echo (int)$doc['id']; ?></td>
            <td><?php echo htmlspecialchars($doc['condominio_nome']); ?></td>
            <td><?php echo htmlspecialchars($doc['titolo']); ?></td>
            <td><?php echo htmlspecialchars($doc['categoria']); ?></td>
            <td><?php echo htmlspecialchars($doc['visibility']); ?></td>
            <td><?php echo htmlspecialchars($doc['created_at']); ?></td>
            <?php if ($showDeleted): ?><td><?php echo htmlspecialchars($doc['deleted_at'] ?? ''); ?></td><?php endif; ?>
            <td>
                <?php if ($showDeleted): ?>
                    <?php if (user_can('documenti', 'scrittura')): ?>
                    <form method="post" class="d-inline">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="azione" value="restore">
                        <input type="hidden" name="id" value="<?php echo (int)$doc['id']; ?>">
                        <button type="submit" class="btn btn-sm btn-success">Ripristina</button>
                    </form>
                    <?php endif; ?>
                <?php else: ?>
                    <a href="<?php echo url('/documenti_download.php?id=' . (int)$doc['id']); ?>" class="btn btn-sm btn-primary">Scarica</a>
                    <?php if (user_can('documenti', 'scrittura')): ?>
                    <a href="?edit=<?php echo (int)$doc['id']; ?><?php echo $condominioFilter ? '&condominio_id=' . (int)$condominioFilter : ''; ?>" class="btn btn-sm btn-secondary">Modifica</a>
                    <form method="post" class="d-inline" onsubmit="return confirm('Eliminare questo documento?');">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="azione" value="delete">
                        <input type="hidden" name="id" value="<?php echo (int)$doc['id']; ?>">
                        <button type="submit" class="btn btn-sm btn-danger">Elimina</button>
                    </form>
                    <?php endif; ?>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($documenti)): ?>
        <tr><td colspan="<?php echo $showDeleted ? 8 : 7; ?>" class="text-center text-muted">Nessun documento.</td></tr>
        <?php endif; ?>
    </tbody>
</table>

<?php if (user_can('documenti', 'scrittura')): ?>
<h4>Carica nuovo documento</h4>
<form method="post" enctype="multipart/form-data">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="azione" value="upload">
    <div class="mb-2">
        <label class="form-label">Condominio</label>
        <select name="condominio_id" class="form-select" required>
            <option value="">Seleziona...</option>
            <?php foreach ($condomini as $c): ?>
                <option value="<?php echo (int)$c['id']; ?>"><?php echo htmlspecialchars($c['nome']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="mb-2">
        <label class="form-label">Titolo</label>
        <input type="text" class="form-control" name="titolo" required>
    </div>
    <div class="mb-2">
        <label class="form-label">Categoria</label>
        <select name="categoria" class="form-select">
            <?php foreach (categorie_documenti() as $cat): ?>
                <option value="<?php echo h($cat); ?>"><?php echo h(ucfirst($cat)); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="mb-2">
        <label class="form-label">Visibilità</label>
        <select name="visibility" class="form-select">
            <option value="pubblico">Pubblico</option>
            <option value="condominio" selected>Tutto il condominio</option>
            <option value="unita">Solo unità</option>
            <option value="privato">Privato (solo admin)</option>
        </select>
    </div>
    <div class="mb-2">
        <label class="form-label">Unità (solo se visibilità = Solo unità)</label>
        <select name="unita_id" class="form-select">
            <option value="">—</option>
            <?php foreach ($allUnita as $u): ?>
                <option value="<?php echo (int)$u['id']; ?>">
                    <?php echo h($u['condominio_nome'] . ' — ' . trim($u['scala'] . ' / ' . $u['piano'] . ' / int. ' . $u['interno'])); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="mb-2">
        <label class="form-label">File</label>
        <input type="file" class="form-control" name="file" required>
    </div>
    <button type="submit" class="btn btn-primary">Carica</button>
</form>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php';
