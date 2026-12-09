<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Helpers.php';
require_once __DIR__ . '/../app/Movimenti.php';
require_once __DIR__ . '/../app/Condomini.php';
require_once __DIR__ . '/../app/Esercizi.php';
require_once __DIR__ . '/../app/CategorieSpesa.php';
require_once __DIR__ . '/../app/Persone.php';
require_once __DIR__ . '/../app/UnitaImmobiliari.php';
require_login();
require_admin();
require_permission('movimenti', 'lettura');

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {
    require_permission('movimenti', 'scrittura');
    $azione = $_POST['azione'] ?? 'crea';
    if ($azione === 'crea') {
        require_condominio_access((int)($_POST['condominio_id'] ?? 0));
        if (!empty($_POST['esercizio_id']) && Esercizi::isChiuso((int)$_POST['esercizio_id'])) {
            $msg = 'Impossibile: l\'esercizio selezionato e chiuso.';
        } else {
            $id = Movimenti::create($_POST);
            $msg = $id ? 'Movimento registrato.' : 'Errore.';
            if ($id) audit_log('create', 'movimenti', (int)$id);
        }
    } elseif ($azione === 'modifica') {
        $mov = Movimenti::find((int)($_POST['id'] ?? 0));
        if (!$mov) {
            $msg = 'Movimento non trovato.';
        } else {
            require_condominio_access((int)$mov['condominio_id']);
            if (Esercizi::isChiuso((int)$mov['esercizio_id'])) {
                $msg = 'Impossibile: l\'esercizio collegato e chiuso.';
            } else {
                $data = array_merge($mov, $_POST);
                $ok = Movimenti::update((int)($_POST['id'] ?? 0), $data);
                if ($ok) audit_log('update', 'movimenti', (int)($_POST['id'] ?? 0));
                $msg = $ok ? 'Movimento aggiornato.' : 'Errore.';
            }
        }
    } elseif ($azione === 'elimina') {
        $mov = Movimenti::find((int)($_POST['id'] ?? 0));
        if ($mov) require_condominio_access((int)$mov['condominio_id']);
        if ($mov && Esercizi::isChiuso((int)$mov['esercizio_id'])) {
            $msg = 'Impossibile: l\'esercizio collegato e chiuso.';
        } else {
            $ok = $mov && Movimenti::delete((int)($_POST['id'] ?? 0));
            if ($ok) audit_log('soft_delete', 'movimenti', (int)($_POST['id'] ?? 0), 'Movimento archiviato');
            $msg = $ok ? 'Movimento archiviato.' : 'Errore.';
        }
    }
}

$filters = [];
if (!empty($_GET['condominio_id'])) $filters['condominio_id'] = (int)$_GET['condominio_id'];
if (!empty($_GET['esercizio_id'])) $filters['esercizio_id'] = (int)$_GET['esercizio_id'];
if (!empty($_GET['tipo'])) $filters['tipo'] = $_GET['tipo'];
$movimenti = Movimenti::all($filters);
$condomini = get_condomini();
$esercizi = Esercizi::all();
$categorie = CategorieSpesa::all();
$persone = get_persone();
$unitaAll = get_unita();

global $pdo;
// Saldo progressivo: calcolato SOLO sui movimenti del condominio
// selezionato, in ordine cronologico e ignorando i filtri tipo/esercizio;
// senza condominio selezionato la colonna saldo non ha senso (non si
// aggregano mai saldi di condomini diversi).
$saldiMap = [];
if (!empty($filters['condominio_id'])) {
    $stmtSaldo = $pdo->prepare("SELECT id, tipo, importo FROM movimenti WHERE condominio_id=:cid AND deleted_at IS NULL ORDER BY data_movimento ASC, id ASC");
    $stmtSaldo->execute(['cid' => (int)$filters['condominio_id']]);
    $saldoRun = 0.0;
    foreach ($stmtSaldo->fetchAll(PDO::FETCH_ASSOC) as $sm) {
        $saldoRun += ($sm['tipo'] === 'entrata' ? (float)$sm['importo'] : -(float)$sm['importo']);
        $saldiMap[(int)$sm['id']] = $saldoRun;
    }
}

// Mappa persona_id -> condomini di appartenenza (via unita_persone) per il
// filtro client-side della select Persona.
$personeCondomini = [];
foreach ($pdo->query('SELECT up.persona_id, u.condominio_id FROM unita_persone up JOIN unita_immobiliari u ON u.id=up.unita_id')->fetchAll(PDO::FETCH_ASSOC) as $pc) {
    $personeCondomini[(int)$pc['persona_id']][] = (int)$pc['condominio_id'];
}
include __DIR__ . '/../includes/header.php';
?>
<h2>Movimenti / Prima Nota</h2>
<?php if ($msg): ?><div class="alert alert-info"><?php echo h($msg); ?></div><?php endif; ?>

