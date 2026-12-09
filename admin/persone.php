<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Helpers.php';
require_once __DIR__ . '/../app/Persone.php';
require_login();
require_admin();
require_permission('persone', 'lettura');

$msg = $_GET['msg'] ?? '';
if ($msg === 'eliminata') $msg = 'Persona eliminata.';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {
    require_permission('persone', 'scrittura');
    $nome = trim($_POST['nome'] ?? '');
    $cognome = trim($_POST['cognome'] ?? '');
    if ($nome !== '' && $cognome !== '') {
        if (create_persona($_POST)) {
            $msg = 'Persona creata con successo.';
            audit_log('create', 'persone', null, $cognome . ' ' . $nome);
        } else {
            $msg = 'Errore nella creazione della persona.';
        }
    } else {
        $msg = 'Nome e cognome sono obbligatori.';
    }
}

global $pdo;

/**
 * Persone non ha condominio_id: una persona e' raggiungibile dal tenant
 * se e' collegata (unita_persone) a unita di condomini dello studio,
 * e' fornitore di ritenute dello studio, oppure non e' collegata ad
 * alcun condominio (orfana). super_admin/single-studio -> sempre true.
 */
function persona_accessible(int $personaId): bool
{
    if (is_super_admin()) return true;
    $ids = get_tenant_condomini_ids();
    if ($ids === null) return true;
    if (!$ids) return false;
    global $pdo;
    $in = implode(',', array_map('intval', $ids));
    $pid = (int)$personaId;
    if ((int)$pdo->query("SELECT COUNT(*) FROM unita_persone up JOIN unita_immobiliari ui ON ui.id = up.unita_id WHERE up.persona_id = $pid AND ui.condominio_id IN ($in)")->fetchColumn() > 0) return true;
    if ((int)$pdo->query("SELECT COUNT(*) FROM ritenute r WHERE r.fornitore_id = $pid AND r.condominio_id IN ($in)")->fetchColumn() > 0) return true;
    $anyLink = (int)$pdo->query("SELECT COUNT(*) FROM unita_persone up JOIN unita_immobiliari ui ON ui.id = up.unita_id WHERE up.persona_id = $pid")->fetchColumn();
    $anyRit = (int)$pdo->query("SELECT COUNT(*) FROM ritenute r WHERE r.fornitore_id = $pid")->fetchColumn();
    return $anyLink === 0 && $anyRit === 0;
}

$search = trim($_GET['q'] ?? '');
$tenantIds = get_tenant_condomini_ids();
if ($tenantIds === null) {
    $persone = get_persone();
} else {
    // Tenant: persone collegate a condomini dello studio, fornitori di
    // ritenute dello studio, oppure orfane (non collegate ad alcun condominio)
    $orphanCond = "NOT EXISTS (SELECT 1 FROM unita_persone up2 JOIN unita_immobiliari ui2 ON ui2.id = up2.unita_id WHERE up2.persona_id = p.id)
                   AND NOT EXISTS (SELECT 1 FROM ritenute r2 WHERE r2.fornitore_id = p.id)";
    if ($tenantIds) {
        $in = implode(',', array_map('intval', $tenantIds));
        $persone = $pdo->query("SELECT p.* FROM persone p WHERE p.deleted_at IS NULL AND (
            EXISTS (SELECT 1 FROM unita_persone up JOIN unita_immobiliari ui ON ui.id = up.unita_id WHERE up.persona_id = p.id AND ui.condominio_id IN ($in))
            OR EXISTS (SELECT 1 FROM ritenute r WHERE r.fornitore_id = p.id AND r.condominio_id IN ($in))
            OR ($orphanCond)
        ) ORDER BY p.cognome ASC, p.nome ASC")->fetchAll(PDO::FETCH_ASSOC);
    } else {
        // Studio senza condomini: restano raggiungibili solo le orfane
        $persone = $pdo->query("SELECT p.* FROM persone p WHERE p.deleted_at IS NULL AND $orphanCond ORDER BY p.cognome ASC, p.nome ASC")->fetchAll(PDO::FETCH_ASSOC);
    }
}
if ($search !== '') {
    $persone = array_filter($persone, function($p) use ($search) {
        $hay = strtolower($p['nome'].' '.$p['cognome'].' '.($p['codice_fiscale'] ?? '').' '.($p['email'] ?? '').' '.($p['ragione_sociale'] ?? ''));
        return str_contains($hay, strtolower($search));
    });
}
include __DIR__ . '/../includes/header.php';
?>
<h2>Anagrafiche Persone</h2>
<?php render_studio_switcher(); ?>
<?php if ($msg): ?><div class="alert alert-info"><?php echo h($msg); ?></div><?php endif; ?>

