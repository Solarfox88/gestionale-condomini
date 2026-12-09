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
        require_condominio_access((int)($_POST['condominio_id'] ?? 0));
        $id = F24::create($_POST);
        if ($id) {
            audit_log('create', 'f24', $id, 'Prospetto F24 creato');
            $msg = 'Prospetto F24 creato.';
        }
    } elseif ($action === 'update' && !empty($_POST['id'])) {
        $f = F24::find((int)$_POST['id']);
        if ($f) {
            require_condominio_access((int)$f['condominio_id']);
            if (F24::update((int)$_POST['id'], $_POST)) {
                audit_log('update', 'f24', (int)$_POST['id'], 'F24 aggiornato');
                $msg = 'F24 aggiornato.';
            } else {
                $msg = 'Aggiornamento F24 non riuscito.';
            }
        }
    } elseif ($action === 'delete' && !empty($_POST['id'])) {
        $f = F24::find((int)$_POST['id']);
        if ($f) {
            require_condominio_access((int)$f['condominio_id']);
        }
        F24::delete((int)$_POST['id']);
        audit_log('delete', 'f24', (int)$_POST['id'], 'F24 eliminato');
        $msg = 'F24 eliminato.';
    } elseif ($action === 'collega' && !empty($_POST['f24_id']) && !empty($_POST['ritenuta_id'])) {
        // Collegamento singolo: la ritenuta deve esistere, essere 'da_versare',
        // appartenere allo stesso condominio e l'F24 non deve essere 'versato'
        $f = F24::find((int)$_POST['f24_id']);
        if ($f) {
            require_condominio_access((int)$f['condominio_id']);
            $r = RitenuteFiscali::find((int)$_POST['ritenuta_id']);
            if ($f['stato'] === 'versato') {
                $msg = 'Prospetto gia\' versato: collegamenti non modificabili.';
            } elseif (!$r || $r['stato'] !== 'da_versare' || (int)$r['condominio_id'] !== (int)$f['condominio_id']) {
                $msg = 'Ritenuta non collegabile: inesistente, non da versare o di altro condominio.';
            } else {
                F24::collegaRitenuta((int)$_POST['f24_id'], (int)$_POST['ritenuta_id']);
                F24::ricalcolaTotale((int)$_POST['f24_id']);
                audit_log('update', 'f24', (int)$_POST['f24_id'], 'Ritenuta #' . (int)$_POST['ritenuta_id'] . ' collegata');
                $msg = 'Ritenuta collegata al F24.';
            }
        } else {
            $msg = 'Prospetto F24 non trovato.';
        }
    } elseif (($action === 'collega_multi' || $action === 'scollega_multi') && !empty($_POST['f24_id'])) {
        $f24Id = (int)$_POST['f24_id'];
        $f = F24::find($f24Id);
        if ($f) {
            require_condominio_access((int)$f['condominio_id']);
            if ($f['stato'] === 'versato') {
                $msg = 'Prospetto gia\' versato: collegamenti non modificabili.';
            } else {
            $ids = array_map('intval', (array)($_POST['ritenute_ids'] ?? []));
            foreach ($ids as $rid) {
                if ($action === 'collega_multi') {
                    // Stesse validazioni del collegamento singolo
                    $r = RitenuteFiscali::find($rid);
                    if ($r && $r['stato'] === 'da_versare' && (int)$r['condominio_id'] === (int)$f['condominio_id']) {
                        F24::collegaRitenuta($f24Id, $rid);
                    }
                } else {
                    F24::scollegaRitenuta($f24Id, $rid);
                }
            }
            F24::ricalcolaTotale($f24Id);
            audit_log('update', 'f24', $f24Id, $action === 'collega_multi' ? 'Ritenute collegate' : 'Ritenute scollegate');
            header('Location: ' . url('/admin/f24.php?view=' . $f24Id . '&msg=ok'));
            exit;
            }
        }
        $msg = $msg ?: 'Prospetto F24 non trovato.';
    }
}

