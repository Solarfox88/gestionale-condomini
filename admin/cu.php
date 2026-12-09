<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Helpers.php';
require_once __DIR__ . '/../app/Condomini.php';
require_once __DIR__ . '/../app/RitenuteFiscali.php';
require_once __DIR__ . '/../app/FornitoriFiscale.php';
require_login();
require_admin();
require_permission('fiscale', 'lettura');

$anno = (int)($_GET['anno'] ?? (date('Y') - 1));
$condominioId = !empty($_GET['condominio_id']) ? (int)$_GET['condominio_id'] : null;
$condomini = get_condomini();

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

// Riepilogo per fornitore: una sola query per tutte le ritenute dell'anno
// (niente N+1), raggruppate lato PHP per fornitore.
$fornitori = FornitoriFiscale::fornitori();
$fornitoriPerId = [];
foreach ($fornitori as $f) {
    $fornitoriPerId[(int)$f['id']] = $f;
}
// Ritenute senza data_pagamento_fattura: escluse dal riepilogo (non
// attribuibili a un anno) ma segnalate come "dato mancante"
$mancantiPag = RitenuteFiscali::senzaDataPagamento($condominioId);

$ritenutePerFornitore = [];
foreach (RitenuteFiscali::perAnno($anno, $condominioId) as $r) {
    $ritenutePerFornitore[(int)$r['fornitore_id']][] = $r;
}
$riepilogo = [];
foreach ($ritenutePerFornitore as $fornitoreId => $ritenute) {
    $f = $fornitoriPerId[$fornitoreId] ?? null;
    if (!$f) {
        // Fornitore non in anagrafica fiscale: carica comunque i dati persona
        // minimi per non perdere ritenute nel riepilogo
        $f = ['id' => $fornitoreId, 'cognome' => '', 'nome' => '', 'ragione_sociale' => 'Fornitore #' . $fornitoreId,
              'codice_fiscale' => null, 'partita_iva' => null, 'causale_pagamento' => null, 'aliquota_ritenuta' => null];
    }
    $totLordo = 0;
    $totImponibile = 0;
    $totRitenuta = 0;
    $totNetto = 0;
    foreach ($ritenute as $r) {
        $totLordo += (float)$r['importo_lordo'];
        $totImponibile += (float)$r['imponibile_ritenuta'];
        $totRitenuta += (float)$r['importo_ritenuta'];
        $totNetto += (float)$r['netto_pagare'];
    }
    $riepilogo[] = [
        'fornitore' => $f,
        'ritenute' => $ritenute,
        'totale_lordo' => $totLordo,
        'totale_imponibile' => $totImponibile,
        'totale_ritenuta' => $totRitenuta,
        'totale_netto' => $totNetto,
        'num_fatture' => count($ritenute),
        'mancanti_pagamento' => $mancantiPag[$fornitoreId] ?? 0,
        'manca_cf_piva' => empty($f['codice_fiscale']) && empty($f['partita_iva']),
    ];
}

// CSV export CU
if (isset($_GET['export']) && $_GET['export'] === 'cu') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="cu_' . $anno . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['Fornitore','CF/PIVA','Ragione Sociale','N.Fatture','Totale Lordo','Totale Imponibile','Totale Ritenute','Totale Netto','Causale'], ';');
    foreach ($riepilogo as $r) {
        $f = $r['fornitore'];
        fputcsv($out, array_map('csv_safe', [
            $f['cognome'] . ' ' . $f['nome'],
            $f['codice_fiscale'] ?? $f['partita_iva'],
            $f['ragione_sociale'],
            $r['num_fatture'],
            $r['totale_lordo'],
            $r['totale_imponibile'],
            $r['totale_ritenuta'],
            $r['totale_netto'],
            $f['causale_pagamento'] ?? 'A',
        ]), ';');
    }
    fclose($out);
    exit;
}

// CSV export 770
if (isset($_GET['export']) && $_GET['export'] === '770') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="mod770_' . $anno . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['CF Percipiente','Cognome/Rag.Sociale','Nome','Causale','Ammontare Lordo','Somme non soggette','Imponibile','Aliquota','Ritenute operate','Ritenute versate'], ';');
    foreach ($riepilogo as $r) {
        $f = $r['fornitore'];
        $versate = 0;
        foreach ($r['ritenute'] as $rit) { if ($rit['stato'] === 'versata') $versate += (float)$rit['importo_ritenuta']; }
        fputcsv($out, array_map('csv_safe', [
            $f['codice_fiscale'] ?? '',
            $f['ragione_sociale'] ?: $f['cognome'],
            $f['ragione_sociale'] ? '' : $f['nome'],
            $f['causale_pagamento'] ?? 'A',
            $r['totale_lordo'],
            $r['totale_lordo'] - $r['totale_imponibile'],
            $r['totale_imponibile'],
            $f['aliquota_ritenuta'] ?? 20,
            $r['totale_ritenuta'],
            $versate,
        ]), ';');
    }
    fclose($out);
    exit;
}