<form method="get" class="mb-3">
<div class="row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label">Condominio</label>
    <select name="condominio_id" class="form-select" onchange="this.form.submit()">
        <option value="">Tutti</option>
        <?php foreach ($condomini as $c): ?><option value="<?php echo (int)$c['id']; ?>" <?php echo ($filters['condominio_id'] ?? '')==$c['id']?'selected':''; ?>><?php echo h($c['nome']); ?></option><?php endforeach; ?>
    </select></div>
    <div class="col-md-3"><label class="form-label">Esercizio</label>
    <select name="esercizio_id" class="form-select" onchange="this.form.submit()">
        <option value="">Tutti</option>
        <?php foreach ($esercizi as $e): ?><option value="<?php echo (int)$e['id']; ?>" <?php echo ($filters['esercizio_id'] ?? '')==$e['id']?'selected':''; ?>><?php echo h($e['nome'].' - '.$e['condominio_nome']); ?></option><?php endforeach; ?>
    </select></div>
    <div class="col-md-2"><label class="form-label">Tipo</label>
    <select name="tipo" class="form-select" onchange="this.form.submit()">
        <option value="">Tutti</option>
        <option value="entrata" <?php echo ($filters['tipo'] ?? '')==='entrata'?'selected':''; ?>>Entrata</option>
        <option value="uscita" <?php echo ($filters['tipo'] ?? '')==='uscita'?'selected':''; ?>>Uscita</option>
    </select></div>
    <div class="col-auto"><a href="movimenti.php" class="btn btn-secondary">Reset</a></div>
</div>
</form>

<?php
$totEntrate = 0; $totUscite = 0;
foreach ($movimenti as $m) { if ($m['tipo']==='entrata') $totEntrate += (float)$m['importo']; else $totUscite += (float)$m['importo']; }
?>
<div class="mb-3">
<span class="badge bg-success">Entrate: &euro; <?php echo format_euro($totEntrate); ?></span>
<span class="badge bg-danger">Uscite: &euro; <?php echo format_euro($totUscite); ?></span>
<span class="badge bg-primary">Saldo: &euro; <?php echo format_euro($totEntrate - $totUscite); ?></span>
</div>

<div class="row">
<div class="col-md-8">
<div class="table-responsive">
<table class="table table-bordered table-striped table-sm">
<thead><tr><th>Data</th><th>Condominio</th><th>Tipo</th><th>Categoria</th><th>Descrizione</th><th>Persona</th><th class="text-end">Importo</th><th class="text-end">Saldo</th><th></th></tr></thead>
<tbody>
<?php foreach ($movimenti as $m): ?>
<tr>
    <td><?php echo h($m['data_movimento']); ?></td>
    <td><?php echo h($m['condominio_nome']); ?></td>
    <td><?php echo $m['tipo']==='entrata' ? '<span class="text-success">Entrata</span>' : '<span class="text-danger">Uscita</span>'; ?></td>
    <td><?php echo h($m['categoria_nome'] ?? '-'); ?></td>
    <td><?php echo h($m['descrizione']); ?></td>
    <td><?php echo h(trim(($m['persona_cognome'] ?? '').' '.($m['persona_nome'] ?? ''))); ?></td>
    <td class="text-end">&euro; <?php echo format_euro((float)$m['importo']); ?></td>
    <td class="text-end"><?php echo isset($saldiMap[(int)$m['id']]) ? '&euro; ' . format_euro($saldiMap[(int)$m['id']]) : '<span class="text-muted">-</span>'; ?></td>
    <td>
        <?php if (user_can('movimenti', 'scrittura')): ?>
        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal<?php echo (int)$m['id']; ?>">Modifica</button>
        <form method="post" class="d-inline" onsubmit="return confirm('Eliminare?')">
            <?php echo csrf_field(); ?><input type="hidden" name="azione" value="elimina"><input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
            <button class="btn btn-sm btn-outline-danger">&times;</button>
        </form>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>