if (!empty($_GET['msg']) && $_GET['msg'] === 'ok') {
    $msg = 'Collegamenti aggiornati e totale ricalcolato.';
}

// Anti CSV formula injection: celle di testo che iniziano con =,+,-,@ vengono
// prefisse con un apostrofo (valori numerici lasciati invariati)
if (!function_exists('csv_safe')) {
    function csv_safe($v) {
        if (is_string($v) && $v !== '') {
            $t = ltrim($v);
            if ($t !== '' && in_array($t[0], ['=', '+', '-', '@'], true) && !is_numeric($t)) {
                return "'" . $v;
            }
        }
        return $v;
    }
}

$filters = [];
if (!empty($_GET['condominio_id'])) $filters['condominio_id'] = (int)$_GET['condominio_id'];
if (!empty($_GET['anno'])) $filters['anno'] = (int)$_GET['anno'];
if (!empty($_GET['stato'])) $filters['stato'] = $_GET['stato'];

$f24List = F24::all($filters);
$condomini = get_condomini();

// Vista dettaglio prospetto
$viewF24 = null;
$ritenuteLinked = [];
$ritenuteEleggibili = [];
if (!empty($_GET['view'])) {
    $viewF24 = F24::find((int)$_GET['view']);
    if ($viewF24) {
        require_condominio_access((int)$viewF24['condominio_id']);
        $ritenuteLinked = F24::ritenutePerId((int)$viewF24['id']);
        $ritenuteEleggibili = $viewF24['stato'] !== 'versato' ? F24::ritenuteEleggibili((int)$viewF24['id']) : [];
    }
}

// CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="f24_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['ID','Condominio','Periodo','Totale Ritenute','Scadenza','Data Versamento','Stato'], ';');
    foreach ($f24List as $f) {
        fputcsv($out, array_map('csv_safe', [$f['id'], $f['condominio_nome'], $f['periodo_riferimento'], $f['totale_ritenute'], $f['data_scadenza'], $f['data_versamento'], $f['stato']]), ';');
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
            <option value="parziale" <?php echo ($filters['stato'] ?? '') === 'parziale' ? 'selected' : ''; ?>>Parziale</option>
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
                <div class="col-md-2"><label class="form-label">Data scadenza</label><input type="date" name="data_scadenza" class="form-control" id="f24_scadenza"></div>
                <div class="col-md-3 d-flex align-items-end"><button type="submit" class="btn btn-primary w-100">Crea prospetto</button></div>
            </div>
        </form>
    </div>
</div>
<script>
// Auto-compila la scadenza al 16 del mese successivo al periodo (campo modificabile)
(function () {
    var anno = document.querySelector('#formNuovo input[name="anno_riferimento"]');
    var mese = document.querySelector('#formNuovo input[name="mese_riferimento"]');
    var scad = document.getElementById('f24_scadenza');
    function aggiorna() {
        var a = parseInt(anno.value, 10), m = parseInt(mese.value, 10);
        if (!a || !m || m < 1 || m > 12) return;
        m++; if (m > 12) { m = 1; a++; }
        scad.value = a + '-' + String(m).padStart(2, '0') + '-16';
    }
    anno.addEventListener('change', aggiorna);
    mese.addEventListener('change', aggiorna);
})();
</script>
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
            <a href="?view=<?php echo $f['id']; ?>" class="btn btn-sm btn-outline-primary">Dettaglio</a>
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

<?php if ($viewF24): ?>
<hr>
<div class="card mt-3">
    <div class="card-header d-flex justify-content-between">
        <span>Dettaglio F24 #<?php echo (int)$viewF24['id']; ?> — <?php echo h($viewF24['condominio_nome']); ?> — periodo <?php echo h($viewF24['periodo_riferimento']); ?></span>
        <span class="badge bg-<?php echo $viewF24['stato'] === 'versato' ? 'success' : 'warning'; ?> align-self-center"><?php echo h($viewF24['stato']); ?></span>
    </div>
    <div class="card-body">
        <p>
            Totale ritenute collegate: <strong>&euro; <?php echo number_format((float)$viewF24['totale_ritenute'], 2, ',', '.'); ?></strong>
            &middot; Scadenza: <?php echo h($viewF24['data_scadenza']); ?>
            &middot; Versamento: <?php echo h($viewF24['data_versamento'] ?? '—'); ?>
        </p>

        <h5>Ritenute collegate (<?php echo count($ritenuteLinked); ?>)</h5>
        <?php if (empty($ritenuteLinked)): ?>
        <p class="text-muted">Nessuna ritenuta collegata.</p>
        <?php else: ?>
        <form method="post">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="scollega_multi">
            <input type="hidden" name="f24_id" value="<?php echo (int)$viewF24['id']; ?>">
            <table class="table table-sm table-striped">
                <thead><tr><th></th><th>ID</th><th>Fornitore</th><th>Fattura</th><th>Data pagamento</th><th>Ritenuta</th><th>Stato</th></tr></thead>
                <tbody>
                <?php foreach ($ritenuteLinked as $r): ?>
                <tr>
                    <td><input type="checkbox" name="ritenute_ids[]" value="<?php echo (int)$r['id']; ?>"></td>
                    <td><?php echo (int)$r['id']; ?></td>
                    <td><?php echo h($r['ragione_sociale'] ?: $r['fornitore_cognome'] . ' ' . $r['fornitore_nome']); ?></td>
                    <td><?php echo h($r['numero_fattura']); ?></td>
                    <td><?php echo h($r['data_pagamento_fattura']); ?></td>
                    <td class="text-end">&euro; <?php echo number_format((float)$r['importo_ritenuta'], 2, ',', '.'); ?></td>
                    <td><?php echo h($r['stato']); ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (user_can('fiscale', 'scrittura') && $viewF24['stato'] !== 'versato'): ?>
            <button type="submit" class="btn btn-sm btn-outline-danger">Scollega selezionate</button>
            <?php endif; ?>
        </form>
        <?php endif; ?>

        <?php if ($viewF24['stato'] !== 'versato'): ?>
        <h5 class="mt-4">Ritenute collegabili — da_versare con pagamento nel mese <?php echo h($viewF24['periodo_riferimento']); ?> (<?php echo count($ritenuteEleggibili); ?>)</h5>
        <?php if (empty($ritenuteEleggibili)): ?>
        <p class="text-muted">Nessuna ritenuta collegabile per questo periodo.</p>
        <?php else: ?>
        <?php if (user_can('fiscale', 'scrittura')): ?>
        <form method="post">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="collega_multi">
            <input type="hidden" name="f24_id" value="<?php echo (int)$viewF24['id']; ?>">
            <table class="table table-sm table-striped">
                <thead><tr><th></th><th>ID</th><th>Fornitore</th><th>Fattura</th><th>Data pagamento</th><th>Ritenuta</th></tr></thead>
                <tbody>
                <?php foreach ($ritenuteEleggibili as $r): ?>
                <tr>
                    <td><input type="checkbox" name="ritenute_ids[]" value="<?php echo (int)$r['id']; ?>"></td>
                    <td><?php echo (int)$r['id']; ?></td>
                    <td><?php echo h($r['ragione_sociale'] ?: $r['fornitore_cognome'] . ' ' . $r['fornitore_nome']); ?></td>
                    <td><?php echo h($r['numero_fattura']); ?></td>
                    <td><?php echo h($r['data_pagamento_fattura']); ?></td>
                    <td class="text-end">&euro; <?php echo number_format((float)$r['importo_ritenuta'], 2, ',', '.'); ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <button type="submit" class="btn btn-sm btn-primary">Collega selezionate</button>
        </form>
        <?php endif; ?>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<a href="<?php echo url('/admin/fiscale.php'); ?>" class="btn btn-secondary mt-3">Torna alla dashboard fiscale</a>
<?php include __DIR__ . '/../includes/footer.php'; ?>
