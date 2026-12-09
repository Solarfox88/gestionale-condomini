<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Helpers.php';
require_once __DIR__ . '/../app/Condomini.php';
require_once __DIR__ . '/../app/Esercizi.php';
require_once __DIR__ . '/../app/RitenuteFiscali.php';
require_once __DIR__ . '/../app/FornitoriFiscale.php';
require_login();
require_admin();
require_permission('fiscale', 'lettura');

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {
    require_permission('fiscale', 'scrittura');
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        require_condominio_access((int)($_POST['condominio_id'] ?? 0));
        $id = RitenuteFiscali::create($_POST);
        if ($id) {
            audit_log('create', 'ritenute', $id, 'Ritenuta creata');
            $msg = 'Ritenuta registrata con successo.';
        } else {
            $msg = 'Errore nella registrazione della ritenuta.';
        }
    } elseif ($action === 'delete' && !empty($_POST['id'])) {
        $rit = RitenuteFiscali::find((int)$_POST['id']);
        if ($rit) {
            require_condominio_access((int)$rit['condominio_id']);
        }
        if (RitenuteFiscali::delete((int)$_POST['id'])) {
            audit_log('delete', 'ritenute', (int)$_POST['id'], 'Ritenuta eliminata');
            $msg = 'Ritenuta eliminata.';
        } else {
            $msg = 'Eliminazione non riuscita: la ritenuta e collegata a un prospetto F24 gia versato.';
        }
    } elseif ($action === 'update' && !empty($_POST['id'])) {
        $rit = RitenuteFiscali::find((int)$_POST['id']);
        if ($rit) {
            require_condominio_access((int)$rit['condominio_id']);
            if (RitenuteFiscali::update((int)$_POST['id'], $_POST)) {
                audit_log('update', 'ritenute', (int)$_POST['id'], 'Ritenuta aggiornata');
                $msg = 'Ritenuta aggiornata.';
            } else {
                $msg = 'Aggiornamento non riuscito: dati non validi (esercizio/movimento di altro condominio o valori fuori range).';
            }
        }
    }
}

$filters = [];
if (!empty($_GET['condominio_id'])) $filters['condominio_id'] = (int)$_GET['condominio_id'];
if (!empty($_GET['anno'])) $filters['anno'] = (int)$_GET['anno'];
if (!empty($_GET['stato'])) $filters['stato'] = $_GET['stato'];
if (!empty($_GET['fornitore_id'])) $filters['fornitore_id'] = (int)$_GET['fornitore_id'];

$ritenute = RitenuteFiscali::all($filters);
$condomini = get_condomini();
$esercizi = Esercizi::all();
$fornitori = FornitoriFiscale::fornitori();
$movimentiUscita = RitenuteFiscali::movimentiUscita();

// Dati fiscali per fornitore (prefill aliquota/codice tributo/causale nel form)
$fiscalePerFornitore = [];
foreach ($fornitori as $f) {
    $fiscalePerFornitore[(int)$f['id']] = [
        'aliquota' => $f['aliquota_ritenuta'] ?? null,
        'codice_tributo' => $f['codice_tributo'] ?? null,
        'causale_pagamento' => $f['causale_pagamento'] ?? null,
    ];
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

// CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    require_permission('fiscale', 'lettura');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ritenute_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['ID','Condominio','Fornitore','Fattura','Data Fattura','Lordo','Imponibile','Aliquota%','Ritenuta','Netto','Cod.Tributo','Stato','Data Versamento'], ';');
    foreach ($ritenute as $r) {
        $fornitoreNome = $r['ragione_sociale'] ?: ($r['fornitore_cognome'] . ' ' . $r['fornitore_nome']);
        fputcsv($out, array_map('csv_safe', [$r['id'], $r['condominio_nome'], $fornitoreNome, $r['numero_fattura'], $r['data_fattura'], $r['importo_lordo'], $r['imponibile_ritenuta'], $r['aliquota'], $r['importo_ritenuta'], $r['netto_pagare'], $r['codice_tributo'], $r['stato'], $r['data_versamento']]), ';');
    }
    fclose($out);
    exit;
}

include __DIR__ . '/../includes/header.php';
?>
<h2>Ritenute d'acconto</h2>
<?php if ($msg): ?><div class="alert alert-info"><?php echo h($msg); ?></div><?php endif; ?>