<?php // Modali di modifica fuori dalla tabella (markup valido).
if (user_can('movimenti', 'scrittura')):
foreach ($movimenti as $m): ?>
<div class="modal fade" id="editModal<?php echo (int)$m['id']; ?>" tabindex="-1">
<div class="modal-dialog"><div class="modal-content"><form method="post">
    <?php echo csrf_field(); ?><input type="hidden" name="azione" value="modifica"><input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
    <input type="hidden" name="condominio_id" value="<?php echo (int)$m['condominio_id']; ?>">
    <input type="hidden" name="esercizio_id" value="<?php echo (int)$m['esercizio_id']; ?>">
    <div class="modal-header"><h5 class="modal-title">Modifica movimento #<?php echo (int)$m['id']; ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <div class="mb-2"><label class="form-label">Tipo*</label>
        <select name="tipo" class="form-select" required>
            <option value="uscita" <?php echo $m['tipo']==='uscita'?'selected':''; ?>>Uscita</option>
            <option value="entrata" <?php echo $m['tipo']==='entrata'?'selected':''; ?>>Entrata</option>
        </select></div>
        <div class="mb-2"><label class="form-label">Categoria</label>
        <select name="categoria_id" class="form-select">
            <option value="">Nessuna</option>
            <?php foreach ($categorie as $cat): ?><option value="<?php echo (int)$cat['id']; ?>" <?php echo (int)$m['categoria_id']===(int)$cat['id']?'selected':''; ?>><?php echo h($cat['nome']); ?></option><?php endforeach; ?>
        </select></div>
        <div class="mb-2"><label class="form-label">Persona/Fornitore</label>
        <select name="persona_id" class="form-select sel-filter-condominio">
            <option value="">Nessuna</option>
            <?php foreach ($persone as $p): ?><option value="<?php echo (int)$p['id']; ?>" data-condomini="<?php echo h(implode(',', $personeCondomini[(int)$p['id']] ?? [])); ?>" <?php echo (int)$m['persona_id']===(int)$p['id']?'selected':''; ?>><?php echo h($p['cognome'].' '.$p['nome']); ?></option><?php endforeach; ?>
        </select></div>
        <div class="mb-2"><label class="form-label">Unita</label>
        <select name="unita_id" class="form-select sel-filter-condominio">
            <option value="">Nessuna</option>
            <?php foreach ($unitaAll as $u): ?><option value="<?php echo (int)$u['id']; ?>" data-condominio="<?php echo (int)$u['condominio_id']; ?>" <?php echo (int)$m['unita_id']===(int)$u['id']?'selected':''; ?>><?php echo h($u['condominio_nome'].' - Sc.'.$u['scala'].' P.'.$u['piano'].' Int.'.$u['interno']); ?></option><?php endforeach; ?>
        </select></div>
        <div class="mb-2"><label class="form-label">Descrizione*</label><input name="descrizione" class="form-control" value="<?php echo h($m['descrizione']); ?>" required></div>
        <div class="mb-2"><label class="form-label">Importo (&euro;)*</label><input type="number" step="0.01" min="0.01" name="importo" class="form-control" value="<?php echo number_format((float)$m['importo'],2,'.',''); ?>" required></div>
        <div class="mb-2"><label class="form-label">Data*</label><input type="date" name="data_movimento" class="form-control" value="<?php echo h($m['data_movimento']); ?>" required></div>
        <div class="mb-2"><label class="form-label">Metodo pagamento</label><input name="metodo_pagamento" class="form-control" value="<?php echo h($m['metodo_pagamento'] ?? ''); ?>"></div>
        <div class="mb-2"><label class="form-label">Riferimento</label><input name="riferimento" class="form-control" value="<?php echo h($m['riferimento'] ?? ''); ?>"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Salva modifiche</button></div>
