<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Helpers.php';
require_once __DIR__ . '/../app/Assemblee.php';
require_once __DIR__ . '/../app/Persone.php';
require_once __DIR__ . '/../app/UnitaImmobiliari.php';
require_once __DIR__ . '/../app/UnitaPersone.php';
require_login();
require_admin();
require_permission('assemblee', 'lettura');

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$assemblea = Assemblee::find($id);
if (!$assemblea) { echo 'Assemblea non trovata.'; exit; }
require_condominio_access((int)$assemblea['condominio_id']);

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {
    require_permission('assemblee', 'scrittura');
    $azione = $_POST['azione'] ?? '';
    if ($azione === 'aggiorna') {
        Assemblee::update($id, $_POST);
        $msg = 'Assemblea aggiornata.';
        $assemblea = Assemblee::find($id);
        audit_log('update', 'assemblee', $id);
    } elseif ($azione === 'presenza') {
        $personaId = (int)$_POST['persona_id'];
        $unitaIdPres = !empty($_POST['unita_id']) ? (int)$_POST['unita_id'] : null;
        $delegatoDa = !empty($_POST['delegato_da']) ? (int)$_POST['delegato_da'] : null;
        $mill = (float)($_POST['millesimi'] ?? 0);
        // Validazione lato model: persona/delegante/unita devono appartenere
        // al condominio; delega rifiutata se il delegante e' gia' presente.
        $ok = Assemblee::salvaPresenza($id, $personaId, $unitaIdPres, isset($_POST['presente']), $delegatoDa, $mill);
        $msg = $ok ? 'Presenza aggiornata.' : 'Errore: persona, unita o delegante non validi per questo condominio (o delegante gia presente).';
    } elseif ($azione === 'elimina') {
        Assemblee::delete($id);
        header('Location: assemblee.php?msg=eliminata');
        exit;
    }
}

$presenze = Assemblee::getPresenze($id);
$totMillesimi = Assemblee::totaleMillesimiPresenti($id);
$unitaCond = get_unita((int)$assemblea['condominio_id']);
$persone = get_persone();

// Quorum: totale millesimi di proprieta del condominio
$stmtTotMill = $pdo->prepare("SELECT COALESCE(SUM(millesimi_proprieta),0) FROM unita_immobiliari WHERE condominio_id = :cid AND status = 'active' AND deleted_at IS NULL");
$stmtTotMill->execute(['cid' => (int)$assemblea['condominio_id']]);
$totMillCondominio = (float)$stmtTotMill->fetchColumn();
$quorumPct = $totMillCondominio > 0 ? round($totMillesimi / $totMillCondominio * 100, 2) : 0;

// Mappe JS per prefill millesimi
$unitaMill = [];
foreach ($unitaCond as $u) { $unitaMill[(int)$u['id']] = (float)$u['millesimi_proprieta']; }
$personaUnita = [];
$stmtPU = $pdo->prepare("SELECT up.persona_id, up.unita_id FROM unita_persone up JOIN unita_immobiliari ui ON ui.id = up.unita_id WHERE ui.condominio_id = :cid AND ui.deleted_at IS NULL");
$stmtPU->execute(['cid' => (int)$assemblea['condominio_id']]);
foreach ($stmtPU->fetchAll(PDO::FETCH_ASSOC) as $pu) { $personaUnita[(int)$pu['persona_id']] = (int)$pu['unita_id']; }

include __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h2><?php echo h($assemblea['titolo']); ?> - <?php echo h($assemblea['condominio_nome']); ?></h2>
    <div>
        <?php if (user_can('assemblee', 'scrittura')): ?>
        <form method="post" class="d-inline" onsubmit="return confirm('Eliminare?')">
            <?php echo csrf_field(); ?><input type="hidden" name="azione" value="elimina">
            <button class="btn btn-danger btn-sm">Elimina</button>
        </form>
        <?php endif; ?>
        <a href="stampa-convocazione.php?id=<?php echo $id; ?>" class="btn btn-outline-info btn-sm" target="_blank">Stampa Convocazione</a>
        <a href="stampa-verbale.php?id=<?php echo $id; ?>" class="btn btn-outline-info btn-sm" target="_blank">Stampa Verbale</a>
        <a href="assemblee.php" class="btn btn-outline-secondary btn-sm">Indietro</a>
    </div>
