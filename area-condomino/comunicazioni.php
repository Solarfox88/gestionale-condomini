<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Helpers.php';
require_once __DIR__ . '/../app/Comunicazioni.php';
require_login();

$userId = (int)$_SESSION['user']['id'];
global $pdo;

// Lista: solo comunicazioni 'inviata' per cui ESISTE una riga destinatario
// che corrisponde all'utente corrente (email utente oppure persona collegata
// in unita_persone) — evita l'esposizione di comunicazioni di altri destinatari.
$stmt = $pdo->prepare("SELECT c.id, c.oggetto, c.corpo, c.tipo, c.inviata_at, co.nome AS condominio_nome,
                        IF(SUM(cd.letto_at IS NULL) > 0, NULL, MAX(cd.letto_at)) AS letto_at
                        FROM comunicazioni_destinatari cd
                        JOIN comunicazioni c ON c.id = cd.comunicazione_id
                        JOIN condomini co ON co.id = c.condominio_id
                        JOIN condomini_users cu ON cu.condominio_id = c.condominio_id
                        JOIN users u ON u.id = cu.user_id
                        WHERE cu.user_id = :uid AND cu.approved_at IS NOT NULL AND c.stato = 'inviata'
                        AND (cd.email = u.email
                             OR cd.persona_id IN (SELECT up.persona_id FROM unita_persone up WHERE up.user_id = u.id))
                        GROUP BY c.id, c.oggetto, c.corpo, c.tipo, c.inviata_at, co.nome
                        ORDER BY c.inviata_at DESC");
$stmt->execute(['uid' => $userId]);
$comunicazioni = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Lettura/mark-as-read: azione mutante, solo via POST con token CSRF.
// Aggiorna SOLO righe destinatario con stato='inviato' e SOLO quelle che
// appartengono all'utente corrente: persona collegata in unita_persone
// oppure riga generica (persona_id NULL) con email uguale a quella utente —
// cosi' non si segnano lette righe di altre persone con la stessa email.
$readId = 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {
    $readId = (int)($_POST['read'] ?? 0);
    if ($readId > 0) {
    $pdo->prepare("UPDATE comunicazioni_destinatari cd
                    JOIN comunicazioni c ON c.id = cd.comunicazione_id
                    JOIN condomini_users cu ON cu.condominio_id = c.condominio_id
                    JOIN users u ON u.id = cu.user_id
                    SET cd.letto_at = NOW(), cd.stato = 'letto'
                    WHERE cd.comunicazione_id = :cid AND cu.user_id = :uid AND cu.approved_at IS NOT NULL
                    AND c.stato = 'inviata'
                    AND cd.stato = 'inviato'
                    AND cd.letto_at IS NULL
                    AND (cd.persona_id IN (SELECT up.persona_id FROM unita_persone up WHERE up.user_id = u.id)
                         OR (cd.email = u.email AND cd.persona_id IS NULL))")
        ->execute(['cid' => $readId, 'uid' => $userId]);
    }
}

include __DIR__ . '/../includes/header.php';
?>
<h2>Le mie comunicazioni</h2>

<?php if ($readId > 0): ?>
<?php
// Dettaglio: accessibile solo se esiste una riga destinatario dell'utente
$detailStmt = $pdo->prepare("SELECT c.*, co.nome AS condominio_nome
                            FROM comunicazioni c
                            JOIN condomini co ON co.id = c.condominio_id
                            WHERE c.id = :id AND c.stato = 'inviata'
                            AND EXISTS (
                                SELECT 1 FROM comunicazioni_destinatari cd
                                JOIN condomini_users cu ON cu.condominio_id = c.condominio_id
                                JOIN users u ON u.id = cu.user_id
                                WHERE cd.comunicazione_id = c.id
                                AND cu.user_id = :uid AND cu.approved_at IS NOT NULL
                                AND (cd.email = u.email
                                     OR cd.persona_id IN (SELECT up.persona_id FROM unita_persone up WHERE up.user_id = u.id))
                            )");
$detailStmt->execute(['id' => $readId, 'uid' => $userId]);
$detail = $detailStmt->fetch(PDO::FETCH_ASSOC);
if ($detail):
?>
<div class="card mb-4">
<div class="card-header">
    <strong><?php echo h($detail['oggetto']); ?></strong>
    <span class="badge bg-secondary"><?php echo h(ucfirst($detail['tipo'])); ?></span>
</div>
<div class="card-body">
    <p class="text-muted mb-2"><small>Da: <?php echo h($detail['condominio_nome']); ?> — <?php echo $detail['inviata_at'] ? date('d/m/Y H:i', strtotime($detail['inviata_at'])) : ''; ?></small></p>
    <div><?php echo nl2br(h($detail['corpo'])); ?></div>
</div>
</div>
<a href="comunicazioni.php" class="btn btn-secondary mb-3">Torna alla lista</a>
<?php endif; ?>
<?php endif; ?>

<table class="table table-striped">
<thead><tr><th>Data</th><th>Condominio</th><th>Oggetto</th><th>Tipo</th><th>Stato</th><th>Azione</th></tr></thead>
<tbody>
<?php if (empty($comunicazioni)): ?>
<tr><td colspan="6" class="text-center text-muted">Nessuna comunicazione ricevuta.</td></tr>
<?php endif; ?>
<?php foreach ($comunicazioni as $c): ?>
<tr class="<?php echo empty($c['letto_at']) ? 'fw-bold' : ''; ?>">
    <td><?php echo $c['inviata_at'] ? date('d/m/Y', strtotime($c['inviata_at'])) : ''; ?></td>
    <td><?php echo h($c['condominio_nome']); ?></td>
    <td><?php echo h($c['oggetto']); ?></td>
    <td><span class="badge bg-secondary"><?php echo h(ucfirst($c['tipo'])); ?></span></td>
    <td><?php echo empty($c['letto_at']) ? '<span class="badge bg-primary">Nuova</span>' : '<span class="badge bg-light text-dark">Letta</span>'; ?></td>
    <td>
        <form method="post" class="d-inline">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="read" value="<?php echo (int)$c['id']; ?>">
            <button type="submit" class="btn btn-sm btn-outline-primary">Leggi</button>
        </form>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

<?php include __DIR__ . '/../includes/footer.php'; ?>
