<?php
// intestazione HTML comune a tutte le pagine
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestionale Condomini</title>
    <link rel="stylesheet" href="<?php echo url('/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="<?php echo url('/'); ?>">Condomini Gestionale</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <?php if (is_logged_in()): ?>
                        <?php if (is_admin()): ?>
                            <li class="nav-item"><a class="nav-link" href="<?php echo url('/admin/dashboard.php'); ?>">Dashboard</a></li>
                            <?php if (user_can('condomini') || user_can('unita') || user_can('persone') || user_can('documenti')): ?>
                            <li class="nav-item dropdown">
                                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Anagrafiche</a>
                                <ul class="dropdown-menu">
                                    <?php if (user_can('condomini')): ?><li><a class="dropdown-item" href="<?php echo url('/admin/condomini.php'); ?>">Condomini</a></li><?php endif; ?>
                                    <?php if (user_can('unita')): ?><li><a class="dropdown-item" href="<?php echo url('/admin/unita.php'); ?>">Unita immobiliari</a></li><?php endif; ?>
                                    <?php if (user_can('persone')): ?><li><a class="dropdown-item" href="<?php echo url('/admin/persone.php'); ?>">Persone</a></li><?php endif; ?>
                                    <?php if (user_can('documenti')): ?><li><a class="dropdown-item" href="<?php echo url('/admin/documenti.php'); ?>">Documenti</a></li><?php endif; ?>
                                </ul>
                            </li>
                            <?php endif; ?>
                            <?php if (user_can('esercizi') || user_can('movimenti')): ?>
                            <li class="nav-item dropdown">
                                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Contabilita</a>
                                <ul class="dropdown-menu">
                                    <?php if (user_can('esercizi')): ?><li><a class="dropdown-item" href="<?php echo url('/admin/esercizi.php'); ?>">Esercizi</a></li><?php endif; ?>
                                    <?php if (user_can('esercizi')): ?><li><a class="dropdown-item" href="<?php echo url('/admin/categorie-spesa.php'); ?>">Categorie spesa</a></li><?php endif; ?>
                                    <?php if (user_can('movimenti')): ?><li><a class="dropdown-item" href="<?php echo url('/admin/movimenti.php'); ?>">Movimenti</a></li><?php endif; ?>
                                    <?php if (user_can('movimenti')): ?><li><a class="dropdown-item" href="<?php echo url('/admin/millesimi.php'); ?>">Millesimi</a></li><?php endif; ?>
                                    <?php if (user_can('movimenti')): ?><li><a class="dropdown-item" href="<?php echo url('/admin/riparti.php'); ?>">Riparti</a></li><?php endif; ?>
                                    <?php if (user_can('esercizi')): ?>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="<?php echo url('/admin/preventivi.php'); ?>">Preventivi</a></li>
                                    <li><a class="dropdown-item" href="<?php echo url('/admin/consuntivi.php'); ?>">Consuntivi</a></li>
                                    <?php endif; ?>
                                </ul>
                            </li>
                            <?php endif; ?>
                            <?php if (user_can('rate') || user_can('pagamenti')): ?>
                            <li class="nav-item dropdown">
                                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Pagamenti</a>
                                <ul class="dropdown-menu">
                                    <?php if (user_can('rate')): ?><li><a class="dropdown-item" href="<?php echo url('/admin/rate.php'); ?>">Rate</a></li><?php endif; ?>
                                    <?php if (user_can('pagamenti')): ?><li><a class="dropdown-item" href="<?php echo url('/admin/pagamenti.php'); ?>">Pagamenti</a></li><?php endif; ?>
                                    <?php if (user_can('pagamenti')): ?><li><a class="dropdown-item" href="<?php echo url('/admin/morosita.php'); ?>">Morosita</a></li><?php endif; ?>
                                </ul>
                            </li>
                            <?php endif; ?>
                            <?php if (user_can('ticket')): ?><li class="nav-item"><a class="nav-link" href="<?php echo url('/admin/ticket.php'); ?>">Ticket</a></li><?php endif; ?>
                            <?php if (user_can('assemblee')): ?><li class="nav-item"><a class="nav-link" href="<?php echo url('/admin/assemblee.php'); ?>">Assemblee</a></li><?php endif; ?>
                            <?php if (user_can('report')): ?><li class="nav-item"><a class="nav-link" href="<?php echo url('/admin/report.php'); ?>">Report</a></li><?php endif; ?>
                            <?php if (user_can('comunicazioni')): ?>
                            <li class="nav-item dropdown">
                                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Comunicazioni</a>
                                <ul class="dropdown-menu">
                                    <li><a class="dropdown-item" href="<?php echo url('/admin/comunicazioni.php'); ?>">Comunicazioni</a></li>
                                    <li><a class="dropdown-item" href="<?php echo url('/admin/template-comunicazioni.php'); ?>">Template</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="<?php echo url('/admin/impostazioni-email.php'); ?>">Impostazioni Email</a></li>
                                </ul>
                            </li>
                            <?php endif; ?>
                            <?php if (user_can('fiscale')): ?>
                            <li class="nav-item dropdown">
                                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Fiscale</a>
                                <ul class="dropdown-menu">
                                    <li><a class="dropdown-item" href="<?php echo url('/admin/fiscale.php'); ?>">Dashboard fiscale</a></li>
                                    <li><a class="dropdown-item" href="<?php echo url('/admin/ritenute.php'); ?>">Ritenute</a></li>
                                    <li><a class="dropdown-item" href="<?php echo url('/admin/f24.php'); ?>">F24</a></li>
                                    <li><a class="dropdown-item" href="<?php echo url('/admin/cu.php'); ?>">CU / 770</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="<?php echo url('/admin/scadenze-fiscali.php'); ?>">Scadenziario</a></li>
                                    <li><a class="dropdown-item" href="<?php echo url('/admin/fornitori-fiscale.php'); ?>">Fornitori fiscale</a></li>
                                </ul>
                            </li>
                            <?php endif; ?>
                            <?php if (user_can('stampe')): ?><li class="nav-item"><a class="nav-link" href="<?php echo url('/admin/stampe.php'); ?>">Stampe</a></li><?php endif; ?>
                            <?php if (user_can('import_export')): ?>
                            <li class="nav-item dropdown">
                                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Strumenti</a>
                                <ul class="dropdown-menu">
                                    <?php if (user_can('import_export', 'scrittura')): ?><li><a class="dropdown-item" href="<?php echo url('/admin/import.php'); ?>">Import CSV</a></li><?php endif; ?>
                                    <li><a class="dropdown-item" href="<?php echo url('/admin/export.php'); ?>">Export CSV</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <?php if (user_can('import_export', 'scrittura')): ?><li><a class="dropdown-item" href="<?php echo url('/admin/backup.php'); ?>">Backup</a></li><?php endif; ?>
                                </ul>
                            </li>
                            <?php endif; ?>
                            <?php if (user_can('amministrazione')): ?>
                            <li class="nav-item dropdown">
                                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Amministrazione</a>
                                <ul class="dropdown-menu">
                                    <li><a class="dropdown-item" href="<?php echo url('/admin/utenti.php'); ?>">Utenti</a></li>
                                    <li><a class="dropdown-item" href="<?php echo url('/admin/studi.php'); ?>">Studi / Tenant</a></li>
                                    <li><a class="dropdown-item" href="<?php echo url('/admin/ruoli.php'); ?>">Ruoli e Permessi</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <?php if (user_can('audit', 'lettura')): ?><li><a class="dropdown-item" href="<?php echo url('/admin/audit-log.php'); ?>">Audit Log</a></li><?php endif; ?>
                                </ul>
                            </li>
                            <?php endif; ?>
                        <?php else: ?>
                            <li class="nav-item"><a class="nav-link" href="<?php echo url('/area-condomino/dashboard.php'); ?>">Dashboard</a></li>
                            <li class="nav-item"><a class="nav-link" href="<?php echo url('/area-condomino/unita.php'); ?>">Le mie unita</a></li>
                            <li class="nav-item"><a class="nav-link" href="<?php echo url('/area-condomino/rate-pagamenti.php'); ?>">Rate e pagamenti</a></li>
                            <li class="nav-item"><a class="nav-link" href="<?php echo url('/area-condomino/assemblee.php'); ?>">Assemblee</a></li>
                            <li class="nav-item"><a class="nav-link" href="<?php echo url('/area-condomino/comunicazioni.php'); ?>">Comunicazioni</a></li>
                            <li class="nav-item"><a class="nav-link" href="<?php echo url('/area-condomino/profilo.php'); ?>">Profilo</a></li>
                        <?php endif; ?>
                    <?php endif; ?>
                </ul>
                <ul class="navbar-nav ms-auto">
                    <?php if (is_logged_in()): ?>
                        <li class="nav-item"><span class="nav-link text-light"><?php echo htmlspecialchars($_SESSION['user']['name'] ?? ''); ?></span></li>
                        <li class="nav-item">
                            <form method="post" action="<?php echo url('/logout.php'); ?>" class="d-inline">
                                <?php echo csrf_field(); ?>
                                <button type="submit" class="btn btn-link nav-link">Logout</button>
                            </form>
                        </li>
                    <?php else: ?>
                        <li class="nav-item"><a class="nav-link" href="<?php echo url('/login.php'); ?>">Login</a></li>
                        <li class="nav-item"><a class="nav-link" href="<?php echo url('/register.php'); ?>">Registrati</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>
    <div class="container">
