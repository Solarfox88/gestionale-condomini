<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Helpers.php';
require_once __DIR__ . '/../app/Condomini.php';
require_once __DIR__ . '/../app/ScadenzeFiscali.php';
require_login();
require_admin();
require_permission('fiscale', 'lettura');

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {
    require_permission('fiscale', 'scrittura');
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        // condominio_id vuoto = scadenza "generale": riservata al super_admin
        if (empty($_POST['condominio_id']) && !is_super_admin()) {
            $msg = 'Le scadenze generali possono essere create solo dal super admin.';
        } else {
        require_condominio_access((int)($_POST['condominio_id'] ?? 0));
        $id = ScadenzeFiscali::create($_POST);
        if ($id) {
            audit_log('create', 'scadenze_fiscali', $id, $_POST['descrizione'] ?? '');
            $msg = 'Scadenza creata.';
        }
        }
    } elseif ($action === 'complete' && !empty($_POST['id'])) {
        $s = ScadenzeFiscali::find((int)$_POST['id']);
        if ($s) {
            if (!empty($s['condominio_id'])) {
                require_condominio_access((int)$s['condominio_id']);
            } elseif (!is_super_admin()) {
                // scadenza "generale" (condominio_id NULL): solo super_admin
                $msg = 'Le scadenze generali possono essere completate solo dal super admin.';
                $s = null;
            }
            if ($s) {
                $s['stato'] = 'completata';
                ScadenzeFiscali::update((int)$_POST['id'], $s);
                audit_log('update', 'scadenze_fiscali', (int)$_POST['id'], 'Completata');
                $msg = 'Scadenza completata.';
            }
        }
    } elseif ($action === 'delete' && !empty($_POST['id'])) {
        // find() applica il filtro tenant: null = record inesistente o non accessibile
        $s = ScadenzeFiscali::find((int)$_POST['id']);
        if (!$s) {
            $msg = 'Scadenza non trovata.';
        } elseif (empty($s['condominio_id']) && !is_super_admin()) {
            $msg = 'Le scadenze generali possono essere eliminate solo dal super admin.';
        } else {
            ScadenzeFiscali::delete((int)$_POST['id']);
            audit_log('delete', 'scadenze_fiscali', (int)$_POST['id'], 'Eliminata');
            $msg = 'Scadenza eliminata.';
        }
    }
}

$filters = [];
if (!empty($_GET['condominio_id'])) $filters['condominio_id'] = (int)$_GET['condominio_id'];
if (!empty($_GET['tipo'])) $filters['tipo'] = $_GET['tipo'];
if (!empty($_GET['stato'])) $filters['stato'] = $_GET['stato'];
if (!empty($_GET['anno'])) $filters['anno'] = (int)$_GET['anno'];

$scadenze = ScadenzeFiscali::all($filters);
$condomini = get_condomini();

include __DIR__ . '/../includes/header.php';
?>
<h2>Scadenziario Fiscale</h2>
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
    <div class="col-auto">
        <select name="tipo" class="form-select form-select-sm">
            <option value="">Tutti i tipi</option>
            <?php foreach (['ritenuta','f24','cu','mod770','iva','imu','altro'] as $t): ?>
            <option value="<?php echo $t; ?>" <?php echo ($filters['tipo'] ?? '') === $t ? 'selected' : ''; ?>><?php echo ucfirst($t); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto">
        <select name="stato" class="form-select form-select-sm">
            <option value="">Tutti</option>
            <option value="aperta" <?php echo ($filters['stato'] ?? '') === 'aperta' ? 'selected' : ''; ?>>Aperta</option>
            <option value="completata" <?php echo ($filters['stato'] ?? '') === 'completata' ? 'selected' : ''; ?>>Completata</option>
            <option value="scaduta" <?php echo ($filters['stato'] ?? '') === 'scaduta' ? 'selected' : ''; ?>>Scaduta</option>
        </select>
    </div>
    <div class="col-auto"><input type="number" name="anno" class="form-control form-control-sm" placeholder="Anno" value="<?php echo h($filters['anno'] ?? ''); ?>"></div>
    <div class="col-auto"><button type="submit" class="btn btn-sm btn-primary">Filtra</button></div>
</form>