<form method="get" class="row g-2 mb-3">
    <div class="col-auto">
        <select name="condominio_id" class="form-select form-select-sm">
            <option value="">Tutti i condomini</option>
            <?php foreach ($condomini as $cond): ?>
            <option value="<?php echo $cond['id']; ?>" <?php echo ($filters['condominio_id'] ?? '') == $cond['id'] ? 'selected' : ''; ?>><?php echo h($cond['nome']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto"><input type="number" name="anno" class="form-control form-control-sm" placeholder="Anno" value="<?php echo h($filters['anno'] ?? ''); ?>"></div>
    <div class="col-auto">
        <select name="stato" class="form-select form-select-sm">
            <option value="">Tutti gli stati</option>
            <option value="da_versare" <?php echo ($filters['stato'] ?? '') === 'da_versare' ? 'selected' : ''; ?>>Da versare</option>
            <option value="versata" <?php echo ($filters['stato'] ?? '') === 'versata' ? 'selected' : ''; ?>>Versata</option>
            <option value="esclusa" <?php echo ($filters['stato'] ?? '') === 'esclusa' ? 'selected' : ''; ?>>Esclusa</option>
        </select>
    </div>
    <div class="col-auto"><button type="submit" class="btn btn-sm btn-primary">Filtra</button></div>
    <div class="col-auto"><a href="?<?php echo http_build_query(array_merge($filters, ['export' => 'csv'])); ?>" class="btn btn-sm btn-outline-success">Export CSV</a></div>
</form>

<?php if (user_can('fiscale', 'scrittura')): ?>
<button class="btn btn-success btn-sm mb-3" data-bs-toggle="collapse" data-bs-target="#formNuova">+ Nuova ritenuta</button>
<div class="collapse mb-3" id="formNuova">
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
                <div class="col-md-3">
                    <label class="form-label">Esercizio</label>
                    <select name="esercizio_id" class="form-select" required>
                        <option value="">Seleziona...</option>
                        <?php foreach ($esercizi as $es): ?><option value="<?php echo $es['id']; ?>" data-condominio="<?php echo (int)$es['condominio_id']; ?>"><?php echo h($es['nome'] . ' — ' . $es['condominio_nome']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Fornitore</label>
                    <select name="fornitore_id" id="rit_fornitore" class="form-select" required>
                        <option value="">Seleziona...</option>
                        <?php foreach ($fornitori as $f): ?><option value="<?php echo $f['id']; ?>"><?php echo h($f['ragione_sociale'] ?: $f['cognome'] . ' ' . $f['nome']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">N. Fattura</label>
                    <input type="text" name="numero_fattura" class="form-control">
                </div>
            </div>
            <div class="row g-2 mt-1">
                <div class="col-md-2"><label class="form-label">Data fattura</label><input type="date" name="data_fattura" class="form-control" required></div>
                <div class="col-md-2"><label class="form-label">Importo lordo</label><input type="number" step="0.01" name="importo_lordo" class="form-control" required></div>
                <div class="col-md-2"><label class="form-label">Imponibile ritenuta</label><input type="number" step="0.01" name="imponibile_ritenuta" class="form-control" required></div>
                <div class="col-md-2"><label class="form-label">Aliquota %</label><input type="number" step="0.01" min="0" max="100" name="aliquota" id="rit_aliquota" class="form-control" value="20"></div>
                <div class="col-md-2"><label class="form-label">Cod. tributo</label><input type="text" name="codice_tributo" id="rit_codice" class="form-control" value="1040"></div>
                <div class="col-md-2"><label class="form-label">Causale</label><input type="text" name="causale_pagamento" id="rit_causale" class="form-control" value="A"></div>
            </div>
            <div class="row g-2 mt-1">
                <div class="col-md-3"><label class="form-label">Data pagamento fattura</label><input type="date" name="data_pagamento_fattura" class="form-control"></div>
                <div class="col-md-4">
                    <label class="form-label">Movimento uscita (opzionale)</label>
                    <select name="movimento_id" id="rit_movimento" class="form-select">
                        <option value="">Nessun collegamento</option>
                    </select>
                </div>
                <div class="col-md-3"><label class="form-label">Note</label><input type="text" name="note" class="form-control"></div>
                <div class="col-md-2 d-flex align-items-end"><button type="submit" class="btn btn-primary w-100">Registra</button></div>
            </div>
        </form>
    </div>
</div>
<script>
(function () {
    var fiscali = <?php echo json_encode($fiscalePerFornitore, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var movimenti = <?php echo json_encode($movimentiUscita, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var selForn = document.getElementById('rit_fornitore');
    var selCond = document.querySelector('#formNuova select[name="condominio_id"]');
    var selEse = document.querySelector('#formNuova select[name="esercizio_id"]');
    var selMov = document.getElementById('rit_movimento');

    function prefillFiscale() {
        var d = fiscali[selForn.value];
        if (!d) return;
        if (d.aliquota !== null && d.aliquota !== undefined) document.getElementById('rit_aliquota').value = d.aliquota;
        if (d.codice_tributo) document.getElementById('rit_codice').value = d.codice_tributo;
        if (d.causale_pagamento) document.getElementById('rit_causale').value = d.causale_pagamento;
    }

    // Filtra la select esercizio in base al condominio (pattern data-condominio)
    function filtraEsercizi() {
        var cid = selCond.value;
        Array.from(selEse.options).forEach(function (o) {
            if (!o.value) return;
            o.hidden = (cid !== '' && o.dataset.condominio !== cid);
        });
        if (selEse.selectedIndex > 0 && selEse.options[selEse.selectedIndex].hidden) selEse.selectedIndex = 0;
    }

    function filtraMovimenti() {
        var cid = selCond.value, eid = selEse.value, fid = selForn.value;
        selMov.innerHTML = '<option value="">Nessun collegamento</option>';
        movimenti.forEach(function (m) {
            if (cid && String(m.condominio_id) !== cid) return;
            if (eid && String(m.esercizio_id) !== eid) return;
            if (fid && String(m.persona_id) !== fid) return;
            var label = '#' + m.id + ' ' + (m.data_movimento || '') + ' — € ' + m.importo
                + (m.descrizione ? ' — ' + String(m.descrizione).substring(0, 50) : '');
            var o = document.createElement('option');
            o.value = m.id;
            o.textContent = label;
            selMov.appendChild(o);
        });
    }

    selForn.addEventListener('change', function () { prefillFiscale(); filtraMovimenti(); });
    selCond.addEventListener('change', function () { filtraEsercizi(); filtraMovimenti(); });
    selEse.addEventListener('change', filtraMovimenti);
    filtraEsercizi();
    filtraMovimenti();
})();
</script>
<?php endif; ?>

<table class="table table-striped table-sm">
    <thead><tr><th>ID</th><th>Condominio</th><th>Fornitore</th><th>Fattura</th><th>Data</th><th>Lordo</th><th>Ritenuta</th><th>Netto</th><th>Stato</th><th>Azioni</th></tr></thead>
    <tbody>
    <?php foreach ($ritenute as $r): ?>
    <tr>
        <td><?php echo $r['id']; ?></td>
        <td><?php echo h($r['condominio_nome']); ?></td>
        <td><?php echo h($r['ragione_sociale'] ?: $r['fornitore_cognome'] . ' ' . $r['fornitore_nome']); ?></td>
        <td><?php echo h($r['numero_fattura']); ?></td>
        <td><?php echo h($r['data_fattura']); ?></td>
        <td class="text-end">&euro; <?php echo number_format((float)$r['importo_lordo'], 2, ',', '.'); ?></td>
        <td class="text-end">&euro; <?php echo number_format((float)$r['importo_ritenuta'], 2, ',', '.'); ?></td>
        <td class="text-end">&euro; <?php echo number_format((float)$r['netto_pagare'], 2, ',', '.'); ?></td>
        <td><span class="badge bg-<?php echo $r['stato'] === 'versata' ? 'success' : ($r['stato'] === 'esclusa' ? 'secondary' : 'warning'); ?>"><?php echo h($r['stato']); ?></span></td>
        <td>
            <?php if (user_can('fiscale', 'scrittura') && $r['stato'] === 'da_versare'): ?>
            <form method="post" class="d-inline">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?php echo $r['id']; ?>">
                <input type="hidden" name="condominio_id" value="<?php echo $r['condominio_id']; ?>">
                <input type="hidden" name="esercizio_id" value="<?php echo $r['esercizio_id']; ?>">
                <input type="hidden" name="fornitore_id" value="<?php echo $r['fornitore_id']; ?>">
                <input type="hidden" name="movimento_id" value="<?php echo $r['movimento_id']; ?>">
                <input type="hidden" name="importo_lordo" value="<?php echo $r['importo_lordo']; ?>">
                <input type="hidden" name="imponibile_ritenuta" value="<?php echo $r['imponibile_ritenuta']; ?>">
                <input type="hidden" name="aliquota" value="<?php echo $r['aliquota']; ?>">
                <input type="hidden" name="codice_tributo" value="<?php echo h($r['codice_tributo']); ?>">
                <input type="hidden" name="causale_pagamento" value="<?php echo h($r['causale_pagamento']); ?>">
                <input type="hidden" name="data_fattura" value="<?php echo h($r['data_fattura']); ?>">
                <input type="hidden" name="numero_fattura" value="<?php echo h($r['numero_fattura']); ?>">
                <input type="hidden" name="data_pagamento_fattura" value="<?php echo h($r['data_pagamento_fattura']); ?>">
                <input type="hidden" name="data_versamento" value="<?php echo date('Y-m-d'); ?>">
                <input type="hidden" name="stato" value="versata">
                <button type="submit" class="btn btn-sm btn-success" title="Segna come versata">Versata</button>
            </form>
            <?php endif; ?>
            <?php if (user_can('fiscale', 'scrittura')): ?>
            <form method="post" class="d-inline" onsubmit="return confirm('Eliminare?')">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?php echo $r['id']; ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger">Elimina</button>
            </form>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php if (empty($ritenute)): ?><p class="text-muted">Nessuna ritenuta registrata.</p><?php endif; ?>

<a href="<?php echo url('/admin/fiscale.php'); ?>" class="btn btn-secondary mt-3">Torna alla dashboard fiscale</a>
<?php include __DIR__ . '/../includes/footer.php'; ?>
