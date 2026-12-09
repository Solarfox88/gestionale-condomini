<?php
require_once __DIR__ . '/../config/config.php';

class FornitoriFiscale
{
    public static function find(int $personaId): ?array
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT * FROM fornitori_fiscale WHERE persona_id = :pid AND deleted_at IS NULL');
        $stmt->execute(['pid' => $personaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function save(int $personaId, array $data): bool
    {
        global $pdo;
        $existing = self::find($personaId);
        if (!$existing) {
            // Verifica anche record soft-deleted (vincolo UNIQUE su persona_id)
            $chk = $pdo->prepare('SELECT id FROM fornitori_fiscale WHERE persona_id = :pid');
            $chk->execute(['pid' => $personaId]);
            if ($chk->fetchColumn()) {
                $existing = ['id' => true];
            }
        }
        if ($existing) {
            $stmt = $pdo->prepare('UPDATE fornitori_fiscale SET regime_fiscale=:regime, tipo_ritenuta=:tipo_rit, aliquota_ritenuta=:aliquota, codice_tributo=:codice, causale_pagamento=:causale, iban=:iban, banca=:banca, note=:note, deleted_at=NULL, updated_at=NOW() WHERE persona_id=:pid');
        } else {
            $stmt = $pdo->prepare('INSERT INTO fornitori_fiscale (persona_id, regime_fiscale, tipo_ritenuta, aliquota_ritenuta, codice_tributo, causale_pagamento, iban, banca, note) VALUES (:pid, :regime, :tipo_rit, :aliquota, :codice, :causale, :iban, :banca, :note)');
        }
        return $stmt->execute([
            'pid' => $personaId,
            'regime' => $data['regime_fiscale'] ?? 'ordinario',
            'tipo_rit' => $data['tipo_ritenuta'] ?? 'acconto',
            'aliquota' => (float)($data['aliquota_ritenuta'] ?? 20),
            'codice' => $data['codice_tributo'] ?? '1040',
            'causale' => $data['causale_pagamento'] ?? 'A',
            'iban' => $data['iban'] ?? null,
            'banca' => $data['banca'] ?? null,
            'note' => $data['note'] ?? null,
        ]);
    }

    public static function fornitori(): array
    {
        global $pdo;
        $stmt = $pdo->query("SELECT p.*, ff.regime_fiscale, ff.tipo_ritenuta, ff.aliquota_ritenuta, ff.codice_tributo, ff.causale_pagamento
            FROM persone p
            LEFT JOIN fornitori_fiscale ff ON ff.persona_id = p.id AND ff.deleted_at IS NULL
            WHERE p.tipo IN ('fornitore','azienda') AND p.deleted_at IS NULL
            ORDER BY p.cognome, p.nome");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
