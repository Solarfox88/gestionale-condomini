<?php
/**
 * Test E2E — Issue #28: Adempimenti fiscali italiani
 */

$passed = 0;
$failed = 0;
$tests = [];

function ok(bool $cond, string $label): void
{
    global $passed, $failed, $tests;
    if ($cond) { $passed++; $tests[] = ['pass', $label]; }
    else { $failed++; $tests[] = ['FAIL', $label]; }
}

// Directory radice del progetto (i test stanno in tests/)
$root = dirname(__DIR__);

echo "=== Test E2E Issue #28 — Adempimenti fiscali ===\n\n";

// 1. Schema DB
echo "--- 1. Schema DB ---\n";
$schema = file_get_contents($root . '/database/schema.sql');
ok(strpos($schema, 'CREATE TABLE IF NOT EXISTS fornitori_fiscale') !== false, 'Schema: tabella fornitori_fiscale');
ok(strpos($schema, 'CREATE TABLE IF NOT EXISTS ritenute') !== false, 'Schema: tabella ritenute');
ok(strpos($schema, 'CREATE TABLE IF NOT EXISTS f24_versamenti') !== false, 'Schema: tabella f24_versamenti');
ok(strpos($schema, 'CREATE TABLE IF NOT EXISTS f24_ritenute') !== false, 'Schema: tabella f24_ritenute');
ok(strpos($schema, 'CREATE TABLE IF NOT EXISTS scadenze_fiscali') !== false, 'Schema: tabella scadenze_fiscali');

// 2. Model classes
echo "\n--- 2. Model classes ---\n";
$models = ['FornitoriFiscale', 'RitenuteFiscali', 'F24', 'ScadenzeFiscali'];
foreach ($models as $m) {
    $file = $root . '/app/' . $m . '.php';
    ok(file_exists($file), "Model $m esiste");
    $content = file_get_contents($file);
    ok(strpos($content, "class $m") !== false, "Model $m ha classe definita");
}

// 3. Pagine admin
echo "\n--- 3. Pagine admin ---\n";
$adminPages = [
    'fiscale.php' => 'fiscale',
    'ritenute.php' => 'fiscale',
    'f24.php' => 'fiscale',
    'cu.php' => 'fiscale',
    'scadenze-fiscali.php' => 'fiscale',
    'fornitori-fiscale.php' => 'fiscale',
];
foreach ($adminPages as $file => $modulo) {
    $path = $root . '/admin/' . $file;
    ok(file_exists($path), "admin/$file esiste");
    $content = file_get_contents($path);
    ok(strpos($content, "require_permission('$modulo', 'lettura')") !== false, "admin/$file ha require_permission('$modulo','lettura')");
}

// 4. POST con scrittura
echo "\n--- 4. POST con scrittura ---\n";
$postPages = ['ritenute.php', 'f24.php', 'scadenze-fiscali.php', 'fornitori-fiscale.php'];
foreach ($postPages as $file) {
    $content = file_get_contents($root . '/admin/' . $file);
    ok(strpos($content, "require_permission('fiscale', 'scrittura')") !== false, "admin/$file POST ha require_permission('fiscale','scrittura')");
}

// 5. Tenant filter nei model
echo "\n--- 5. Tenant filter ---\n";
$modelsWithTenant = ['RitenuteFiscali', 'F24', 'ScadenzeFiscali'];
foreach ($modelsWithTenant as $m) {
    $content = file_get_contents($root . '/app/' . $m . '.php');
    ok(strpos($content, 'tenant_condomini_filter') !== false, "$m ha tenant_condomini_filter()");
}

// 6. Seed permessi fiscale
echo "\n--- 6. Seed permessi ---\n";
$seed = file_get_contents($root . '/database/seed.sql');
ok(strpos($seed, "'fiscale', 'lettura'") !== false, "Seed: permesso fiscale.lettura");
ok(strpos($seed, "'fiscale', 'scrittura'") !== false, "Seed: permesso fiscale.scrittura");
ok(strpos($seed, "'fiscale'") !== false && strpos($seed, 'contabile') !== false, "Seed: contabile ha permesso fiscale");

