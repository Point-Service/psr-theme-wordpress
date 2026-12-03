# PSR - Gestione segnalazioni (candidato)

Il modulo amplia il post type esistente `segnala_disservizio`, senza creare account WordPress per i cittadini.
Tutti i parametri sono attivi di default: modulo, verifica OTP delle nuove richieste, ricevuta, notifiche, GPS facoltativo.
Le impostazioni sono sotto Segnalazioni disservizio > Configurazione tracciamento. Gli operatori con gli attuali permessi di lettura/modifica della pratica possono utilizzare Gestisci pratica.

- OTP separato dal login amministrativo; riuso di psr_otp_smtp_enabled / psr_otp_smtp_send, altrimenti wp_mail.
- Sessioni HTTPS con cookie HttpOnly/SameSite Strict e scadenza. Nessun OTP in chiaro nel DB.
- Nessun accesso alle pratiche storiche senza e-mail verificata al momento dell'invio.
- GPS una sola acquisizione su azione dell'utente, esclusivamente per categorie territoriali, nessuna posizione obbligatoria.
- Gli allegati di lavorazione restano privati, salvo condivisione esplicita con la casella verificata. PDF semplici e immagini con le protezioni esistenti, massimo 2 MB per file e 8 allegati aggiuntivi.
- Le note interne non sono inviate né mostrate ai cittadini. Notifiche solo per pratiche verificate.
- La disattivazione del modulo ripristina il flusso di invio precedente senza cancellare i dati. In emergenza: definire PSR_CASE_TRACKING_ENABLED=false in wp-config.php.
- SMTP dedicato configurato ma non funzionante: l'OTP non è bypassato. Verificare effettiva consegna su un sito pilota prima di attivare su tutti gli enti.
- Verificare informativa privacy, tempi di conservazione, accessibilità mobile, upload e invio reale di posta. L'identificazione è della casella, non della persona fisica.
- Il workflow GitHub Actions usa WordPress/MySQL isolati e trasporto mail simulato. Non invia messaggi ai cittadini e non usa dati comunali.
