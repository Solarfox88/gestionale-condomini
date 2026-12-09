<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Helpers.php';
require_once __DIR__ . '/../app/Condomini.php';
require_once __DIR__ . '/../app/UnitaImmobiliari.php';
require_once __DIR__ . '/../app/Persone.php';
require_once __DIR__ . '/../app/Documenti.php';
require_once __DIR__ . '/../app/Tickets.php';
require_once __DIR__ . '/../app/Rate.php';
require_once __DIR__ . '/../app/Assemblee.php';
require_once __DIR__ . '/../app/Movimenti.php';
require_once __DIR__ . '/../app/Esercizi.php';
require_once __DIR__ . '/../app/Preventivi.php';
require_login();
require_admin();

Rate::aggiornaScadute();

global $pdo;
// Filtro tenant: tutte le KPI aggregano solo i condomini dello studio corrente
$tf = tenant_condomini_filter('c');

// Conteggi via COUNT(*) SQL dedicati (no fetch completo delle tabelle).
$numCondomini = (int)$pdo->query("SELECT COUNT(*) FROM condomini c WHERE 1=1" . $tf)->fetchColumn();
$numUnita = (int)$pdo->query("SELECT COUNT(*) FROM unita_immobiliari u JOIN condomini c ON c.id=u.condominio_id WHERE u.deleted_at IS NULL" . $tf)->fetchColumn();
$tenantIds = get_tenant_condomini_ids();
if ($tenantIds === null) {
    $numPersone = (int)$pdo->query("SELECT COUNT(*) FROM persone WHERE deleted_at IS NULL")->fetchColumn();
} elseif (count($tenantIds) === 0) {
    $numPersone = 0;
} else {
    $in = implode(',', array_map('intval', $tenantIds));
    $numPersone = (int)$pdo->query("SELECT COUNT(DISTINCT p.id) FROM persone p
        JOIN unita_persone up ON up.persona_id = p.id
        JOIN unita_immobiliari u ON u.id = up.unita_id
        WHERE u.condominio_id IN ($in) AND p.deleted_at IS NULL")->fetchColumn();
}

$ticketAperti = $pdo->query("SELECT COUNT(*) FROM ticket t JOIN condomini c ON c.id=t.condominio_id WHERE t.stato NOT IN ('chiuso','risolto','respinto')" . $tf)->fetchColumn();
$rateScadenza = $pdo->query("SELECT COUNT(*) FROM rate r JOIN condomini c ON c.id=r.condominio_id WHERE r.deleted_at IS NULL AND r.stato IN ('da_pagare','parziale') AND r.scadenza <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)" . $tf)->fetchColumn();
// Morosita: stessi filtri della pagina Morosita — rate scadute (scadenza <
// oggi), non pagate, con residuo > 0, non eliminate.
$morositaTot = $pdo->query("SELECT COALESCE(SUM(residuo),0) FROM (
    SELECT r.importo - COALESCE((SELECT SUM(pg.importo) FROM pagamenti pg WHERE pg.rata_id=r.id AND pg.deleted_at IS NULL),0) AS residuo
    FROM rate r JOIN condomini c ON c.id=r.condominio_id
    WHERE r.deleted_at IS NULL AND r.stato <> 'pagata' AND r.scadenza < CURDATE()" . $tf . "
    ) mor WHERE residuo > 0")->fetchColumn();
$saldoMov = $pdo->query("SELECT COALESCE(SUM(CASE WHEN m.tipo='entrata' THEN m.importo ELSE -m.importo END),0) FROM movimenti m JOIN condomini c ON c.id=m.condominio_id WHERE m.deleted_at IS NULL" . $tf)->fetchColumn();

$documentiRecenti = $pdo->query("SELECT d.titolo, d.created_at, c.nome AS condominio_nome FROM documenti d JOIN condomini c ON c.id=d.condominio_id WHERE d.deleted_at IS NULL" . $tf . " ORDER BY d.created_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
$prossimeAssemblee = Assemblee::prossime(20);
$tenantIds = get_tenant_condomini_ids();
if ($tenantIds !== null) {
    $prossimeAssemblee = array_values(array_filter($prossimeAssemblee, function ($a) use ($tenantIds) {
        return in_array((int)$a['condominio_id'], $tenantIds, true);
    }));
}
$prossimeAssemblee = array_slice($prossimeAssemblee, 0, 5);

$eserciziAperti = $pdo->query("SELECT e.id, e.nome, e.stato, c.nome AS condominio_nome FROM esercizi e JOIN condomini c ON c.id=e.condominio_id WHERE e.stato='aperto'" . $tf . " ORDER BY e.data_inizio DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
$numPreventivi = $pdo->query("SELECT COUNT(*) FROM preventivi p JOIN condomini c ON c.id=p.condominio_id WHERE 1=1" . $tf)->fetchColumn();

include __DIR__ . '/../includes/header.php';
?>
<h1>Dashboard Amministratore</h1>
<?php render_studio_switcher(); ?>

<div class="row mb-4">
    <div class="col-md-3 mb-3">
        <div class="card text-bg-primary"><div class="card-body">
            <h5 class="card-title"><?php echo $numCondomini; ?></h5>
            <p class="card-text">Condomini</p>
            <?php if (user_can('condomini', 'lettura')): ?><a href="condomini.php" class="btn btn-sm btn-light">Gestisci</a><?php endif; ?>
        </div></div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card text-bg-info"><div class="card-body">
            <h5 class="card-title"><?php echo $numUnita; ?></h5>
            <p class="card-text">Unita immobiliari</p>
            <?php if (user_can('unita', 'lettura')): ?><a href="unita.php" class="btn btn-sm btn-light">Gestisci</a><?php endif; ?>
        </div></div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card text-bg-success"><div class="card-body">
            <h5 class="card-title"><?php echo $numPersone; ?></h5>
            <p class="card-text">Persone</p>
            <?php if (user_can('persone', 'lettura')): ?><a href="persone.php" class="btn btn-sm btn-light">Gestisci</a><?php endif; ?>
        </div></div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card text-bg-warning"><div class="card-body">
            <h5 class="card-title"><?php echo (int)$ticketAperti; ?></h5>
            <p class="card-text">Ticket aperti</p>
            <?php if (user_can('ticket', 'lettura')): ?><a href="ticket.php" class="btn btn-sm btn-light">Gestisci</a><?php endif; ?>
        </div></div>
    </div>
</div>

<div class="row mb-4">
    <div class="col-md-3 mb-3">
        <div class="card text-bg-danger"><div class="card-body">
            <h5 class="card-title"><?php echo (int)$rateScadenza; ?></h5>
            <p class="card-text">Rate in scadenza (30gg)</p>
            <?php if (user_can('rate', 'lettura')): ?><a href="rate.php" class="btn btn-sm btn-light">Gestisci</a><?php endif; ?>
        </div></div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card text-bg-dark"><div class="card-body">
            <h5 class="card-title">&euro; <?php echo format_euro((float)$morositaTot); ?></h5>
            <p class="card-text">Morosita totale</p>
            <?php if (user_can('pagamenti', 'lettura')): ?><a href="morosita.php" class="btn btn-sm btn-light">Dettagli</a><?php endif; ?>
        </div></div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card text-bg-secondary"><div class="card-body">
            <h5 class="card-title">&euro; <?php echo format_euro((float)$saldoMov); ?></h5>
            <p class="card-text">Saldo movimenti</p>
            <?php if (user_can('movimenti', 'lettura')): ?><a href="movimenti.php" class="btn btn-sm btn-light">Dettagli</a><?php endif; ?>
        </div></div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card"><div class="card-body">
            <h5 class="card-title"><?php echo count($prossimeAssemblee); ?></h5>
            <p class="card-text">Prossime assemblee</p>
            <?php if (user_can('assemblee', 'lettura')): ?><a href="assemblee.php" class="btn btn-sm btn-primary">Gestisci</a><?php endif; ?>
        </div></div>
    </div>
</div>

<div class="row">
    <div class="col-md-6">
        <h4>Documenti recenti</h4>
        <?php if ($documentiRecenti): ?>
        <table class="table table-sm table-striped">
            <thead><tr><th>Titolo</th><th>Condominio</th><th>Data</th></tr></thead>
            <tbody>
            <?php foreach ($documentiRecenti as $d): ?>
            <tr><td><?php echo h($d['titolo']); ?></td><td><?php echo h($d['condominio_nome']); ?></td><td><?php echo h($d['created_at']); ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?><p class="text-muted">Nessun documento recente.</p><?php endif; ?>
    </div>
    <div class="col-md-6">
        <h4>Prossime assemblee</h4>
        <?php if ($prossimeAssemblee): ?>
        <table class="table table-sm table-striped">
            <thead><tr><th>Titolo</th><th>Condominio</th><th>Data</th><th>Stato</th></tr></thead>
            <tbody>
            <?php foreach ($prossimeAssemblee as $a): ?>
            <tr>
                <td><a href="assemblea-detail.php?id=<?php echo (int)$a['id']; ?>"><?php echo h($a['titolo']); ?></a></td>
                <td><?php echo h($a['condominio_nome']); ?></td>
                <td><?php echo h($a['data_seconda_convocazione']); ?></td>
                <td><?php echo stato_badge($a['stato']); ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?><p class="text-muted">Nessuna assemblea in programma.</p><?php endif; ?>
    </div>
</div>

<div class="row mt-4">
    <div class="col-md-6">
        <h4>Esercizi aperti</h4>
        <?php if ($eserciziAperti): ?>
        <table class="table table-sm table-striped">
            <thead><tr><th>Esercizio</th><th>Condominio</th><th>Stato</th><th>Azioni</th></tr></thead>
            <tbody>
            <?php foreach ($eserciziAperti as $ea): ?>
            <tr>
                <td><a href="<?php echo url('/admin/esercizio-detail.php?id=' . (int)$ea['id']); ?>"><?php echo h($ea['nome']); ?></a></td>
                <td><?php echo h($ea['condominio_nome']); ?></td>
                <td><?php echo stato_badge($ea['stato']); ?></td>
                <td>
                    <a href="<?php echo url('/admin/consuntivi.php?esercizio_id=' . (int)$ea['id']); ?>" class="btn btn-outline-info btn-sm">Consuntivo</a>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?><p class="text-muted">Nessun esercizio aperto.</p><?php endif; ?>
    </div>
    <div class="col-md-6">
        <h4>Contabilita</h4>
        <div class="list-group">
            <a href="<?php echo url('/admin/preventivi.php'); ?>" class="list-group-item list-group-item-action d-flex justify-content-between">
                Preventivi <span class="badge bg-primary"><?php echo (int)$numPreventivi; ?></span>
            </a>
            <a href="<?php echo url('/admin/consuntivi.php'); ?>" class="list-group-item list-group-item-action">Consuntivi / Confronto</a>
            <a href="<?php echo url('/admin/esercizi.php'); ?>" class="list-group-item list-group-item-action">Esercizi contabili</a>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
