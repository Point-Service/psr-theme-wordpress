# Integrazione itinerari WordPress – contratto pubblico definitivo, schema 2
Non modificare le API luoghi, il login PSR o il sistema WordPress. Lavorare sui sorgenti aggiornati di WebApp e ComuneApp. Le nuove API sono pubbliche, GET JSON, senza chiavi/token, senza servizi routing esterni. Base: HTTPS del sito ufficiale dell'ente + /wp-json/psr/v1/itinerari. Il modulo deve essere attivo su WordPress. Namespace REST v1 invariato; schema_version=2 identifica il payload compatto (sostituisce le bozze precedenti).

## Endpoint
- GET /config: enabled (bool), archive_url (URL/null), schema_version (2), auth ("public"), site_url, lingua, comune, per_page_max (50), luoghi_api_url (URL base API esistente), valori (dizionari modalità/difficoltà/accessibilità con etichette italiane).
- GET /?page=1&per_page=20 (oppure senza slash prima del ?): {items,page,pages}; max 50 per pagina. L'elenco contiene solo i campi necessari alla scheda, non tappe o tracciati. Pagine parziali/vuote sono possibili: seguire pages.
- GET /categorie: array [{slug,nome}], facoltativo per filtri (categoria è già presente in ogni scheda).
- GET /{id}: stessi campi della scheda + descrizione, avvertenze, qr_url, tappe, tracciato.

## Scheda sintetica (elenco e dettaglio)
id (int locale al Comune), titolo, descrizione_breve, immagine (URL/null), categoria ({slug,nome}/null), modalita (walking/cycling/driving), difficolta (unknown/easy/medium/hard), accessibilita (unknown/yes/partial/no), durata_minuti (int), durata_stimata (bool), numero_tappe (int), anello (bool), in_evidenza (bool), aggiornato_gmt (ISO 8601), percorso_da_verificare (bool), distanza_metri (int/null), distanza_tipo ("percorso" se tracciato o distanza indicata dall'ente; "linea_aria" se indicativa; null se assente). Non interpretare distanza o durata come certezza di navigazione. Categoria e foto possono mancare. Non tradurre enum, usare etichette del config oppure risorse localizzate dell'app.

## Dettaglio
Campi aggiuntivi: descrizione (testo dell'itinerario), avvertenze (testo), qr_url (URL stabile al sito ufficiale, con psr_itinerario_id), tracciato (GeoJSON LineString coordinates [lng,lat] del percorso salvato, oppure null), tappe (array ordinato, max 40).
Ogni tappa contiene esattamente:
- ordine (int, 1-based), luogo_id (int)
- lat, lng (numeri, coordinate attuali dal luogo WordPress; prevalgono su coordinate di una cache luoghi più vecchia)
- visita_minuti (int), nota (stringa specifica della visita)
- orari, accesso (stringhe della scheda luogo, possono essere vuote; conservate perché meta_luogo non li espone attualmente).
Niente URL ripetuti per tappa, titolo o descrizione del luogo, immagini, CAP, indirizzo, tipi, geometrie indicative duplicate, ID duplicati, partenza/arrivo, distanza tra tappe, etichette ripetute. Ricavare i dati derivabili in app. Il QR non contiene credenziali.

## Riutilizzo API Luoghi
Dal dettaglio estrarre gli ID unici delle tappe (array Distinct di luogo_id). Riutilizzare la cache esistente per Comune+ID; recuperare i mancanti con GET /wp-json/wp/v2/luoghi?include=38,56,92&per_page=3 (una chiamata batch, per_page pari al numero di ID richiesti, max 40). Alternativa GET /wp-json/wp/v2/luoghi/38. Usare l'URL luoghi_api_url del config se necessario e validare il dominio ufficiale. Associare per id, mai per posizione nella risposta. Ordine: campo ordine della tappa. L'API esistente restituisce id, title.rendered, link, descrizione_completa e meta_luogo {immagine,descrizione,descrizione_completa,lat,lng,indirizzo,quartiere,circoscrizione,tipi_luogo}. Il tema ha una cache meta_luogo di un'ora: non promettere aggiornamenti immediati; usare le coordinate del dettaglio itinerario per navigare. Non duplicare archivi. Gestire HTML come contenuto non fidato; visualizzare testo sicuro. Se il luogo manca, mantenere la tappa come riferimento e segnalare indisponibilità; niente storia inventata. La guida WordPress usa i dati locali completi, indipendente dalle chiamate REST.

## Mappa e guida
Marker dalle coordinate delle tappe. Se tracciato non nullo, visualizzarlo; se null, collegamenti tratteggiati indicativi in ordine. Per anello aggiungere ritorno al primo punto senza duplicare la visita. Se percorso_da_verificare=true avvisare e non riutilizzare il vecchio tracciato. La distanza dalla posizione corrente e il link Google Maps sono calcolabili in app: destination=lat,lng e travelmode=walking/bicycling/driving. GPS e TTS nativi, facoltativi, in primo piano; conferma manuale tappe, pausa, ripresa, cache dei contenuti scaricati. Nessun GPS trasmesso a WordPress.

## Portale e protezioni
Aggiungere soltanto flag Itinerari comunali per ente, URL derivato dall'origine WordPress ufficiale, test GET /config. Nessuna chiave. Isolare i tenant, non accettare host arbitrari dall'app; timeout, cache breve e refresh. Solo itinerari pubblicati e abilitati all'app. HTTP 200 config enabled=false; 400 parametri invalidi; 403 IP bloccato; 404 indisponibile; 405 scrittura; 429 limite (Retry-After); 503 occupato. Protezioni PSR isolate, quota 240/min per slot IP e 2400/min globale, contatori atomici a spazio limitato, possibili collisioni slot. Nessun polling continuo. Non è protezione anti-DDoS a livello rete.

## QR
QR stabile apre la guida web senza installazione. In futuro App Links Android e Universal Links iOS sui domini ufficiali (verificare package/bundle ID, SHA-256 firma e Team ID effettivi). Validare host e ID, caricare dettaglio dal backend del Comune. Se app non installata resta il sito. QR luoghi invariati verso Google Maps. Il collegamento automatico all'app non è ancora implementato. Nessuna modifica a portale o app in questo aggiornamento.
