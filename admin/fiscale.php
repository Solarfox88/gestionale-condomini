<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Helpers.php';
require_once __DIR__ . '/../app/Condomini.php';
require_once __DIR__ . '/../app/RitenuteFiscali.php';
require_once __DIR__ . '/../app/ScadenzeFiscali.php';
require_login();
require_admin();
require_permission('fiscale', 'lettura');

$anno = (int)($_GET['anno'] ?? date('Y'));
$condominioId = !empty($_GET['condominio_id']) ? (int)$_GET['condominio_id'] : null;

$totali = RitenuteFiscali::totaliPerAnno($anno, $condominioId);
$scaduteFiscali = ScadenzeFiscali::scadute();
$prossimeScadenze = ScadenzeFiscali::prossime(10);
$condomini = get_condomini();

include __DIR__ . '/../includes/header.php';
?>
<h2>Dashboard Fiscale — <?php echo $anno; ?></h2>
<p class="text-muted"><em>Avvertenza: questo strumento aiuta la preparazione dei dati fiscali. Non sostituisce il consulente fiscale.</em></p>

<form method="get" class="row g-2 mb-4">
    <div class="col-auto">
        <select name="anno" class="form-select">
            <?php for ($y = date('Y'); $y >= date('Y') - 5; $y--): ?>
            <option value="<?php echo $y; ?>" <?php echo $y === $anno ? 'selected' : ''; ?>><?php echo $y; ?></option>
            <?php endfor; ?>
        </select>
    </div>
    <div class="col-auto">
        <select name="condominio_id" class="form-select">
            <option value="">Tutti i condomini</option>
            <?php foreach ($condomini as $cond): ?>
            <option value="<?php echo $cond['id']; ?>" <?php echo $condominioId == $cond['id'] ? 'selected' : ''; ?>><?php echo h($cond['nome']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto"><button type="submit" class="btn btn-primary">Filtra</button></div>
</form>

<div class="row mb-4">
    <div class="col-md-3"><div class="card text-center"><div class="card-body"><h5 class="card-title"><?php echo (int)$totali['num_ritenute']; ?></h5><p class="card-text">Ritenute registrate</p></div></div></div>
    <div class="col-md-3"><div class="card text-center"><div class="card-body"><h5 class="card-title">&euro; <?php echo number_format((float)$totali['totale_ritenute'], 2, ',', '.'); ?></h5><p class="card-text">Totale ritenute</p></div></div></div>
    <div class="col-md-3"><div class="card text-center bg-warning text-dark"><div class="card-body"><h5 class="card-title">&euro; <?php echo number_format((float)$totali['da_versare'], 2, ',', '.'); ?></h5><p class="card-text">Da versare</p></div></div></div>
    <div class="col-md-3"><div class="card text-center bg-success text-white"><div class="card-body"><h5 class="card-title">&euro; <?php echo number_format((float)$totali['versate'], 2, ',', '.'); ?></h5><p class="card-text">Versate</p></div></div></div>
</div>

<div class="row mb-4">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header bg-danger text-white">Scadenze fiscali scadute</div>
            <div class="card-body">
                <?php if (empty($scaduteFiscali)): ?>
                <p class="text-muted">Nessuna scadenza scaduta.</p>
                <?php else: ?>
                <table class="table table-sm">
                    <thead><tr><th>Scadenza</th><th>Tipo</th><th>Descrizione</th><th>Condominio</th></tr></thead>
                    <tbody>
                    <?php foreach ($scaduteFiscali as $s): ?>
                    <tr><td><?php echo h($s['data_scadenza']); ?></td><td><?php echo h($s['tipo']); ?></td><td><?php echo h($s['descrizione']); ?></td><td><?php echo h($s['condominio_nome'] ?? 'Generale'); ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card">
            <div class="card-header">Prossime scadenze</div>
            <div class="card-body">
                <?php if (empty($prossimeScadenze)): ?>
                <p class="text-muted">Nessuna scadenza imminente.</p>
                <?php else: ?>
                <table class="table table-sm">
                    <thead><tr><th>Scadenza</th><th>Tipo</th><th>Descrizione</th><th>Condominio</th></tr></thead>
                    <tbody>
                    <?php foreach ($prossimeScadenze as $s): ?>
                    <tr><td><?php echo h($s['data_scadenza']); ?></td><td><?php echo h($s['tipo']); ?></td><td><?php echo h($s['descrizione']); ?></td><td><?php echo h($s['condominio_nome'] ?? 'Generale'); ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-4"><a href="<?php echo url('/admin/ritenute.php'); ?>" class="btn btn-outline-primary w-100 mb-2">Ritenute d'acconto</a></div>
    <div class="col-md-4"><a href="<?php echo url('/admin/f24.php'); ?>" class="btn btn-outline-primary w-100 mb-2">Prospetti F24</a></div>
    <div class="col-md-4"><a href="<?php echo url('/admin/cu.php'); ?>" class="btn btn-outline-primary w-100 mb-2">CU / 770</a></div>
</div>
<div class="row mt-2">
    <div class="col-md-4"><a href="<?php echo url('/admin/scadenze-fiscali.php'); ?>" class="btn btn-outline-secondary w-100 mb-2">Scadenziario fiscale</a></div>
    <div class="col-md-4"><a href="<?php echo url('/admin/fornitori-fiscale.php'); ?>" class="btn btn-outline-secondary w-100 mb-2">Anagrafica fiscale fornitori</a></div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