include __DIR__ . '/../includes/header.php';
?>
<h2>Certificazione Unica / Modello 770 — Anno <?php echo $anno; ?></h2>
<p class="text-muted"><em>Dati preparatori per CU e 770. Non sostituisce il consulente fiscale.</em></p>

<form method="get" class="row g-2 mb-4">
    <div class="col-auto">
        <select name="anno" class="form-select">
            <?php for ($y = date('Y') - 1; $y >= date('Y') - 6; $y--): ?>
            <option value="<?php echo $y; ?>" <?php echo $y === $anno ? 'selected' : ''; ?>><?php echo $y; ?></option>
            <?php endfor; ?>
        </select>
    </div>
    <div class="col-auto">
        <select name="condominio_id" class="form-select">
            <option value="">Tutti i condomini</option>
            <?php foreach ($condomini as $c): ?>
            <option value="<?php echo $c['id']; ?>" <?php echo $condominioId == $c['id'] ? 'selected' : ''; ?>><?php echo h($c['nome']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto"><button type="submit" class="btn btn-primary">Filtra</button></div>
    <div class="col-auto"><a href="?anno=<?php echo $anno; ?>&condominio_id=<?php echo $condominioId; ?>&export=cu" class="btn btn-outline-success">Export CU (CSV)</a></div>
    <div class="col-auto"><a href="?anno=<?php echo $anno; ?>&condominio_id=<?php echo $condominioId; ?>&export=770" class="btn btn-outline-success">Export 770 (CSV)</a></div>
</form>

<?php if (empty($riepilogo)): ?>
<p class="text-muted">Nessun dato fiscale per l'anno <?php echo $anno; ?>.</p>
<?php else: ?>
<?php $totMancanti = array_sum(array_column($riepilogo, 'mancanti_pagamento')); ?>
<?php if ($totMancanti > 0): ?>
<div class="alert alert-warning"><strong>Attenzione:</strong> <?php echo (int)$totMancanti; ?> ritenute senza data pagamento fattura sono escluse dal riepilogo (principio di cassa). Completare il dato per includerle.</div>
<?php endif; ?>
<table class="table table-striped">
    <thead>
        <tr><th>Fornitore</th><th>CF / P.IVA</th><th>N. Fatture</th><th>Totale lordo</th><th>Imponibile</th><th>Ritenute</th><th>Netto pagato</th><th>Dati mancanti</th></tr>
    </thead>
    <tbody>
    <?php $grandTotLordo = 0; $grandTotRit = 0; ?>
    <?php foreach ($riepilogo as $r): ?>
    <?php $f = $r['fornitore']; $grandTotLordo += $r['totale_lordo']; $grandTotRit += $r['totale_ritenuta']; ?>
    <tr>
        <td><?php echo h($f['ragione_sociale'] ?: $f['cognome'] . ' ' . $f['nome']); ?></td>
        <td><?php echo h($f['codice_fiscale'] ?? $f['partita_iva'] ?? '—'); ?></td>
        <td><?php echo $r['num_fatture']; ?></td>
        <td class="text-end">&euro; <?php echo number_format($r['totale_lordo'], 2, ',', '.'); ?></td>
        <td class="text-end">&euro; <?php echo number_format($r['totale_imponibile'], 2, ',', '.'); ?></td>
        <td class="text-end">&euro; <?php echo number_format($r['totale_ritenuta'], 2, ',', '.'); ?></td>
        <td class="text-end">&euro; <?php echo number_format($r['totale_netto'], 2, ',', '.'); ?></td>
        <td>
            <?php if ($r['manca_cf_piva']): ?><span class="badge bg-danger">CF/P.IVA mancante</span><?php endif; ?>
            <?php if ($r['mancanti_pagamento'] > 0): ?><span class="badge bg-warning text-dark"><?php echo (int)$r['mancanti_pagamento']; ?> senza data pagamento</span><?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
        <tr class="fw-bold"><td colspan="3">TOTALI</td><td class="text-end">&euro; <?php echo number_format($grandTotLordo, 2, ',', '.'); ?></td><td></td><td class="text-end">&euro; <?php echo number_format($grandTotRit, 2, ',', '.'); ?></td><td colspan="2"></td></tr>
    </tfoot>
</table>
<?php endif; ?>

<a href="<?php echo url('/admin/fiscale.php'); ?>" class="btn btn-secondary mt-3">Torna alla dashboard fiscale</a>
<?php include __DIR__ . '/../includes/footer.php'; ?>
