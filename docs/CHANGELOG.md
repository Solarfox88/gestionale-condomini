# Changelog

## v2.2.0 - Adempimenti fiscali italiani (2026-05-12)

### Nuove funzionalita
- **Dashboard fiscale** (`admin/fiscale.php`): riepilogo ritenute, scadenze scadute/imminenti, totali annuali
- **Ritenute d'acconto** (`admin/ritenute.php`): CRUD completo, calcolo automatico importo ritenuta/netto, export CSV
- **Prospetti F24** (`admin/f24.php`): creazione, collegamento ritenute, ricalcolo totali, stato versamento, export CSV
- **CU / Modello 770** (`admin/cu.php`): riepilogo compensi per fornitore/anno, export CSV CU e 770
- **Scadenziario fiscale** (`admin/scadenze-fiscali.php`): scadenze per tipo (ritenuta, F24, CU, 770, IVA, IMU), filtri, completamento
- **Anagrafica fiscale fornitori** (`admin/fornitori-fiscale.php`): regime fiscale, aliquota, codice tributo, causale, IBAN

### Database
- Nuove tabelle: `fornitori_fiscale`, `ritenute`, `f24_versamenti`, `f24_ritenute`, `scadenze_fiscali`

### Permessi
- Nuovo modulo `fiscale` (lettura/scrittura) con assegnazione a admin_studio, collaboratore, contabile
- Tenant filter su tutte le query fiscali
- Menu dropdown Fiscale visibile solo con permesso

## v2.1.0 - Hardening finale multi-tenant (2026-05-12)

### Sicurezza e permessi
- **require_permission()** applicato a tutte le 50 pagine admin (lettura) e 30 azioni POST (scrittura)
- **require_condominio_access()** su tutte le pagine detail (condominio, esercizio, assemblea, ticket, comunicazione, riparto, preventivo, unita)
- **tenant_condomini_filter()** su tutte le query model (Condomini, Unita, Persone, Documenti, Esercizi, Movimenti, Rate, Pagamenti, Tickets, Assemblee, Comunicazioni, Riparti, Preventivi)
- **Menu dinamico**: ogni voce visibile solo se l'utente ha il permesso sul modulo corrispondente
- **Download documenti**: controllo tenant prima del download
- **Seed permessi**: 29 permessi su 14 moduli, assegnati ai 9 ruoli di sistema

### Retrocompatibilita
- Single-studio (nessun studio_id): tutte le funzioni filtro restituiscono nessun filtro, comportamento identico a pre-hardening
- Legacy admin (role=admin senza studio): accesso completo (super_admin implicito)

## v2.0.0 - Multi-studio, tenant, ruoli granulari e SaaS readiness (2026-05-12)

### Nuove funzionalita

- **Multi-tenant/Studio** (`admin/studi.php`): Gestione studi/amministratori con isolamento dati, branding, limiti piano
- **Ruoli granulari** (`admin/ruoli.php`): 9 ruoli predefiniti (super_admin, admin_studio, collaboratore, contabile, tecnico, fornitore, condomino, inquilino, sola_lettura)
- **Permessi per modulo**: 28 permessi (lettura/scrittura) su 14 moduli, gestione via matrice ruolo/permesso
- **SaaS readiness**: Piani (free, base, pro, enterprise), limiti condomini/unita/storage, stato abbonamento
- **Schema DB**: Tabelle studi, ruoli, permessi, ruolo_permessi, studio_users + colonna studio_id su condomini
- **Funzioni permesso**: `user_can()`, `require_permission()`, `is_super_admin()`, `current_studio_id()`, `tenant_condomini_filter()`
- **Menu Amministrazione**: Dropdown con Utenti, Studi/Tenant, Ruoli e Permessi, Audit Log

## v1.8.0 - Audit legale, tracciabilita, blocchi e cancellazione logica (2026-05-12)

### Nuove funzionalita

- **Audit log avanzato** (`admin/audit-log.php`): Visualizzazione completa di tutti gli eventi (login, CRUD, upload/download, export, import, backup, cancellazioni) con filtri per utente, azione, entita e date
- **Cancellazione logica**: Movimenti, rate, pagamenti, documenti, persone, unita usano soft delete (`deleted_at`) invece di DELETE distruttivi
- **Tracciamento azioni critiche**: Audit log per creazione/modifica condomini, approvazione utenti, upload/download documenti, cancellazione movimenti/pagamenti
- **Schema DB aggiornato**: Colonna `deleted_at` aggiunta a movimenti, rate, pagamenti, documenti, persone, unita_immobiliari
- **Funzioni restore**: Possibilita di ripristinare record cancellati logicamente
- **Badge colorati azioni**: Visualizzazione con colori diversi per tipo azione nel log

