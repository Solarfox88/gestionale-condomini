<?php
/**
 * Test E2E — Issue #25: Hardening finale multi-tenant
 *
 * Verifica:
 * 1. require_permission() presente su tutte le pagine admin
 * 2. require_permission('..','scrittura') su tutti i POST
 * 3. tenant_condomini_filter() in tutti i model
 * 4. require_condominio_access() nelle pagine detail
 * 5. Menu dinamico con user_can()
 * 6. Seed ruoli + permessi completo
 * 7. Retrocompatibilita single-studio
 * 8. Funzioni helper corrette
 */

$passed = 0;
$failed = 0;
$tests = [];

function ok(bool $cond, string $label): void
{
    global $passed, $failed, $tests;
    if ($cond) {
        $passed++;
        $tests[] = ['pass', $label];
    } else {
        $failed++;
        $tests[] = ['FAIL', $label];
    }
}

// Directory radice del progetto (i test stanno in tests/)
$root = dirname(__DIR__);

echo "=== Test E2E Issue #25 — Hardening finale multi-tenant ===\n\n";

// ---------- SEZIONE 1: require_permission() su pagine admin ----------
echo "--- 1. require_permission() su pagine admin ---\n";

$adminPages = [
    'condomini.php' => 'condomini',
    'condominio-detail.php' => 'condomini',
    'condominio-edit.php' => 'condomini',
    'unita.php' => 'unita',
    'unita-detail.php' => 'unita',
    'persone.php' => 'persone',
    'persona-detail.php' => 'persone',
    'documenti.php' => 'documenti',
    'esercizi.php' => 'esercizi',
    'esercizio-detail.php' => 'esercizi',
    'categorie-spesa.php' => 'esercizi',
    'preventivi.php' => 'esercizi',
    'preventivo-detail.php' => 'esercizi',
    'consuntivi.php' => 'esercizi',
    'movimenti.php' => 'movimenti',
    'millesimi.php' => 'movimenti',
    'riparti.php' => 'movimenti',
    'riparto-detail.php' => 'movimenti',
    'rate.php' => 'rate',
    'pagamenti.php' => 'pagamenti',
    'morosita.php' => 'pagamenti',
    'ticket.php' => 'ticket',
    'ticket-detail.php' => 'ticket',
    'assemblee.php' => 'assemblee',
    'assemblea-detail.php' => 'assemblee',
    'comunicazioni.php' => 'comunicazioni',
    'comunicazione-detail.php' => 'comunicazioni',
    'template-comunicazioni.php' => 'comunicazioni',
    'impostazioni-email.php' => 'comunicazioni',
    'report.php' => 'report',
    'report-view.php' => 'report',
    'stampe.php' => 'stampe',
    'stampa-condominio.php' => 'stampe',
    'stampa-consuntivo.php' => 'stampe',
    'stampa-convocazione.php' => 'stampe',
    'stampa-documenti.php' => 'stampe',
    'stampa-morosi.php' => 'stampe',
    'stampa-preventivo.php' => 'stampe',
    'stampa-ricevuta.php' => 'stampe',
    'stampa-riparto.php' => 'stampe',
    'stampa-situazione.php' => 'stampe',
    'stampa-sollecito.php' => 'stampe',
    'stampa-verbale.php' => 'stampe',
    'import.php' => 'import_export',
    'export.php' => 'import_export',
    'backup.php' => 'import_export',
    'audit-log.php' => 'audit',
    'utenti.php' => 'amministrazione',
    'studi.php' => 'amministrazione',
    'ruoli.php' => 'amministrazione',
];

foreach ($adminPages as $file => $modulo) {
    $content = file_get_contents($root . '/admin/' . $file);
    $hasPermission = (strpos($content, "require_permission('$modulo'") !== false);
    ok($hasPermission, "admin/$file ha require_permission('$modulo')");
}

// ---------- SEZIONE 2: POST con scrittura ----------
echo "\n--- 2. POST actions con require_permission('..','scrittura') ---\n";

