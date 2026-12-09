<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Helpers.php';
require_once __DIR__ . '/../app/Condomini.php';
require_once __DIR__ . '/../app/Esercizi.php';
require_once __DIR__ . '/../app/Preventivi.php';
require_login();
require_admin();
require_permission('stampe', 'lettura');

$esercizioId = isset($_GET['esercizio_id']) ? (int)$_GET['esercizio_id'] : 0;
if ($esercizioId <= 0) { echo 'Specificare esercizio_id.'; exit; }
$esercizio = Esercizi::find($esercizioId);
if (!$esercizio) { http_response_code(404); echo 'Esercizio non trovato.'; exit; }
require_condominio_access((int)$esercizio['condominio_id']);
$cond = get_condominio((int)$esercizio['condominio_id']);

$confronto = Preventivi::confronto($esercizioId);

$totPrevEntrate = 0; $totPrevUscite = 0;
$totConsEntrate = 0; $totConsUscite = 0;
foreach ($confronto as $c) {
    $totPrevEntrate += (float)$c['entrate_previste'];
    $totPrevUscite  += (float)$c['uscite_previste'];
    $totConsEntrate += (float)$c['entrate_reali'];
    $totConsUscite  += (float)$c['uscite_reali'];
}

$printTitle = 'Bilancio Consuntivo';
$printSubtitle = 'Esercizio: ' . h($esercizio['nome']);
$printCondominio = $cond;
include __DIR__ . '/../includes/print-header.php';
?>

<table class="table" style="margin:15px 0;">
<tr><th style="width:180px;">Esercizio</th><td><?php echo h($esercizio['nome']); ?> (<?php echo date('d/m/Y', strtotime($esercizio['data_inizio'])); ?> &ndash; <?php echo date('d/m/Y', strtotime($esercizio['data_fine'])); ?>)</td></tr>
<tr><th>Stato</th><td><?php echo h(ucfirst($esercizio['stato'])); ?></td></tr>
</table>

<?php if (!empty($confronto)): ?>
<div class="section-title">Confronto Preventivo / Consuntivo</div>
<table class="table">
<thead><tr><th>Categoria</th><th class="text-end">Prev. Entrate</th><th class="text-end">Cons. Entrate</th><th class="text-end">Scost. Entrate</th><th class="text-end">Prev. Uscite</th><th class="text-end">Cons. Uscite</th><th class="text-end">Scost. Uscite</th></tr></thead>
<tbody>
<?php foreach ($confronto as $c):
    $scostE = (float)$c['scostamento_entrate'];
    $scostU = (float)$c['scostamento_uscite'];
?>
<tr>
    <td><?php echo h($c['categoria_nome'] ?? 'Senza categoria'); ?></td>
    <td class="text-end">&euro; <?php echo format_euro((float)$c['entrate_previste']); ?></td>
    <td class="text-end">&euro; <?php echo format_euro((float)$c['entrate_reali']); ?></td>
    <td class="text-end" style="<?php echo $scostE > 0 ? 'color:green' : ($scostE < 0 ? 'color:red' : ''); ?>">&euro; <?php echo format_euro($scostE); ?></td>
    <td class="text-end">&euro; <?php echo format_euro((float)$c['uscite_previste']); ?></td>
    <td class="text-end">&euro; <?php echo format_euro((float)$c['uscite_reali']); ?></td>
    <td class="text-end" style="<?php echo $scostU > 0 ? 'color:red' : ($scostU < 0 ? 'color:green' : ''); ?>">&euro; <?php echo format_euro($scostU); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
<tfoot class="print-totals">
<tr><td><strong>Totale</strong></td>
    <td class="text-end"><strong>&euro; <?php echo format_euro($totPrevEntrate); ?></strong></td>
    <td class="text-end"><strong>&euro; <?php echo format_euro($totConsEntrate); ?></strong></td>
    <td class="text-end"><strong>&euro; <?php echo format_euro($totConsEntrate - $totPrevEntrate); ?></strong></td>
    <td class="text-end"><strong>&euro; <?php echo format_euro($totPrevUscite); ?></strong></td>
    <td class="text-end"><strong>&euro; <?php echo format_euro($totConsUscite); ?></strong></td>
    <td class="text-end"><strong>&euro; <?php echo format_euro($totConsUscite - $totPrevUscite); ?></strong></td></tr>
<tr><td><strong>Saldo</strong></td>
    <td class="text-end"><strong>&euro; <?php echo format_euro($totPrevEntrate - $totPrevUscite); ?></strong></td>
    <td class="text-end"><strong>&euro; <?php echo format_euro($totConsEntrate - $totConsUscite); ?></strong></td>
    <td colspan="4"></td></tr>
</tfoot>
</table>
<?php else: ?>
<p><em>Nessun preventivo trovato per questo esercizio.</em></p>
<?php endif; ?>

<?php
$quadrature = Esercizi::quadrature($esercizioId);
?>
<div class="section-title">Quadrature Esercizio</div>
<table class="table">
<tr><th style="width:220px;">Entrate (movimenti)</th><td class="text-end">&euro; <?php echo format_euro((float)($quadrature['entrate'] ?? 0)); ?></td></tr>
<tr><th>Uscite (movimenti)</th><td class="text-end">&euro; <?php echo format_euro((float)($quadrature['uscite'] ?? 0)); ?></td></tr>
<tr><th>Saldo movimenti</th><td class="text-end"><strong>&euro; <?php echo format_euro((float)($quadrature['saldo'] ?? 0)); ?></strong></td></tr>
<tr><th>Rate emesse</th><td class="text-end">&euro; <?php echo format_euro((float)($quadrature['totale_rate'] ?? 0)); ?></td></tr>
<tr><th>Rate incassate</th><td class="text-end">&euro; <?php echo format_euro((float)($quadrature['totale_incassato'] ?? 0)); ?></td></tr>
<tr><th>Rate residuo</th><td class="text-end"><strong>&euro; <?php echo format_euro((float)($quadrature['residuo'] ?? 0)); ?></strong></td></tr>
</table>

<div style="margin-top:50px;">
    <div style="border-top:1px solid #000; width:250px; text-align:center; padding-top:5px;">L'Amministratore</div>
</div>

<?php include __DIR__ . '/../includes/print-footer.php'; ?>