## v1.7.0 - Import/export, migrazione dati e backup (2026-05-14)

### Nuove funzionalita

- **Import CSV** (`admin/import.php`): Import condomini, unita, persone, associazioni, rate, movimenti da file CSV con validazione, anteprima errori e import transazionale
- **Export CSV** (`admin/export.php`): Export 9 tipi dati (condomini, unita, persone, associazioni, movimenti, rate, pagamenti, morosita, documenti metadata) con filtro condominio opzionale
- **Backup database** (`admin/backup.php`): Export SQL completo con CREATE TABLE + INSERT, ripristinabile via phpMyAdmin o CLI
- **Backup documenti**: Download archivio ZIP di tutti i file in storage/
- **Template CSV scaricabili**: Template per ogni tipo di import con intestazioni e formato corretto
- **Log backup**: Tracciamento automatico nel log audit di ogni export/import/backup
- **Menu Strumenti**: Dropdown con Import CSV, Export CSV, Backup
- **Statistiche DB**: Dimensione database, storage, conteggio righe per tabella

## v1.6.0 - Area condòmino evoluta (2026-05-14)

### Nuove funzionalita

- **Dashboard condomino potenziata**: 6 widget (condomini, saldo residuo, rate aperte, rate scadute, pagamenti, comunicazioni non lette) + card rate, documenti recenti, prossime assemblee, ticket aperti, form rapido nuovo ticket
- **Le mie unita** (`area-condomino/unita.php`): Elenco unita associate con condominio, scala/piano/interno, ruolo (proprietario/inquilino/etc), percentuale, millesimi, date rapporto
- **Rate e pagamenti** (`area-condomino/rate-pagamenti.php`): Tab rate aperte/pagate, totali dovuto/pagato/residuo, istruzioni bonifico con IBAN e causale suggerita, storico pagamenti
- **Assemblee** (`area-condomino/assemblee.php`): Lista assemblee con dettaglio, ordine del giorno numerato, verbale, stato, date convocazioni
- **Profilo evoluto** (`area-condomino/profilo.php`): Dati personali con telefono e codice fiscale, cambio password con conferma, privacy e consensi (email/SMS) con informativa GDPR
- **Menu navigazione condomino**: 6 voci (Dashboard, Le mie unita, Rate e pagamenti, Assemblee, Comunicazioni, Profilo)

### Miglioramenti

- Accesso protetto: ogni pagina area condomino verifica login e associazione condominio
- Ticket: visualizzazione messaggi pubblici con risposte inline
- Comunicazioni: stato lettura integrato nella dashboard

## v1.5.0 - Comunicazioni massive, notifiche e solleciti (2026-05-14)

### Nuove funzionalita

- **Comunicazioni**: Creazione e invio comunicazioni per condominio con destinatari automatici (tutti, per scala, singola unita, singola persona)
- **Template comunicazioni**: 4 template base (sollecito, convocazione, verbale, generico) con variabili placeholder
- **Invio email**: Supporto SMTP configurabile da pannello + fallback su mail() PHP
- **Impostazioni email**: Pagina configurazione SMTP con test connessione e invio di test
- **Solleciti da morosita**: Creazione sollecito massivo direttamente dalla pagina morosita
- **Tracciamento invii**: Log email con stato invio/errore, tracciamento lettura destinatari
- **Area condomino**: Pagina comunicazioni ricevute con stato lettura (nuova/letta)
- **Menu aggiornato**: Dropdown Comunicazioni con link a comunicazioni, template e impostazioni email

### Database

- Nuove tabelle: `comunicazioni`, `comunicazioni_destinatari`, `email_log`, `template_comunicazioni`, `impostazioni`
- Seed: 4 template comunicazioni base

## v1.4.0 - PDF, stampe professionali e report ufficiali (2026-05-13)

### Nuove funzionalita

