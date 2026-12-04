# Contratto integrazione itinerari WordPress → Portale WebApp → ComuneApp

## Configurazione WordPress (Point Service)
Nell'elenco Itinerari turistici, attivare sito/API e aprire "API protette per WebApp / ComuneApp". Solo l'amministratore ID 1 con manage_options può generare, ruotare o revocare la chiave. Copiare la chiave mostrata una sola volta (64 caratteri esadecimali). Nel DB WordPress rimane solo il digest HMAC, con data e ultime quattro cifre. Il QR e la guida pubblica non richiedono chiave. Nessun cambiamento alle API esistenti o al ticket amministrativo WebApp.

## Contratto HTTP v1
Base: HTTPS del sito ufficiale dell'ente + /wp-json/psr/v1/itinerari
Header obbligatorio: X-PSR-Itinerari-Key: <chiave dell'ente>
Accept: application/json
Tutti gli endpoint sono GET, solo contenuti pubblicati, non protetti da password e abilitati all'app. Config e categorie sono metadati del modulo. Non inviare cookie WordPress o chiavi in query string.

- GET /config: enabled (bool), archive_url (string/null), schema_version (1), auth ("header"), site_url, lingua.
- GET /?page=1&per_page=20: items, page, pages. per_page da 1 a 50, page da 1 a 10000. Pagine parziali o vuote sono possibili; seguire pages, non fermarsi alla prima pagina vuota.
- GET /categorie: array di {slug,nome}.
- GET /{id}: dati del singolo itinerario e tappe ordinate. 404 per non pubblicato, non abilitato all'app, modulo disattivato o ID non disponibile.

Elenco e dettaglio: id (int, locale al Comune), titolo, descrizione_breve, descrizione, url, qr_url (permanente, attualmente query psr_itinerario_id), guida_url, immagine (URL/null), categoria ({slug,nome}/null), modalita (walking/cycling/driving), difficolta (unknown/easy/medium/hard), accessibilita (unknown/yes/partial/no), durata_minuti, durata_stimata (bool), distanza_metri (int/null), distanza_linea_aria_metri (int/null), numero_tappe, percorso_da_verificare (bool), anello (bool), in_evidenza (bool), aggiornato_gmt, lingua, origine_tracciato (ors/manuale/null), app, avvertenze.
Dettaglio: tappe [{ordine,luogo_id,titolo,url,immagine,indirizzo,descrizione,descrizione_estesa,orari,accesso,lat,lng,visita_minuti,nota,google_maps_url,aggiornato_gmt}], tracciato: GeoJSON LineString {type:"LineString",coordinates:[[lng,lat],...]} oppure null. Gli orari, accesso e testi provengono dal luogo originale. Nessun tracking o dati personali del turista.

HTTP: 200 OK; 400 parametri invalidi; 401 chiave assente/errata/revocata; 403 HTTP non sicuro; 404 itinerario non disponibile; 429 quota temporanea (Retry-After); 503 servizio occupato. Config con enabled=false è una risposta valida, non un errore. Limite predefinito 600 richieste valide al minuto per sito, configurabile con PSR_ITIN_API_READ_PER_MINUTE. Risposte private/no-store: escludere questi percorsi da eventuali cache CDN/reverse proxy, senza modificare la cache delle pagine pubbliche. Se HTTPS è terminato da un proxy fidato, configurare correttamente is_ssl() nel server, mai fidarsi di header arbitrari. Non loggare la chiave.

## Lavoro da svolgere nella chat WebApp
1. Portale amministrativo: sezione Itinerari per ente, flag attivazione, base URL HTTPS del WordPress ufficiale, chiave mascherata e cifrata lato server, pulsante Test connessione (GET /config), stato e link pagina pubblica. Accesso soltanto a operatori autorizzati del tenant. Non usare dati dal client per scegliere un dominio arbitrario: usare l'origine ufficiale registrata nel DB, bloccare SSRF e redirect verso altri host. Non esporre la chiave in API di configurazione, HTML o log.
2. Backend WebApp: proxy di sola lettura per elenco e dettaglio, chiave aggiunta esclusivamente server-side. Risolvere ente dal registro server, applicare limiti, cache per ente e richiesta, timeout e refresh, mai servire contenuti di un altro ente. La chiave autentica solo il backend verso WP; l'app turistica può essere pubblica. Prevedere 401/403/429/503 e modulo disattivato senza crash.
3. ComuneApp MAUI: voce "Itinerari comunali" visibile solo se abilitata dal portale e config WP enabled. Elenco nativo con categorie, durata e foto; dettaglio, mappa esistente, GPS nativo facoltativo in primo piano, TTS, avanzamento manuale e salvataggio locale. Cache dati per Comune e ID; mai salvare la chiave WP nell'app. Se anello, aggiungere ritorno al primo luogo. Se tracciato=null, non spacciare collegamenti in linea d'aria per strade.
4. QR: mantenere l'URL HTTPS stabile di WordPress come fallback. In futuro collegare Android App Links / iOS Universal Links solo dopo aver verificato package/bundle ID, SHA-256 firma Android e Team ID Apple reali; configurare assetlinks.json e apple-app-site-association sui domini ufficiali. L'app interpreta l'ID del QR, verifica Comune dal dominio registrato e carica il dettaglio tramite il backend. Il link non contiene chiavi. Il passaggio automatico QR→app non è ancora implementato. I QR luoghi continuano a puntare a Google Maps.

Nessuna modifica a WebApp o MAUI in questo aggiornamento. Usare i sorgenti aggiornati, non una versione precedente.