<?php if (user_can('fiscale', 'scrittura')): ?>
<button class="btn btn-success btn-sm mb-3" data-bs-toggle="collapse" data-bs-target="#formNuova">+ Nuova scadenza</button>
<div class="collapse mb-3" id="formNuova">
    <div class="card card-body">
        <form method="post">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="create">
            <div class="row g-2">
                <div class="col-md-3">
                    <label class="form-label">Condominio</label>
                    <select name="condominio_id" class="form-select" <?php echo is_super_admin() ? '' : 'required'; ?>>
                        <?php if (is_super_admin()): ?><option value="">Generale (tutti)</option><?php endif; ?>
                        <?php foreach ($condomini as $c): ?><option value="<?php echo $c['id']; ?>"><?php echo h($c['nome']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Tipo</label>
                    <select name="tipo" class="form-select" required>
                        <?php foreach (['ritenuta','f24','cu','mod770','iva','imu','altro'] as $t): ?>
                        <option value="<?php echo $t; ?>"><?php echo ucfirst($t); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3"><label class="form-label">Descrizione</label><input type="text" name="descrizione" class="form-control" required></div>
                <div class="col-md-2"><label class="form-label">Data scadenza</label><input type="date" name="data_scadenza" class="form-control" required></div>
                <div class="col-md-2"><label class="form-label">Anno rif.</label><input type="number" name="anno_riferimento" class="form-control" value="<?php echo date('Y'); ?>"></div>
            </div>
            <div class="row g-2 mt-1">
                <div class="col-md-2"><label class="form-label">Importo</label><input type="number" step="0.01" name="importo" class="form-control"></div>
                <div class="col-md-6"><label class="form-label">Note</label><input type="text" name="note" class="form-control"></div>
                <div class="col-md-4 d-flex align-items-end"><button type="submit" class="btn btn-primary w-100">Crea scadenza</button></div>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<table class="table table-striped table-sm">
    <thead><tr><th>Data</th><th>Tipo</th><th>Descrizione</th><th>Condominio</th><th>Importo</th><th>Anno</th><th>Stato</th><th>Azioni</th></tr></thead>
    <tbody>
    <?php foreach ($scadenze as $s): ?>
    <?php
        $isScaduta = $s['stato'] === 'scaduta' || ($s['stato'] === 'aperta' && $s['data_scadenza'] < date('Y-m-d'));
        $rowClass = $isScaduta ? 'table-danger' : ($s['stato'] === 'completata' ? 'table-success' : '');
    ?>
    <tr class="<?php echo $rowClass; ?>">
        <td><?php echo h($s['data_scadenza']); ?></td>
        <td><?php echo h(ucfirst($s['tipo'])); ?></td>
        <td><?php echo h($s['descrizione']); ?></td>
        <td><?php echo h($s['condominio_nome'] ?? 'Generale'); ?></td>
        <td class="text-end"><?php echo $s['importo'] ? '&euro; ' . number_format((float)$s['importo'], 2, ',', '.') : '—'; ?></td>
        <td><?php echo h($s['anno_riferimento'] ?? '—'); ?></td>
        <td>
            <?php if ($isScaduta): ?>
            <span class="badge bg-danger">Scaduta</span>
            <?php else: ?>
            <span class="badge bg-<?php echo $s['stato'] === 'completata' ? 'success' : 'primary'; ?>"><?php echo h(ucfirst($s['stato'])); ?></span>
            <?php endif; ?>
        </td>
        <td>
            <?php if (user_can('fiscale', 'scrittura') && $s['stato'] !== 'completata'): ?>
            <form method="post" class="d-inline">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="complete">
                <input type="hidden" name="id" value="<?php echo $s['id']; ?>">
                <button type="submit" class="btn btn-sm btn-success">Completa</button>
            </form>
            <?php endif; ?>
            <?php if (user_can('fiscale', 'scrittura')): ?>
            <form method="post" class="d-inline" onsubmit="return confirm('Eliminare?')">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?php echo $s['id']; ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger">Elimina</button>
            </form>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php if (empty($scadenze)): ?><p class="text-muted">Nessuna scadenza fiscale.</p><?php endif; ?>

<a href="<?php echo url('/admin/fiscale.php'); ?>" class="btn btn-secondary mt-3">Torna alla dashboard fiscale</a>
<?php include __DIR__ . '/../includes/footer.php'; ?>