</div>
<?php if ($msg): ?><div class="alert alert-info"><?php echo h($msg); ?></div><?php endif; ?>

<div class="row">
<div class="col-md-5">
    <h4>Dati assemblea</h4>
    <?php if (user_can('assemblee', 'scrittura')): ?>
    <form method="post">
        <?php echo csrf_field(); ?><input type="hidden" name="azione" value="aggiorna">
        <div class="mb-2"><label class="form-label">Titolo*</label><input name="titolo" class="form-control" value="<?php echo h($assemblea['titolo']); ?>" required></div>
        <div class="mb-2"><label class="form-label">1a convocazione</label><input type="datetime-local" name="data_prima_convocazione" class="form-control" value="<?php echo h(str_replace(' ','T',$assemblea['data_prima_convocazione'] ?? '')); ?>"></div>
        <div class="mb-2"><label class="form-label">2a convocazione*</label><input type="datetime-local" name="data_seconda_convocazione" class="form-control" value="<?php echo h(str_replace(' ','T',$assemblea['data_seconda_convocazione'])); ?>" required></div>
        <div class="mb-2"><label class="form-label">Luogo</label><input name="luogo" class="form-control" value="<?php echo h($assemblea['luogo'] ?? ''); ?>"></div>
        <div class="mb-2"><label class="form-label">Stato</label>
        <select name="stato" class="form-select">
            <?php foreach (['bozza','convocata','svolta','annullata'] as $s): ?>
            <option value="<?php echo $s; ?>" <?php echo $assemblea['stato']===$s?'selected':''; ?>><?php echo ucfirst($s); ?></option>
            <?php endforeach; ?>
        </select></div>
        <div class="mb-2"><label class="form-label">Ordine del giorno*</label><textarea name="ordine_giorno" class="form-control" rows="4" required><?php echo h($assemblea['ordine_giorno']); ?></textarea></div>
        <div class="mb-2"><label class="form-label">Verbale</label><textarea name="verbale" class="form-control" rows="4"><?php echo h($assemblea['verbale'] ?? ''); ?></textarea></div>
        <button class="btn btn-primary">Salva</button>
    </form>
    <?php else: ?>
    <div class="card"><div class="card-body">
        <p><strong>1a convocazione:</strong> <?php echo h($assemblea['data_prima_convocazione'] ?? '-'); ?></p>
        <p><strong>2a convocazione:</strong> <?php echo h($assemblea['data_seconda_convocazione']); ?></p>
        <p><strong>Luogo:</strong> <?php echo h($assemblea['luogo'] ?? '-'); ?></p>
        <p><strong>Stato:</strong> <?php echo stato_badge($assemblea['stato']); ?></p>
        <p class="mb-0"><strong>Ordine del giorno:</strong><br><?php echo nl2br(h($assemblea['ordine_giorno'])); ?></p>
    </div></div>
    <?php endif; ?>