$postPages = [
    'condomini.php' => 'condomini',
    'condominio-edit.php' => 'condomini',
    'unita.php' => 'unita',
    'unita-detail.php' => 'unita',
    'persone.php' => 'persone',
    'persona-detail.php' => 'persone',
    'documenti.php' => 'documenti',
    'esercizi.php' => 'esercizi',
    'esercizio-detail.php' => 'esercizi',
    'categorie-spesa.php' => 'esercizi',
    'preventivi.php' => 'esercizi',
    'preventivo-detail.php' => 'esercizi',
    'movimenti.php' => 'movimenti',
    'millesimi.php' => 'movimenti',
    'riparti.php' => 'movimenti',
    'riparto-detail.php' => 'movimenti',
    'rate.php' => 'rate',
    'pagamenti.php' => 'pagamenti',
    'ticket.php' => 'ticket',
    'ticket-detail.php' => 'ticket',
    'assemblee.php' => 'assemblee',
    'assemblea-detail.php' => 'assemblee',
    'comunicazioni.php' => 'comunicazioni',
    'comunicazione-detail.php' => 'comunicazioni',
    'template-comunicazioni.php' => 'comunicazioni',
    'impostazioni-email.php' => 'comunicazioni',
    'utenti.php' => 'amministrazione',
    'studi.php' => 'amministrazione',
    'ruoli.php' => 'amministrazione',
];

foreach ($postPages as $file => $modulo) {
    $content = file_get_contents($root . '/admin/' . $file);
    $hasWritePermission = (strpos($content, "require_permission('$modulo', 'scrittura')") !== false);
    ok($hasWritePermission, "admin/$file POST ha require_permission('$modulo','scrittura')");
}

// ---------- SEZIONE 3: tenant_condomini_filter() nei model ----------
echo "\n--- 3. tenant_condomini_filter() nei model ---\n";

$modelsWithTenant = [
    'app/Condomini.php',
    'app/UnitaImmobiliari.php',
    'app/Documenti.php',
    'app/Esercizi.php',
    'app/Movimenti.php',
    'app/Rate.php',
    'app/Pagamenti.php',
    'app/Tickets.php',
    'app/Assemblee.php',
    'app/Comunicazioni.php',
    'app/Riparti.php',
    'app/Preventivi.php',
];

foreach ($modelsWithTenant as $model) {
    $content = file_get_contents($root . '/' . $model);
    $hasTenant = (strpos($content, 'tenant_condomini_filter') !== false);
    ok($hasTenant, "$model usa tenant_condomini_filter()");
}

// Persone usa get_tenant_condomini_ids()
$personContent = file_get_contents($root . '/app/Persone.php');
ok(strpos($personContent, 'get_tenant_condomini_ids') !== false, 'app/Persone.php usa get_tenant_condomini_ids()');

// ---------- SEZIONE 4: require_condominio_access() nelle detail ----------
echo "\n--- 4. require_condominio_access() nelle pagine detail ---\n";

$detailPages = [
    'condominio-detail.php',
    'condominio-edit.php',
    'esercizio-detail.php',
    'assemblea-detail.php',
    'ticket-detail.php',
    'comunicazione-detail.php',
    'riparto-detail.php',
    'preventivo-detail.php',
    'unita-detail.php',
];

foreach ($detailPages as $file) {
    $content = file_get_contents($root . '/admin/' . $file);
    $hasAccess = (strpos($content, 'require_condominio_access') !== false);
    ok($hasAccess, "admin/$file ha require_condominio_access()");
}

// ---------- SEZIONE 5: Menu dinamico con user_can() ----------
echo "\n--- 5. Menu dinamico con user_can() ---\n";

$headerContent = file_get_contents($root . '/includes/header.php');

$menuModules = ['condomini', 'unita', 'persone', 'documenti', 'esercizi', 'movimenti',
    'rate', 'pagamenti', 'ticket', 'assemblee', 'report', 'comunicazioni',
    'stampe', 'import_export', 'amministrazione', 'audit'];

foreach ($menuModules as $mod) {
    $hasUserCan = (strpos($headerContent, "user_can('$mod')") !== false || strpos($headerContent, "user_can('$mod',") !== false);
    ok($hasUserCan, "Menu: user_can('$mod') controlla visibilita");
}

// ---------- SEZIONE 6: Seed ruoli e permessi ----------
echo "\n--- 6. Seed ruoli e permessi ---\n";

$seedContent = file_get_contents($root . '/database/seed.sql');