- **Hub stampe** (`admin/stampe.php`): Pagina centralizzata per generare tutte le stampe con selettori
- **Convocazione assemblea**: Lettera convocazione con OdG, date convocazioni e destinatari
- **Verbale assemblea**: Presenze, deleghe, millesimi, quorum, OdG e firme
- **Sollecito morosita**: Lettera sollecito con dettaglio rate scadute, residui e IBAN per pagamento
- **Situazione contabile unita**: Estratto conto completo con rate, pagamenti, intestatari e saldo
- **Bilancio preventivo**: Voci per categoria con totali entrate, uscite e saldo
- **Bilancio consuntivo**: Confronto preventivo/consuntivo con scostamenti e quadrature esercizio
- **Riparto spese**: Tabella millesimi, quote calcolate, rettifiche, esclusioni e quadratura
- **Elenco morosi**: Lista rate scadute con proprietari, residui e giorni di ritardo
- **Ricevuta pagamento**: Ricevuta singola con dati intestatario, importo e metodo
- **Scheda condominio**: Anagrafica completa, unita, intestatari, esercizi e riepilogo contabile
- **Registro documenti**: Elenco documenti con filtri per condominio e categoria

### Infrastruttura stampe

- `assets/css/print.css`: Foglio stile ottimizzato per stampa browser e salva-come-PDF
- `includes/print-header.php` / `includes/print-footer.php`: Template riutilizzabili con intestazione condominio, data stampa e footer
- Pulsante "Stampa / PDF" + "Indietro" su ogni pagina di stampa
- Pulsanti stampa aggiunti a: dettaglio assemblea, dettaglio riparto, dettaglio condominio, morosita, preventivo, consuntivo
- Voce "Stampe" aggiunta al menu di navigazione admin
- Compatibilita completa con SupportHost/cPanel (HTML puro, nessuna libreria esterna)

## v1.3.0 - Riparti millesimali avanzati (2026-05-13)

### Nuove funzionalita

- **Tabelle millesimali personalizzate**: Creazione di tabelle millesimali custom per condominio (es. giardino, garage), con valori per unita e totale quadratura
- **Riparti avanzati**: Categoria spesa, filtro per scala/palazzina, tabella personalizzata, spese individuali (100% su una unita)
- **Esclusione unita da riparto**: Possibilita di escludere/includere singole unita dal calcolo con ricalcolo automatico
- **Rettifica manuale quote**: Modifica importo per singola unita prima dell'approvazione, con possibilita di reset
- **Controllo differenza**: Avviso visivo se somma quote effettive non quadra con importo totale
- **Report/CSV riparto**: Esportazione CSV dettaglio quote con millesimi, importi calcolati, rettifiche, esclusioni
- **Rate collegate a riparto**: Le rate generate da riparto mantengono il riferimento (`riparto_id`) per tracciabilita
- **Pagina millesimi potenziata**: Tab standard + tab tabelle personalizzate con CRUD completo e quadratura live

### Database

- Nuove tabelle: `tabelle_millesimali`, `millesimi_personalizzati`
- Colonne aggiunte a `riparti`: `tabella_personalizzata_id`, `categoria_id`, `scala_filtro`
- Colonne aggiunte a `riparti_dettaglio`: `esclusa`, `importo_rettificato`
- Colonna aggiunta a `rate`: `riparto_id`
- Tipo spesa esteso con `individuale`

## v1.2.0 - Contabilita professionale (2026-05-13)

### Nuove funzionalita

- **Preventivi**: CRUD bilancio preventivo per esercizio con voci per categoria (entrate/uscite previste), approvazione, totali automatici
- **Consuntivi**: Calcolo automatico da movimenti reali raggruppati per categoria, confronto preventivo vs consuntivo con scostamenti, quadrature contabili (entrate, uscite, saldo, rate emesse, incassato, residuo), esportazione CSV
- **Chiusura esercizio**: Workflow aperto→chiuso con conferma, blocco modifiche su movimenti/rate/pagamenti per esercizi chiusi, riapertura solo admin
- **Conguagli**: Calcolo automatico conguagli per unita (quota spettante vs pagato), generazione rate di conguaglio con scadenza personalizzabile
- **Quadrature contabili**: Widget con totali entrate/uscite/saldo/rate/incassato/residuo in esercizio-detail e consuntivi
- **Dashboard admin potenziata**: Esercizi aperti con link consuntivo, sezione contabilita con link rapidi preventivi/consuntivi

### Sicurezza

- Blocco creazione/eliminazione movimenti su esercizi chiusi
- Blocco creazione/pagamento/eliminazione rate su esercizi chiusi
- Blocco eliminazione pagamenti su esercizi chiusi
- Audit log per chiusura/riapertura esercizio, approvazione preventivo

### Database

- Nuove tabelle: `preventivi`, `preventivo_voci`, `conguagli`

## v1.1.0 - Pre-produzione SupportHost (2026-05-13)

### Hardening sicurezza