// 7. Menu fiscale
echo "\n--- 7. Menu ---\n";
$header = file_get_contents($root . '/includes/header.php');
ok(strpos($header, "user_can('fiscale')") !== false, "Menu: user_can('fiscale') controlla visibilita");
ok(strpos($header, 'fiscale.php') !== false, "Menu: link a fiscale.php");
ok(strpos($header, 'ritenute.php') !== false, "Menu: link a ritenute.php");
ok(strpos($header, 'f24.php') !== false, "Menu: link a f24.php");
ok(strpos($header, 'cu.php') !== false, "Menu: link a cu.php");
ok(strpos($header, 'scadenze-fiscali.php') !== false, "Menu: link a scadenze-fiscali.php");

// 8. Export CSV
echo "\n--- 8. Export CSV ---\n";
$ritContent = file_get_contents($root . '/admin/ritenute.php');
ok(strpos($ritContent, "['export'] === 'csv'") !== false, "Ritenute: export CSV");
$f24Content = file_get_contents($root . '/admin/f24.php');
ok(strpos($f24Content, "['export'] === 'csv'") !== false, "F24: export CSV");
$cuContent = file_get_contents($root . '/admin/cu.php');
ok(strpos($cuContent, "['export'] === 'cu'") !== false, "CU: export CSV");
ok(strpos($cuContent, "['export'] === '770'") !== false, "770: export CSV");

// 9. CSRF su tutte le form POST
echo "\n--- 9. CSRF ---\n";
foreach ($adminPages as $file => $modulo) {
    $content = file_get_contents($root . '/admin/' . $file);
    if (strpos($content, 'method="post"') !== false || strpos($content, "method='post'") !== false) {
        ok(strpos($content, 'csrf_field()') !== false || strpos($content, 'csrf_verify()') !== false, "admin/$file ha protezione CSRF");
    }
}

// 10. Audit log
echo "\n--- 10. Audit log ---\n";
foreach (['ritenute.php', 'f24.php', 'scadenze-fiscali.php', 'fornitori-fiscale.php'] as $file) {
    $content = file_get_contents($root . '/admin/' . $file);
    ok(strpos($content, 'audit_log(') !== false, "admin/$file ha audit_log()");
}

// 11. Avvertenza fiscale
echo "\n--- 11. Avvertenza ---\n";
$fiscaleContent = file_get_contents($root . '/admin/fiscale.php');
ok(strpos($fiscaleContent, 'consulente fiscale') !== false, "Dashboard: avvertenza consulente fiscale");
$cuContent = file_get_contents($root . '/admin/cu.php');
ok(strpos($cuContent, 'consulente fiscale') !== false, "CU: avvertenza consulente fiscale");

// 12. PHP lint
echo "\n--- 12. PHP lint ---\n";
$phpFiles = array_merge(
    glob($root . '/admin/*.php'),
    glob($root . '/app/*.php'),
    glob($root . '/includes/*.php')
);
$lintErrors = 0;
foreach ($phpFiles as $f) {
    $out = [];
    exec("php -l " . escapeshellarg($f) . " 2>&1", $out, $rc);
    if ($rc !== 0) { $lintErrors++; echo "  LINT ERROR: $f\n"; }
}
ok($lintErrors === 0, "PHP lint: 0 errori su " . count($phpFiles) . " file");

// 13. require_condominio_access su pagine con entity
echo "\n--- 13. Condominio access ---\n";
$f24page = file_get_contents($root . '/admin/f24.php');
ok(strpos($f24page, 'require_condominio_access') !== false, "f24.php ha require_condominio_access");
$ritPage = file_get_contents($root . '/admin/ritenute.php');
ok(strpos($ritPage, 'require_condominio_access') !== false, "ritenute.php ha require_condominio_access");

// Risultato
echo "\n=== RISULTATO ===\n";
$total = $passed + $failed;
echo "Totale: $total test\nPassati: $passed\nFalliti: $failed\n\n";
foreach ($tests as $t) {
    $icon = $t[0] === 'pass' ? '[OK]' : '[FAIL]';
    echo "  $icon {$t[1]}\n";
}
echo "\n" . ($failed === 0 ? 'TUTTI I TEST PASSATI' : "ATTENZIONE: $failed test falliti") . "\n";
exit($failed > 0 ? 1 : 0);
