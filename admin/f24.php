<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Helpers.php';
require_once __DIR__ . '/../app/Condomini.php';
require_once __DIR__ . '/../app/F24.php';
require_once __DIR__ . '/../app/RitenuteFiscali.php';
require_login();
require_admin();
require_permission('fiscale', 'lettura');

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {
    require_permission('fiscale', 'scrittura');
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $id = F24::create($_POST);
        if ($id) {
            audit_log('create', 'f24', $id, 'Prospetto F24 creato');
            $msg = 'Prospetto F24 creato.';
        }
    } elseif ($action === 'update' && !empty($_POST['id'])) {
        $f = F24::find((int)$_POST['id']);
        if ($f) {
            require_condominio_access((int)$f['condominio_id']);
            F24::update((int)$_POST['id'], $_POST);
            audit_log('update', 'f24', (int)$_POST['id'], 'F24 aggiornato');
            $msg = 'F24 aggiornato.';
        }
    } elseif ($action === 'delete' && !empty($_POST['id'])) {
        F24::delete((int)$_POST['id']);
        audit_log('delete', 'f24', (int)$_POST['id'], 'F24 eliminato');
        $msg = 'F24 eliminato.';
    } elseif ($action === 'collega' && !empty($_POST['f24_id']) && !empty($_POST['ritenuta_id'])) {
        F24::collegaRitenuta((int)$_POST['f24_id'], (int)$_POST['ritenuta_id']);
        F24::ricalcolaTotale((int)$_POST['f24_id']);
        $msg = 'Ritenuta collegata al F24.';
    }
}

$filters = [];
if (!empty($_GET['condominio_id'])) $filters['condominio_id'] = (int)$_GET['condominio_id'];
if (!empty($_GET['anno'])) $filters['anno'] = (int)$_GET['anno'];
if (!empty($_GET['stato'])) $filters['stato'] = $_GET['stato'];

$f24List = F24::all($filters);
$condomini = get_condomini();

// CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="f24_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['ID','Condominio','Periodo','Totale Ritenute','Scadenza','Data Versamento','Stato'], ';');
    foreach ($f24List as $f) {
        fputcsv($out, [$f['id'], $f['condominio_nome'], $f['periodo_riferimento'], $f['totale_ritenute'], $f['data_scadenza'], $f['data_versamento'], $f['stato']], ';');
    }
    fclose($out);
    exit;
}

include __DIR__ . '/../includes/header.php';
?>
<h2>Prospetti F24</h2>
<?php if ($msg): ?><div class="alert alert-info"><?php echo h($msg); ?></div><?php endif; ?>

<form method="get" class="row g-2 mb-3">
    <div class="col-auto">
        <select name="condominio_id" class="form-select form-select-sm">
            <option value="">Tutti i condomini</option>
            <?php foreach ($condomini as $c): ?>
            <option value="<?php echo $c['id']; ?>" <?php echo ($filters['condominio_id'] ?? '') == $c['id'] ? 'selected' : ''; ?>><?php echo h($c['nome']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto"><input type="number" name="anno" class="form-control form-control-sm" placeholder="Anno" value="<?php echo h($filters['anno'] ?? ''); ?>"></div>
    <div class="col-auto">
        <select name="stato" class="form-select form-select-sm">
            <option value="">Tutti</option>
            <option value="da_versare" <?php echo ($filters['stato'] ?? '') === 'da_versare' ? 'selected' : ''; ?>>Da versare</option>
            <option value="versato" <?php echo ($filters['stato'] ?? '') === 'versato' ? 'selected' : ''; ?>>Versato</option>
        </select>
    </div>
    <div class="col-auto"><button type="submit" class="btn btn-sm btn-primary">Filtra</button></div>
    <div class="col-auto"><a href="?<?php echo http_build_query(array_merge($filters, ['export' => 'csv'])); ?>" class="btn btn-sm btn-outline-success">Export CSV</a></div>
</form>

<?php if (user_can('fiscale', 'scrittura')): ?>
<button class="btn btn-success btn-sm mb-3" data-bs-toggle="collapse" data-bs-target="#formNuovo">+ Nuovo F24</button>
<div class="collapse mb-3" id="formNuovo">
    <div class="card card-body">
        <form method="post">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="create">
            <div class="row g-2">
                <div class="col-md-3">
                    <label class="form-label">Condominio</label>
                    <select name="condominio_id" class="form-select" required>
                        <option value="">Seleziona...</option>
                        <?php foreach ($condomini as $c): ?><option value="<?php echo $c['id']; ?>"><?php echo h($c['nome']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2"><label class="form-label">Anno</label><input type="number" name="anno_riferimento" class="form-control" value="<?php echo date('Y'); ?>" required></div>
                <div class="col-md-2"><label class="form-label">Mese</label><input type="number" name="mese_riferimento" class="form-control" min="1" max="12" required></div>
                <div class="col-md-2"><label class="form-label">Data scadenza</label><input type="date" name="data_scadenza" class="form-control" required></div>
                <div class="col-md-3 d-flex align-items-end"><button type="submit" class="btn btn-primary w-100">Crea prospetto</button></div>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<table class="table table-striped table-sm">
    <thead><tr><th>ID</th><th>Condominio</th><th>Periodo</th><th>Totale ritenute</th><th>Scadenza</th><th>Versamento</th><th>Stato</th><th>Azioni</th></tr></thead>
    <tbody>
    <?php foreach ($f24List as $f): ?>
    <tr>
        <td><?php echo $f['id']; ?></td>
        <td><?php echo h($f['condominio_nome']); ?></td>
        <td><?php echo h($f['periodo_riferimento']); ?></td>
        <td class="text-end">&euro; <?php echo number_format((float)$f['totale_ritenute'], 2, ',', '.'); ?></td>
        <td><?php echo h($f['data_scadenza']); ?></td>
        <td><?php echo h($f['data_versamento'] ?? '—'); ?></td>
        <td><span class="badge bg-<?php echo $f['stato'] === 'versato' ? 'success' : 'warning'; ?>"><?php echo h($f['stato']); ?></span></td>
        <td>
            <?php if (user_can('fiscale', 'scrittura') && $f['stato'] !== 'versato'): ?>
            <form method="post" class="d-inline">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?php echo $f['id']; ?>">
                <input type="hidden" name="data_versamento" value="<?php echo date('Y-m-d'); ?>">
                <input type="hidden" name="stato" value="versato">
                <button type="submit" class="btn btn-sm btn-success">Versato</button>
            </form>
            <?php endif; ?>
            <?php if (user_can('fiscale', 'scrittura')): ?>
            <form method="post" class="d-inline" onsubmit="return confirm('Eliminare?')">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?php echo $f['id']; ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger">Elimina</button>
            </form>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php if (empty($f24List)): ?><p class="text-muted">Nessun prospetto F24.</p><?php endif; ?>

<a href="<?php echo url('/admin/fiscale.php'); ?>" class="btn btn-secondary mt-3">Torna alla dashboard fiscale</a>
<?php include __DIR__ . '/../includes/footer.php'; ?>