</div>
<div class="col-md-7">
    <h4>Presenze</h4>
    <p>Quorum millesimi presenti: <strong><?php echo number_format($totMillesimi,4,',','.'); ?></strong> / 1000
        &mdash; <strong><?php echo number_format($quorumPct,2,',','.'); ?>%</strong> del totale millesimi di proprieta del condominio (<?php echo number_format($totMillCondominio,4,',','.'); ?>)</p>

    <?php if ($presenze): ?>
    <table class="table table-sm table-striped mb-3">
    <thead><tr><th>Persona</th><th>Unita</th><th>Presente</th><th>Delegato da</th><th>Millesimi</th></tr></thead>
    <tbody>
    <?php foreach ($presenze as $pr): ?>
    <tr>
        <td><?php echo h(($pr['ragione_sociale'] ?? '') ?: ($pr['cognome'].' '.$pr['nome'])); ?></td>
        <td><?php echo $pr['unita_id'] ? h('Sc.'.($pr['scala'] ?? '-').' P.'.($pr['piano'] ?? '-').' Int.'.($pr['interno'] ?? '-')) : '-'; ?></td>
        <td><?php echo $pr['presente'] ? '<span class="badge bg-success">Si</span>' : '<span class="badge bg-secondary">No</span>'; ?></td>
        <td><?php echo $pr['delegante_cognome'] ? h($pr['delegante_cognome'].' '.$pr['delegante_nome']) : '-'; ?></td>
        <td><?php echo number_format((float)$pr['millesimi_presenti'],4,',','.'); ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
    </table>
    <?php endif; ?>

    <?php if (user_can('assemblee', 'scrittura')): ?>
    <h5>Registra presenza</h5>
    <form method="post" class="row g-2">
        <?php echo csrf_field(); ?><input type="hidden" name="azione" value="presenza">
        <div class="col-md-3"><label class="form-label">Persona*</label>
        <select name="persona_id" id="pres_persona" class="form-select" required><option value="">Seleziona...</option>
            <?php foreach ($persone as $p): ?><option value="<?php echo (int)$p['id']; ?>"><?php echo h($p['cognome'].' '.$p['nome']); ?></option><?php endforeach; ?>
        </select></div>
        <div class="col-md-3"><label class="form-label">Unita</label>
        <select name="unita_id" id="pres_unita" class="form-select"><option value="">-</option>
            <?php foreach ($unitaCond as $u): ?><option value="<?php echo (int)$u['id']; ?>"><?php echo h('Sc.'.$u['scala'].' P.'.$u['piano'].' Int.'.$u['interno']); ?></option><?php endforeach; ?>
        </select></div>
        <div class="col-md-3"><label class="form-label">Delegato da</label>
        <select name="delegato_da" id="pres_delegato" class="form-select"><option value="">-</option>
            <?php foreach ($persone as $p): ?><option value="<?php echo (int)$p['id']; ?>"><?php echo h($p['cognome'].' '.$p['nome']); ?></option><?php endforeach; ?>
        </select></div>
        <div class="col-md-2"><label class="form-label">Millesimi</label><input type="number" step="0.0001" name="millesimi" id="pres_millesimi" class="form-control" value="0"></div>
        <div class="col-md-2">
            <div class="form-check mt-4"><input class="form-check-input" type="checkbox" name="presente" id="presente" checked><label class="form-check-label" for="presente">Presente</label></div>
        </div>
        <div class="col-auto align-self-end"><button class="btn btn-primary">Salva</button></div>
    </form>
    <script>
    (function(){
        var unitaMill = <?php echo json_encode($unitaMill); ?>;
        var personaUnita = <?php echo json_encode($personaUnita); ?>;
        var selPersona = document.getElementById('pres_persona');
        var selUnita = document.getElementById('pres_unita');
        var selDelegato = document.getElementById('pres_delegato');
        var inpMill = document.getElementById('pres_millesimi');
        function aggiornaMillesimi() {
            var uid = selUnita.value;
            var del = selDelegato.value;
            if (del && personaUnita[del]) {
                uid = personaUnita[del];
                selUnita.value = uid;
            }
            inpMill.value = (uid && unitaMill[uid] !== undefined) ? unitaMill[uid] : 0;
        }
        selUnita.addEventListener('change', aggiornaMillesimi);
        selDelegato.addEventListener('change', aggiornaMillesimi);
        selPersona.addEventListener('change', function() {
            var uid = personaUnita[this.value];
            if (uid && !selUnita.value) { selUnita.value = uid; }
            aggiornaMillesimi();
        });
    })();
    </script>
    <?php endif; ?>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
