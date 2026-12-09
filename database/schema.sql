-- Schema SQL definitivo progressivo per Gestionale Condomini
-- Compatibile con MySQL/MariaDB su hosting cPanel/SupportHost.
-- Include base anagrafica, documentale, contabile, ticket, assemblee e audit.

SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    phone VARCHAR(50) NULL,
    fiscal_code VARCHAR(32) NULL,
    role ENUM('admin','condomino','fornitore') NOT NULL DEFAULT 'condomino',
    status ENUM('pending','active','inactive') NOT NULL DEFAULT 'pending',
    last_login_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS studi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(190) NOT NULL,
    codice_fiscale VARCHAR(32) NULL,
    partita_iva VARCHAR(32) NULL,
    indirizzo VARCHAR(255) NULL,
    comune VARCHAR(120) NULL,
    provincia VARCHAR(10) NULL,
    cap VARCHAR(10) NULL,
    email VARCHAR(190) NULL,
    pec VARCHAR(190) NULL,
    telefono VARCHAR(50) NULL,
    logo_path VARCHAR(255) NULL,
    nome_amministratore VARCHAR(190) NULL,
    piano ENUM('free','base','pro','enterprise') NOT NULL DEFAULT 'free',
    max_condomini INT NOT NULL DEFAULT 5,
    max_unita INT NOT NULL DEFAULT 50,
    max_storage_mb INT NOT NULL DEFAULT 500,
    abbonamento_stato ENUM('attivo','scaduto','sospeso','trial') NOT NULL DEFAULT 'trial',
    abbonamento_scadenza DATE NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ruoli (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    descrizione TEXT NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS permessi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    modulo VARCHAR(100) NOT NULL,
    azione VARCHAR(50) NOT NULL,
    descrizione VARCHAR(255) NULL,
    UNIQUE KEY uq_modulo_azione (modulo, azione)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ruolo_permessi (
    ruolo_id INT NOT NULL,
    permesso_id INT NOT NULL,
    PRIMARY KEY (ruolo_id, permesso_id),
    FOREIGN KEY (ruolo_id) REFERENCES ruoli(id) ON DELETE CASCADE,
    FOREIGN KEY (permesso_id) REFERENCES permessi(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS studio_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    studio_id INT NOT NULL,
    user_id INT NOT NULL,
    ruolo_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_studio_user (studio_id, user_id),
    FOREIGN KEY (studio_id) REFERENCES studi(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (ruolo_id) REFERENCES ruoli(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS condomini (
    id INT AUTO_INCREMENT PRIMARY KEY,
    studio_id INT NULL,
    nome VARCHAR(190) NOT NULL,
    codice_fiscale VARCHAR(32) NULL,
    indirizzo VARCHAR(255) NULL,
    comune VARCHAR(120) NULL,
    provincia VARCHAR(10) NULL,
    cap VARCHAR(10) NULL,
    iban VARCHAR(34) NULL,
    banca VARCHAR(190) NULL,
    email VARCHAR(190) NULL,
    pec VARCHAR(190) NULL,
    note TEXT NULL,
    status ENUM('active','inactive','archived') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (studio_id) REFERENCES studi(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS unita_immobiliari (
    id INT AUTO_INCREMENT PRIMARY KEY,
    condominio_id INT NOT NULL,
    scala VARCHAR(50) NULL,
    piano VARCHAR(50) NULL,
    interno VARCHAR(50) NULL,
    subalterno VARCHAR(50) NULL,
    descrizione VARCHAR(255) NULL,
    mq DECIMAL(10,2) NULL,
    millesimi_proprieta DECIMAL(10,4) NOT NULL DEFAULT 0,
    millesimi_scale DECIMAL(10,4) NOT NULL DEFAULT 0,
    millesimi_ascensore DECIMAL(10,4) NOT NULL DEFAULT 0,
    millesimi_riscaldamento DECIMAL(10,4) NOT NULL DEFAULT 0,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    deleted_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (condominio_id) REFERENCES condomini(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS persone (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(150) NOT NULL,
    cognome VARCHAR(150) NOT NULL,
    ragione_sociale VARCHAR(190) NULL,
    tipo ENUM('persona','azienda','fornitore') NOT NULL DEFAULT 'persona',
    codice_fiscale VARCHAR(32) NULL,
    partita_iva VARCHAR(32) NULL,
    email VARCHAR(190) NULL,
    pec VARCHAR(190) NULL,
    telefono VARCHAR(50) NULL,
    indirizzo VARCHAR(255) NULL,
    note TEXT NULL,
    deleted_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS unita_persone (
    id INT AUTO_INCREMENT PRIMARY KEY,
    unita_id INT NOT NULL,
    persona_id INT NOT NULL,
    user_id INT NULL,
    ruolo ENUM('proprietario','comproprietario','inquilino','usufruttuario','delegato','altro') NOT NULL DEFAULT 'proprietario',
    percentuale DECIMAL(5,2) NOT NULL DEFAULT 100,
    data_inizio DATE NULL,
    data_fine DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (unita_id) REFERENCES unita_immobiliari(id) ON DELETE CASCADE,
    FOREIGN KEY (persona_id) REFERENCES persone(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS condomini_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    condominio_id INT NOT NULL,
    unita_id INT NULL,
    relation_type VARCHAR(50) NOT NULL DEFAULT 'proprietario',
    approved_by INT NULL,
    approved_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (condominio_id) REFERENCES condomini(id) ON DELETE CASCADE,
    FOREIGN KEY (unita_id) REFERENCES unita_immobiliari(id) ON DELETE SET NULL,
    FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS esercizi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    condominio_id INT NOT NULL,
    nome VARCHAR(150) NOT NULL,
    data_inizio DATE NOT NULL,
    data_fine DATE NOT NULL,
    stato ENUM('bozza','aperto','chiuso') NOT NULL DEFAULT 'bozza',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (condominio_id) REFERENCES condomini(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS categorie_spesa (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(150) NOT NULL,
    descrizione TEXT NULL,
    tipo_default ENUM('entrata','uscita','entrambi') NOT NULL DEFAULT 'uscita',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS movimenti (
    id INT AUTO_INCREMENT PRIMARY KEY,
    esercizio_id INT NOT NULL,
    condominio_id INT NOT NULL,
    unita_id INT NULL,
    persona_id INT NULL,
    categoria_id INT NULL,
    tipo ENUM('entrata','uscita') NOT NULL,
    descrizione TEXT NULL,
    importo DECIMAL(10,2) NOT NULL,
    data_movimento DATE NOT NULL,
    metodo_pagamento VARCHAR(80) NULL,
    riferimento VARCHAR(190) NULL,
    deleted_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (esercizio_id) REFERENCES esercizi(id) ON DELETE CASCADE,
    FOREIGN KEY (condominio_id) REFERENCES condomini(id) ON DELETE CASCADE,
    FOREIGN KEY (unita_id) REFERENCES unita_immobiliari(id) ON DELETE SET NULL,
    FOREIGN KEY (persona_id) REFERENCES persone(id) ON DELETE SET NULL,
    FOREIGN KEY (categoria_id) REFERENCES categorie_spesa(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rate (
    id INT AUTO_INCREMENT PRIMARY KEY,
    esercizio_id INT NOT NULL,
    condominio_id INT NOT NULL,
    unita_id INT NOT NULL,
    descrizione VARCHAR(190) NOT NULL,
    importo DECIMAL(10,2) NOT NULL,
    scadenza DATE NOT NULL,
    stato ENUM('da_pagare','parziale','pagata','scaduta') NOT NULL DEFAULT 'da_pagare',
    riparto_id INT NULL,
    deleted_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (esercizio_id) REFERENCES esercizi(id) ON DELETE CASCADE,
    FOREIGN KEY (condominio_id) REFERENCES condomini(id) ON DELETE CASCADE,
    FOREIGN KEY (unita_id) REFERENCES unita_immobiliari(id) ON DELETE CASCADE,
    FOREIGN KEY (riparto_id) REFERENCES riparti(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pagamenti (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rata_id INT NOT NULL,
    persona_id INT NULL,
    data_pagamento DATE NOT NULL,
    importo DECIMAL(10,2) NOT NULL,
    metodo VARCHAR(80) NULL,
    riferimento VARCHAR(190) NULL,
    note TEXT NULL,
    deleted_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (rata_id) REFERENCES rate(id) ON DELETE CASCADE,
    FOREIGN KEY (persona_id) REFERENCES persone(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS documenti (
    id INT AUTO_INCREMENT PRIMARY KEY,
    condominio_id INT NOT NULL,
    unita_id INT NULL,
    esercizio_id INT NULL,
    titolo VARCHAR(190) NOT NULL,
    categoria VARCHAR(100) NOT NULL,
    descrizione TEXT NULL,
    file_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NULL,
    mime_type VARCHAR(120) NULL,
    visibility ENUM('pubblico','condominio','unita','privato') NOT NULL DEFAULT 'condominio',
    uploaded_by INT NOT NULL,
    deleted_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (condominio_id) REFERENCES condomini(id) ON DELETE CASCADE,
    FOREIGN KEY (unita_id) REFERENCES unita_immobiliari(id) ON DELETE SET NULL,
    FOREIGN KEY (esercizio_id) REFERENCES esercizi(id) ON DELETE SET NULL,
    FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ticket (
    id INT AUTO_INCREMENT PRIMARY KEY,
    condominio_id INT NOT NULL,
    unita_id INT NULL,
    aperto_da INT NOT NULL,
    assegnato_a INT NULL,
    titolo VARCHAR(190) NOT NULL,
    categoria VARCHAR(100) NULL,
    descrizione TEXT NOT NULL,
    priorita ENUM('bassa','media','alta','urgente') NOT NULL DEFAULT 'media',
    stato ENUM('aperto','preso_in_carico','in_attesa','in_lavorazione','risolto','chiuso','respinto') NOT NULL DEFAULT 'aperto',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (condominio_id) REFERENCES condomini(id) ON DELETE CASCADE,
    FOREIGN KEY (unita_id) REFERENCES unita_immobiliari(id) ON DELETE SET NULL,
    FOREIGN KEY (aperto_da) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (assegnato_a) REFERENCES persone(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ticket_messaggi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL,
    user_id INT NOT NULL,
    messaggio TEXT NOT NULL,
    interno TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES ticket(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS assemblee (
    id INT AUTO_INCREMENT PRIMARY KEY,
    condominio_id INT NOT NULL,
    titolo VARCHAR(190) NOT NULL,
    data_prima_convocazione DATETIME NULL,
    data_seconda_convocazione DATETIME NOT NULL,
    luogo VARCHAR(255) NULL,
    ordine_giorno TEXT NOT NULL,
    verbale TEXT NULL,
    stato ENUM('bozza','convocata','svolta','annullata') NOT NULL DEFAULT 'bozza',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (condominio_id) REFERENCES condomini(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS assemblee_presenze (
    id INT AUTO_INCREMENT PRIMARY KEY,
    assemblea_id INT NOT NULL,
    persona_id INT NOT NULL,
    unita_id INT NULL,
    presente TINYINT(1) NOT NULL DEFAULT 0,
    delegato_da INT NULL,
    millesimi_presenti DECIMAL(10,4) NOT NULL DEFAULT 0,
    FOREIGN KEY (assemblea_id) REFERENCES assemblee(id) ON DELETE CASCADE,
    FOREIGN KEY (persona_id) REFERENCES persone(id) ON DELETE CASCADE,
    FOREIGN KEY (unita_id) REFERENCES unita_immobiliari(id) ON DELETE SET NULL,
    FOREIGN KEY (delegato_da) REFERENCES persone(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tabelle_millesimali (
    id INT AUTO_INCREMENT PRIMARY KEY,
    condominio_id INT NOT NULL,
    nome VARCHAR(190) NOT NULL,
    descrizione TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (condominio_id) REFERENCES condomini(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS millesimi_personalizzati (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tabella_id INT NOT NULL,
    unita_id INT NOT NULL,
    valore DECIMAL(10,4) NOT NULL DEFAULT 0,
    FOREIGN KEY (tabella_id) REFERENCES tabelle_millesimali(id) ON DELETE CASCADE,
    FOREIGN KEY (unita_id) REFERENCES unita_immobiliari(id) ON DELETE CASCADE,
    UNIQUE KEY uq_tabella_unita (tabella_id, unita_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS riparti (
    id INT AUTO_INCREMENT PRIMARY KEY,
    condominio_id INT NOT NULL,
    esercizio_id INT NOT NULL,
    descrizione VARCHAR(255) NOT NULL,
    tipo_millesimi ENUM('proprieta','scale','ascensore','riscaldamento','personalizzato') NOT NULL DEFAULT 'proprieta',
    tabella_personalizzata_id INT NULL,
    importo_totale DECIMAL(12,2) NOT NULL,
    tipo_spesa ENUM('ordinaria','straordinaria','individuale') NOT NULL DEFAULT 'ordinaria',
    categoria_id INT NULL,
    scala_filtro VARCHAR(50) NULL,
    stato ENUM('bozza','calcolato','approvato','rate_generate') NOT NULL DEFAULT 'bozza',
    num_rate TINYINT NOT NULL DEFAULT 1,
    note TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (condominio_id) REFERENCES condomini(id) ON DELETE CASCADE,
    FOREIGN KEY (esercizio_id) REFERENCES esercizi(id) ON DELETE CASCADE,
    FOREIGN KEY (tabella_personalizzata_id) REFERENCES tabelle_millesimali(id) ON DELETE SET NULL,
    FOREIGN KEY (categoria_id) REFERENCES categorie_spesa(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS riparti_dettaglio (
    id INT AUTO_INCREMENT PRIMARY KEY,
    riparto_id INT NOT NULL,
    unita_id INT NOT NULL,
    millesimi DECIMAL(10,4) NOT NULL DEFAULT 0,
    importo DECIMAL(12,2) NOT NULL DEFAULT 0,
    esclusa TINYINT(1) NOT NULL DEFAULT 0,
    importo_rettificato DECIMAL(12,2) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (riparto_id) REFERENCES riparti(id) ON DELETE CASCADE,
    FOREIGN KEY (unita_id) REFERENCES unita_immobiliari(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS preventivi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    esercizio_id INT NOT NULL,
    condominio_id INT NOT NULL,
    titolo VARCHAR(190) NOT NULL,
    stato ENUM('bozza','approvato') NOT NULL DEFAULT 'bozza',
    note TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (esercizio_id) REFERENCES esercizi(id) ON DELETE CASCADE,
    FOREIGN KEY (condominio_id) REFERENCES condomini(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS preventivo_voci (
    id INT AUTO_INCREMENT PRIMARY KEY,
    preventivo_id INT NOT NULL,
    categoria_id INT NULL,
    descrizione VARCHAR(255) NOT NULL,
    tipo ENUM('entrata','uscita') NOT NULL DEFAULT 'uscita',
    importo_previsto DECIMAL(12,2) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (preventivo_id) REFERENCES preventivi(id) ON DELETE CASCADE,
    FOREIGN KEY (categoria_id) REFERENCES categorie_spesa(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS conguagli (
    id INT AUTO_INCREMENT PRIMARY KEY,
    esercizio_id INT NOT NULL,
    condominio_id INT NOT NULL,
    unita_id INT NOT NULL,
    importo_previsto DECIMAL(12,2) NOT NULL DEFAULT 0,
    importo_consuntivo DECIMAL(12,2) NOT NULL DEFAULT 0,
    importo_conguaglio DECIMAL(12,2) NOT NULL DEFAULT 0,
    rata_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (esercizio_id) REFERENCES esercizi(id) ON DELETE CASCADE,
    FOREIGN KEY (condominio_id) REFERENCES condomini(id) ON DELETE CASCADE,
    FOREIGN KEY (unita_id) REFERENCES unita_immobiliari(id) ON DELETE CASCADE,
    FOREIGN KEY (rata_id) REFERENCES rate(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    action VARCHAR(100) NOT NULL,
    entity_type VARCHAR(100) NULL,
    entity_id INT NULL,
    ip_address VARCHAR(64) NULL,
    user_agent TEXT NULL,
    details TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- Comunicazioni, template, email log, impostazioni
-- =====================================================

CREATE TABLE IF NOT EXISTS impostazioni (
    chiave VARCHAR(100) PRIMARY KEY,
    valore TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS template_comunicazioni (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(190) NOT NULL,
    oggetto VARCHAR(255) NOT NULL DEFAULT '',
    corpo TEXT NOT NULL,
    tipo ENUM('sollecito','convocazione','verbale','generico') NOT NULL DEFAULT 'generico',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS comunicazioni (
    id INT AUTO_INCREMENT PRIMARY KEY,
    condominio_id INT NOT NULL,
    oggetto VARCHAR(255) NOT NULL,
    corpo TEXT NOT NULL,
    tipo ENUM('comunicazione','sollecito','convocazione','verbale') NOT NULL DEFAULT 'comunicazione',
    destinatari_tipo ENUM('tutti','scala','unita','persona','morosi') NOT NULL DEFAULT 'tutti',
    destinatari_filtro VARCHAR(255) NULL,
    stato ENUM('bozza','inviata','archiviata') NOT NULL DEFAULT 'bozza',
    template_id INT NULL,
    created_by INT NULL,
    inviata_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (condominio_id) REFERENCES condomini(id) ON DELETE CASCADE,
    assemblea_id INT NULL,
    FOREIGN KEY (template_id) REFERENCES template_comunicazioni(id) ON DELETE SET NULL,
    CONSTRAINT fk_comunicazioni_assemblea FOREIGN KEY (assemblea_id) REFERENCES assemblee(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS comunicazioni_destinatari (
    id INT AUTO_INCREMENT PRIMARY KEY,
    comunicazione_id INT NOT NULL,
    persona_id INT NULL,
    email VARCHAR(190) NULL,
    nome VARCHAR(255) NULL,
    stato ENUM('pending','inviato','errore','letto') NOT NULL DEFAULT 'pending',
    inviato_at DATETIME NULL,
    letto_at DATETIME NULL,
    errore TEXT NULL,
    FOREIGN KEY (comunicazione_id) REFERENCES comunicazioni(id) ON DELETE CASCADE,
    FOREIGN KEY (persona_id) REFERENCES persone(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS email_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    comunicazione_id INT NULL,
    destinatario_email VARCHAR(190) NOT NULL,
    oggetto VARCHAR(255) NOT NULL,
    stato ENUM('inviato','errore') NOT NULL,
    errore TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (comunicazione_id) REFERENCES comunicazioni(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Estensione dati fiscali fornitori (collegata a persone di tipo fornitore/azienda)
CREATE TABLE IF NOT EXISTS fornitori_fiscale (
    id INT AUTO_INCREMENT PRIMARY KEY,
    persona_id INT NOT NULL,
    regime_fiscale ENUM('ordinario','forfettario','minimi','esente','altro') NOT NULL DEFAULT 'ordinario',
    tipo_ritenuta ENUM('acconto','titolo_imposta','non_soggetto') NOT NULL DEFAULT 'acconto',
    aliquota_ritenuta DECIMAL(5,2) NOT NULL DEFAULT 20.00,
    codice_tributo VARCHAR(10) NOT NULL DEFAULT '1040',
    causale_pagamento VARCHAR(5) NOT NULL DEFAULT 'A',
    iban VARCHAR(34) NULL,
    banca VARCHAR(190) NULL,
    note TEXT NULL,
    deleted_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_persona_fiscale (persona_id),
    FOREIGN KEY (persona_id) REFERENCES persone(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ritenute d'acconto su movimenti/fatture fornitore
CREATE TABLE IF NOT EXISTS ritenute (
    id INT AUTO_INCREMENT PRIMARY KEY,
    condominio_id INT NOT NULL,
    esercizio_id INT NOT NULL,
    movimento_id INT NULL,
    fornitore_id INT NOT NULL,
    importo_lordo DECIMAL(12,2) NOT NULL,
    imponibile_ritenuta DECIMAL(12,2) NOT NULL,
    aliquota DECIMAL(5,2) NOT NULL DEFAULT 20.00,
    importo_ritenuta DECIMAL(12,2) NOT NULL,
    netto_pagare DECIMAL(12,2) NOT NULL,
    codice_tributo VARCHAR(10) NOT NULL DEFAULT '1040',
    causale_pagamento VARCHAR(5) NOT NULL DEFAULT 'A',
    data_fattura DATE NULL,
    numero_fattura VARCHAR(50) NULL,
    data_pagamento_fattura DATE NULL,
    data_versamento DATE NULL,
    stato ENUM('da_versare','versata','esclusa') NOT NULL DEFAULT 'da_versare',
    note TEXT NULL,
    deleted_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (condominio_id) REFERENCES condomini(id) ON DELETE CASCADE,
    FOREIGN KEY (esercizio_id) REFERENCES esercizi(id) ON DELETE CASCADE,
    FOREIGN KEY (movimento_id) REFERENCES movimenti(id) ON DELETE SET NULL,
    FOREIGN KEY (fornitore_id) REFERENCES persone(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Prospetti F24 (versamenti ritenute)
CREATE TABLE IF NOT EXISTS f24_versamenti (
    id INT AUTO_INCREMENT PRIMARY KEY,
    condominio_id INT NOT NULL,
    periodo_riferimento VARCHAR(7) NOT NULL COMMENT 'YYYY-MM',
    anno_riferimento INT NOT NULL,
    mese_riferimento INT NOT NULL,
    totale_ritenute DECIMAL(12,2) NOT NULL DEFAULT 0,
    data_scadenza DATE NOT NULL,
    data_versamento DATE NULL,
    stato ENUM('da_versare','versato','parziale') NOT NULL DEFAULT 'da_versare',
    ricevuta_path VARCHAR(255) NULL,
    note TEXT NULL,
    deleted_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (condominio_id) REFERENCES condomini(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Collegamento ritenute a versamento F24
CREATE TABLE IF NOT EXISTS f24_ritenute (
    f24_id INT NOT NULL,
    ritenuta_id INT NOT NULL,
    PRIMARY KEY (f24_id, ritenuta_id),
    FOREIGN KEY (f24_id) REFERENCES f24_versamenti(id) ON DELETE CASCADE,
    FOREIGN KEY (ritenuta_id) REFERENCES ritenute(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Scadenziario fiscale
CREATE TABLE IF NOT EXISTS scadenze_fiscali (
    id INT AUTO_INCREMENT PRIMARY KEY,
    condominio_id INT NULL COMMENT 'NULL = scadenza generica per studio',
    tipo ENUM('ritenuta','f24','cu','mod770','iva','imu','altro') NOT NULL DEFAULT 'altro',
    descrizione VARCHAR(255) NOT NULL,
    data_scadenza DATE NOT NULL,
    stato ENUM('aperta','completata','scaduta') NOT NULL DEFAULT 'aperta',
    anno_riferimento INT NULL,
    importo DECIMAL(12,2) NULL,
    note TEXT NULL,
    completata_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (condominio_id) REFERENCES condomini(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sicurezza: throttling login e recupero password

CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    ip_address VARCHAR(64) NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_attempts_email_ip (email, ip_address),
    INDEX idx_login_attempts_attempted_at (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_password_resets_token_hash (token_hash),
    INDEX idx_password_resets_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;