$ruoli = ['super_admin', 'admin_studio', 'collaboratore', 'contabile', 'tecnico', 'fornitore', 'condomino', 'inquilino', 'sola_lettura'];
foreach ($ruoli as $r) {
    ok(strpos($seedContent, "'$r'") !== false, "Seed contiene ruolo '$r'");
}

$permModules = ['condomini', 'unita', 'persone', 'documenti', 'esercizi', 'movimenti',
    'rate', 'pagamenti', 'ticket', 'assemblee', 'comunicazioni', 'report', 'stampe', 'import_export', 'audit', 'amministrazione'];
foreach ($permModules as $pm) {
    ok(strpos($seedContent, "'$pm'") !== false, "Seed contiene modulo permesso '$pm'");
}

// Ruolo permessi assegnazioni
$ruoloAssignments = ['admin_studio', 'collaboratore', 'contabile', 'tecnico', 'fornitore', 'sola_lettura'];
foreach ($ruoloAssignments as $ra) {
    ok(strpos($seedContent, "r.slug = '$ra'") !== false, "Seed assegna permessi al ruolo '$ra'");
}

// ---------- SEZIONE 7: Retrocompatibilita single-studio ----------
echo "\n--- 7. Retrocompatibilita single-studio ---\n";

$helpersContent = file_get_contents($root . '/app/Helpers.php');

ok(strpos($helpersContent, 'function tenant_condomini_filter') !== false, 'tenant_condomini_filter() definito');
ok(strpos($helpersContent, "return ''") !== false, 'tenant_condomini_filter() restituisce stringa vuota (no filtro) per super_admin');
ok(strpos($helpersContent, 'return null') !== false, 'get_tenant_condomini_ids() restituisce null per super_admin/single-studio');
ok(strpos($helpersContent, 'function can_access_condominio') !== false, 'can_access_condominio() definito');
ok(strpos($helpersContent, 'function require_condominio_access') !== false, 'require_condominio_access() definito');
ok(strpos($helpersContent, 'function get_tenant_condomini_ids') !== false, 'get_tenant_condomini_ids() definito');

// Auth retrocompatibilita
$authContent = file_get_contents($root . '/app/Auth.php');
ok(strpos($authContent, "role'] === 'admin') return true") !== false, 'is_admin() retrocompatibile con legacy admin');
ok(strpos($authContent, 'current_studio_id()') !== false, 'is_admin() supporta utenti con ruolo studio');

// user_can() retrocompatibilita legacy admin
ok(strpos($helpersContent, "=== 'admin') return true") !== false, 'user_can() retrocompatibile con legacy admin');

// ---------- SEZIONE 8: Download documenti protetto ----------
echo "\n--- 8. Download documenti protetto ---\n";

$downloadContent = file_get_contents($root . '/documenti_download.php');
ok(strpos($downloadContent, 'require_condominio_access') !== false, 'documenti_download.php ha require_condominio_access()');

// ---------- SEZIONE 9: PHP lint tutte le pagine modificate ----------
echo "\n--- 9. PHP lint ---\n";

$phpFiles = array_merge(
    glob($root . '/admin/*.php'),
    glob($root . '/app/*.php'),
    glob($root . '/includes/*.php'),
    glob($root . '/area-condomino/*.php'),
    [$root . '/config/config.php', $root . '/documenti_download.php', $root . '/login.php', $root . '/register.php']
);

$lintErrors = 0;
foreach ($phpFiles as $f) {
    if (!file_exists($f)) continue;
    $out = [];
    exec("php -l " . escapeshellarg($f) . " 2>&1", $out, $rc);
    if ($rc !== 0) {
        $lintErrors++;
        echo "  LINT ERROR: $f\n";
    }
}
ok($lintErrors === 0, "PHP lint: 0 errori su " . count($phpFiles) . " file");

// ---------- RISULTATO ----------
echo "\n=== RISULTATO ===\n";
$total = $passed + $failed;
echo "Totale: $total test\n";
echo "Passati: $passed\n";
echo "Falliti: $failed\n\n";

foreach ($tests as $t) {
    $icon = $t[0] === 'pass' ? '[OK]' : '[FAIL]';
    echo "  $icon {$t[1]}\n";
}

echo "\n" . ($failed === 0 ? 'TUTTI I TEST PASSATI' : "ATTENZIONE: $failed test falliti") . "\n";
exit($failed > 0 ? 1 : 0);