- Sessioni: aggiunto `use_strict_mode`, `cookie_httponly`, `cookie_samesite=Lax`
- Tutti i redirect e link usano `url()` helper per supporto sottocartella (BASE_URL)
- `h()` reso null-safe (`?string` con null coalescing)
- Download documenti usa nome file originale

### Fix

- Tutti i percorsi hardcoded `/admin/...` sostituiti con `url('/admin/...')`
- Redirect login/logout/register usano `url()` per compatibilita sottocartella
- Header navbar completamente aggiornato con `url()` su tutti i link

### Configurazione

- Aggiunta costante `BASE_URL` in `config/config.php` per installazione in sottocartella
- Aggiunta funzione `url()` helper per generare percorsi corretti
- Documentazione aggiornata con istruzioni BASE_URL

### Test E2E

- 56 test E2E automatizzati passano (login, CRUD, pagamenti, area condomino, sicurezza, audit log)
- Copertura: homepage, login, 17 pagine admin, condominio, persona, unita, esercizio, movimento, rata, pagamento, ticket, assemblea, morosita, report, CSV export, registrazione, approvazione utente, area condomino, controllo accessi

## v1.0.0 - Versione completa (2026-05-12)

### Nuove funzionalita

- **Dashboard admin completa**: widget con contatori condomini, unita, persone, ticket aperti, rate in scadenza, morosita totale, saldo movimenti, prossime assemblee, documenti recenti
- **Dettaglio condominio**: scheda anagrafica + 6 tab (unita, documenti, esercizi, rate, ticket, assemblee)
- **Categorie spesa**: CRUD completo con 10 categorie di default nel seed
- **Esercizi contabili**: CRUD + dettaglio con riepilogo entrate/uscite/saldo + lista movimenti
- **Movimenti/Prima nota**: filtri per condominio/esercizio/tipo, dropdown categorie/persone/unita, saldo progressivo, eliminazione
- **Rate**: filtri per condominio/stato, pagamento tramite modal, aggiornamento automatico stato scaduta, creazione manuale
- **Pagamenti**: pagina standalone con storico completo, filtro per condominio
- **Morosita**: elenco rate scadute, calcolo residuo e giorni ritardo, esportazione CSV, stampa
- **Ticket dettaglio**: messaggi, note interne (visibili solo admin), cambio stato/priorita/categoria/assegnazione
- **Assemblee dettaglio**: modifica, registrazione presenze con millesimi, cambio stato, verbale
- **Report**: 6 tipi di report (condomini, unita, persone, movimenti, rate, pagamenti) con visualizzazione e esportazione CSV
- **Area condomino**: dashboard completa (condomini, rate, documenti, ticket, assemblee), profilo con cambio password, vista ticket con messaggi, creazione ticket
- **Persone**: ricerca, dettaglio/modifica, eliminazione, unita collegate
- **Audit log**: tracciamento login, creazioni, modifiche, eliminazioni, pagamenti
- **Menu header**: dropdown organizzati (Anagrafiche, Contabilita, Pagamenti) + nome utente visibile
- **Seed SQL**: categorie spesa base + admin demo

### Miglioramenti

- `Helpers.php`: funzioni centralizzate (h(), format_euro(), stato_badge(), audit_log(), current_user(), csrf_field(), csrf_verify())
- Login aggiornato con tracciamento last_login_at e audit log
- Auth.php: aggiunta change_password(), get_user(), update_user_profile()
- Tutte le classi app/* potenziate con metodi completi (find, create, update, delete, filtri)

### Sicurezza

- CSRF token su tutti i form POST
- Prepared statements in tutte le query
- htmlspecialchars() su tutti gli output
- Audit log per azioni principali
- Controllo permessi su ogni pagina admin

## v0.3.0 - Fase 4: Riparti e millesimi (2026-05-10)

- Millesimi: vista/modifica bulk per condominio con controllo somma 1000
- Riparti: creazione, calcolo quote, approvazione, generazione automatica rate
- Workflow stati: bozza -> calcolato -> approvato -> rate_generate

## v0.2.0 - Fase 2-3: Moduli base (2026-05-08)

- Persone CRUD
- Unita immobiliari CRUD + associazioni
- Ticket base
- Assemblee base
- Utenti admin (approvazione, ruoli)
- Area condomino dashboard base

## v0.1.0 - Setup iniziale (2026-05-06)

- Struttura progetto (config, app, admin, area-condomino, includes, assets, database, storage)
- Autenticazione (login, logout, registrazione)
- Condomini CRUD
- Documenti upload/download
- Schema SQL base
- Fix sicurezza (smart quotes, CSRF, .htaccess)
- CI GitHub Actions (PHP syntax check)