</form></div></div>
</div>
<?php endforeach; endif; ?>
</div>
<div class="col-md-4">
<?php if (user_can('movimenti', 'scrittura')): ?>
<h4>Nuovo movimento</h4>
<form method="post">
    <?php echo csrf_field(); ?><input type="hidden" name="azione" value="crea">
    <div class="mb-2"><label class="form-label">Condominio*</label>
    <select name="condominio_id" class="form-select" required id="selMovCondominio">
        <option value="">Seleziona...</option>
        <?php foreach ($condomini as $c): ?><option value="<?php echo (int)$c['id']; ?>"><?php echo h($c['nome']); ?></option><?php endforeach; ?>
    </select></div>
    <div class="mb-2"><label class="form-label">Esercizio*</label>
    <select name="esercizio_id" class="form-select" required id="selMovEsercizio">
        <option value="">Seleziona...</option>
        <?php foreach ($esercizi as $e): ?><option value="<?php echo (int)$e['id']; ?>" data-condominio="<?php echo (int)$e['condominio_id']; ?>"><?php echo h($e['nome'].' - '.$e['condominio_nome']); ?></option><?php endforeach; ?>
    </select></div>
    <div class="mb-2"><label class="form-label">Tipo*</label>
    <select name="tipo" class="form-select" required>
        <option value="uscita">Uscita</option>
        <option value="entrata">Entrata</option>
    </select></div>
    <div class="mb-2"><label class="form-label">Categoria</label>
    <select name="categoria_id" class="form-select">
        <option value="">Nessuna</option>
        <?php foreach ($categorie as $cat): ?><option value="<?php echo (int)$cat['id']; ?>"><?php echo h($cat['nome']); ?></option><?php endforeach; ?>
    </select></div>
    <div class="mb-2"><label class="form-label">Persona/Fornitore</label>
    <select name="persona_id" class="form-select" id="selMovPersona">
        <option value="">Nessuna</option>
        <?php foreach ($persone as $p): ?><option value="<?php echo (int)$p['id']; ?>" data-condomini="<?php echo h(implode(',', $personeCondomini[(int)$p['id']] ?? [])); ?>"><?php echo h($p['cognome'].' '.$p['nome']); ?></option><?php endforeach; ?>
    </select></div>
    <div class="mb-2"><label class="form-label">Unita</label>
    <select name="unita_id" class="form-select" id="selMovUnita">
        <option value="">Nessuna</option>
        <?php foreach ($unitaAll as $u): ?><option value="<?php echo (int)$u['id']; ?>" data-condominio="<?php echo (int)$u['condominio_id']; ?>"><?php echo h($u['condominio_nome'].' - Sc.'.$u['scala'].' P.'.$u['piano'].' Int.'.$u['interno']); ?></option><?php endforeach; ?>
    </select></div>
    <div class="mb-2"><label class="form-label">Descrizione*</label><input name="descrizione" class="form-control" required></div>
    <div class="mb-2"><label class="form-label">Importo (&euro;)*</label><input type="number" step="0.01" min="0.01" name="importo" class="form-control" required></div>
    <div class="mb-2"><label class="form-label">Data*</label><input type="date" name="data_movimento" class="form-control" value="<?php echo date('Y-m-d'); ?>" required></div>
    <div class="mb-2"><label class="form-label">Metodo pagamento</label><input name="metodo_pagamento" class="form-control"></div>
    <div class="mb-2"><label class="form-label">Riferimento</label><input name="riferimento" class="form-control"></div>
    <button class="btn btn-primary">Registra</button>
</form>
<?php endif; ?>
</div>
</div>
<script>
// Filtra le opzioni di una select in base al condominio:
// - data-condominio="N": opzione visibile solo per quel condominio
// - data-condomini="1,5": opzione visibile per uno dei condomini elencati;
//   se l'attributo e' vuoto la persona non e' legata ad alcuna unita' e
//   resta sempre visibile (es. fornitori generici).
function filtraSelectPerCondominio(sel, cid) {
    Array.from(sel.options).forEach(function (o) {
        if (!o.value) return;
        if (o.dataset.condominio !== undefined) {
            o.hidden = (cid !== '' && o.dataset.condominio !== cid);
        } else if (o.dataset.condomini !== undefined) {
            var list = o.dataset.condomini === '' ? [] : o.dataset.condomini.split(',');
            o.hidden = (cid !== '' && list.length > 0 && list.indexOf(cid) === -1);
        }
    });
    if (sel.selectedIndex > 0 && sel.options[sel.selectedIndex].hidden) sel.selectedIndex = 0;
}
(function () {
    var selCond = document.getElementById('selMovCondominio');
    if (selCond) {
        var selEse = document.getElementById('selMovEsercizio');
        var selUni = document.getElementById('selMovUnita');
        var selPer = document.getElementById('selMovPersona');
        function filtra() {
            var cid = selCond.value;
            [selEse, selUni, selPer].forEach(function (sel) { filtraSelectPerCondominio(sel, cid); });
        }
        selCond.addEventListener('change', filtra);
        filtra();
    }
    // Nei modali di modifica il condominio e' fisso (hidden input): filtra
    // le select all'apertura del modale.
    document.addEventListener('show.bs.modal', function (ev) {
        var modal = ev.target;
        var hid = modal.querySelector('input[name="condominio_id"]');
        if (!hid) return;
        modal.querySelectorAll('select.sel-filter-condominio').forEach(function (sel) {
            filtraSelectPerCondominio(sel, hid.value);
        });
    });
})();
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
