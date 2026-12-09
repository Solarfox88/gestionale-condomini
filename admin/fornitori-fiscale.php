<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Helpers.php';
require_once __DIR__ . '/../app/FornitoriFiscale.php';
require_login();
require_admin();
require_permission('fiscale', 'lettura');

global $pdo;

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {
    require_permission('fiscale', 'scrittura');
    $personaId = (int)($_POST['persona_id'] ?? 0);
    if ($personaId > 0 && persona_accessible($personaId)) {
        FornitoriFiscale::save($personaId, $_POST);
        audit_log('update', 'fornitori_fiscale', $personaId, 'Dati fiscali aggiornati');
        $msg = 'Dati fiscali aggiornati.';
    } elseif ($personaId > 0) {
        $msg = 'Persona non accessibile per il tuo studio.';
    }
}

// fornitori() applica gia il filtro tenant (EXISTS su unita/ritenute/orfane)
// e il LEFT JOIN su fornitori_fiscale: nessuna query per riga.
$fornitori = FornitoriFiscale::fornitori();

include __DIR__ . '/../includes/header.php';
?>
<h2>Anagrafica Fiscale Fornitori</h2>
<?php if ($msg): ?><div class="alert alert-info"><?php echo h($msg); ?></div><?php endif; ?>

<div class="table-responsive">
<table class="table table-striped table-sm">
    <thead><tr><th>Fornitore</th><th>CF / P.IVA</th><th>Regime</th><th>Aliquota</th><th>Cod.Tributo</th><th>IBAN</th><th>Azioni</th></tr></thead>
    <tbody>
    <?php foreach ($fornitori as $f): ?>
    <tr>
        <td><?php echo h($f['ragione_sociale'] ?: $f['cognome'] . ' ' . $f['nome']); ?></td>
        <td><?php echo h($f['codice_fiscale'] ?? $f['partita_iva'] ?? '—'); ?></td>
        <td><?php echo h($f['regime_fiscale'] ?? '—'); ?></td>
        <td><?php echo h(($f['aliquota_ritenuta'] ?? '—') . '%'); ?></td>
        <td><?php echo h($f['codice_tributo'] ?? '—'); ?></td>
        <td><?php echo h($f['iban'] ?? '—'); ?></td>
        <td>
            <?php if (user_can('fiscale', 'scrittura')): ?>
            <button class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#edit-<?php echo (int)$f['id']; ?>">Modifica</button>
            <?php endif; ?>
        </td>
    </tr>
    <?php if (user_can('fiscale', 'scrittura')): ?>
    <tr class="collapse" id="edit-<?php echo (int)$f['id']; ?>">
        <td colspan="7">
            <form method="post" class="row g-2 p-2">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="persona_id" value="<?php echo (int)$f['id']; ?>">
                <div class="col-md-2">
                    <label class="visually-hidden" for="regime_<?php echo (int)$f['id']; ?>">Regime fiscale</label>
                    <select name="regime_fiscale" id="regime_<?php echo (int)$f['id']; ?>" class="form-select form-select-sm">
                        <?php foreach (['ordinario','forfettario','minimi','esente','altro'] as $r): ?>
                        <option value="<?php echo $r; ?>" <?php echo ($f['regime_fiscale'] ?? '') === $r ? 'selected' : ''; ?>><?php echo ucfirst($r); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="tipo_ritenuta" class="form-select form-select-sm">
                        <option value="acconto" <?php echo ($f['tipo_ritenuta'] ?? '') === 'acconto' ? 'selected' : ''; ?>>Acconto</option>
                        <option value="titolo_imposta" <?php echo ($f['tipo_ritenuta'] ?? '') === 'titolo_imposta' ? 'selected' : ''; ?>>Titolo imposta</option>
                        <option value="non_soggetto" <?php echo ($f['tipo_ritenuta'] ?? '') === 'non_soggetto' ? 'selected' : ''; ?>>Non soggetto</option>
                    </select>
                </div>
                <div class="col-md-1"><input type="number" step="0.01" name="aliquota_ritenuta" class="form-control form-control-sm" value="<?php echo h($f['aliquota_ritenuta'] ?? 20); ?>" placeholder="%"></div>
                <div class="col-md-1"><input type="text" name="codice_tributo" class="form-control form-control-sm" value="<?php echo h($f['codice_tributo'] ?? '1040'); ?>"></div>
                <div class="col-md-1"><input type="text" name="causale_pagamento" class="form-control form-control-sm" value="<?php echo h($f['causale_pagamento'] ?? 'A'); ?>"></div>
                <div class="col-md-2"><input type="text" name="iban" class="form-control form-control-sm" value="<?php echo h($f['iban'] ?? ''); ?>" placeholder="IBAN"></div>
                <div class="col-md-2"><input type="text" name="banca" class="form-control form-control-sm" value="<?php echo h($f['banca'] ?? ''); ?>" placeholder="Banca"></div>
                <div class="col-md-1"><button type="submit" class="btn btn-sm btn-primary w-100">Salva</button></div>
            </form>
        </td>
    </tr>
    <?php endif; ?>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php if (empty($fornitori)): ?><p class="text-muted">Nessun fornitore/azienda in anagrafica. Aggiungere una persona di tipo "fornitore" o "azienda" dalla sezione Persone.</p><?php endif; ?>

<a href="<?php echo url('/admin/fiscale.php'); ?>" class="btn btn-secondary mt-3">Torna alla dashboard fiscale</a>
<?php include __DIR__ . '/../includes/footer.php'; ?>