<form method="get" class="mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-md-4"><input name="q" class="form-control" placeholder="Cerca per nome, cognome, CF, email..." value="<?php echo h($search); ?>"></div>
        <div class="col-auto"><button class="btn btn-primary">Cerca</button></div>
        <?php if ($search): ?><div class="col-auto"><a href="persone.php" class="btn btn-secondary">Reset</a></div><?php endif; ?>
    </div>
</form>

<div class="row">
    <div class="col-md-8">
        <h4>Elenco Persone (<?php echo count($persone); ?>)</h4>
        <table class="table table-bordered table-striped">
            <thead>
                <tr><th>ID</th><th>Cognome</th><th>Nome</th><th>Tipo</th><th>Codice Fiscale</th><th>Email</th><th>Azioni</th></tr>
            </thead>
            <tbody>
                <?php foreach ($persone as $p): ?>
                <tr>
                    <td><?php echo (int)$p['id']; ?></td>
                    <td><?php echo h($p['cognome']); ?></td>
                    <td><?php echo h($p['nome']); ?></td>
                    <td><?php echo h($p['tipo']); ?></td>
                    <td><?php echo h($p['codice_fiscale'] ?? ''); ?></td>
                    <td><?php echo h($p['email'] ?? ''); ?></td>
                    <td><a href="persona-detail.php?id=<?php echo (int)$p['id']; ?>" class="btn btn-sm btn-primary">Dettaglio</a></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="col-md-4">
        <h4>Aggiungi Persona</h4>
        <form method="post">
            <?php echo csrf_field(); ?>
            <div class="mb-2"><label class="form-label">Nome*</label><input type="text" class="form-control" name="nome" required></div>
            <div class="mb-2"><label class="form-label">Cognome*</label><input type="text" class="form-control" name="cognome" required></div>
            <div class="mb-2"><label class="form-label">Tipo</label>
                <select name="tipo" class="form-select">
                    <option value="persona">Persona</option>
                    <option value="azienda">Azienda</option>
                    <option value="fornitore">Fornitore</option>
                </select>
            </div>
            <div class="mb-2"><label class="form-label">Ragione Sociale</label><input type="text" class="form-control" name="ragione_sociale"></div>
            <div class="mb-2"><label class="form-label">Codice Fiscale</label><input type="text" class="form-control" name="codice_fiscale"></div>
            <div class="mb-2"><label class="form-label">Partita IVA</label><input type="text" class="form-control" name="partita_iva"></div>
            <div class="mb-2"><label class="form-label">Email</label><input type="email" class="form-control" name="email"></div>
            <div class="mb-2"><label class="form-label">PEC</label><input type="email" class="form-control" name="pec"></div>
            <div class="mb-2"><label class="form-label">Telefono</label><input type="text" class="form-control" name="telefono"></div>
            <div class="mb-2"><label class="form-label">Indirizzo</label><input type="text" class="form-control" name="indirizzo"></div>
            <div class="mb-2"><label class="form-label">Note</label><textarea class="form-control" name="note"></textarea></div>
            <button type="submit" class="btn btn-primary">Crea</button>
        </form>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
