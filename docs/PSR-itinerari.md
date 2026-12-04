# Itinerari turistici PSR - prima versione di sviluppo

Installazione: il modulo è caricato automaticamente tramite inc/admin/tipologie.php. Il primo accesso di un amministratore crea le capability dedicate, le categorie iniziali e aggiorna le regole permalink una sola volta. Non crea nuove tabelle. Nessuna modifica alle API di autenticazione PSR.

1. Aprire Itinerari turistici > Crea itinerario.
2. Ricercare e selezionare i luoghi già pubblicati con GPS. Il wizard propone ordine per prossimità (euristica in linea d'aria, non routing) e titolo/descrizione dalle tappe.
3. Controllare le tappe e, se necessario, disegnare un tracciato; indicare durata, distanza e accessibilità solo se verificate. In assenza di durata viene stimata, non garantita.
4. Pubblicare o salvare una bozza. Attivare sito e API dall'elenco itinerari (default OFF).
5. La pagina pubblica è l'archivio WordPress /itinerari-turistici/ (o il link restituito dall'API config). Il QR viene generato localmente per gli itinerari pubblicati e scaricato in PNG con bordo bianco; punta all'ID stabile sul dominio comunale. Se il modulo è spento, la destinazione non è disponibile.

API GET /wp-json/psr/v1/itinerari/config, /itinerari, /itinerari/categorie, /itinerari/{id}. Elenco paginato (items, page, pages), max 50; dettaglio include tappe e GeoJSON LineString [lng,lat] o null. Nessuna credenziale necessaria per dati già pubblici. I contenuti privati, protetti da password o in bozza non vengono restituiti. Se un luogo non è più pubblicato o cambia posizione, il tracciato precedente non viene distribuito e il percorso risulta da verificare. L'elenco API può contenere pagine parziali se itinerari non più validi sono stati esclusi.

Da collaudare su staging WordPress PSR con permalink, ruoli, protezioni OTP, tema mobile e API WebApp reali. Non include import GPX, traduzione automatica, salvataggio offline o implementazione MAUI. La mappa usa Leaflet e le tile OSM con attribuzione; per carichi elevati valutare un fornitore appropriato. Il QR usa qrcodejs (MIT), locale. Nessun servizio QR esterno.

L'anteprima finale usa la foto recuperata automaticamente; la bozza può essere salvata da ogni passaggio. Dall'elenco si può duplicare un itinerario in bozza e raggiungere il QR dei contenuti pubblicati. Il workflow aggiunge un test su WordPress isolato per attivazione, API, tappe non pubblicate e invalidazione del percorso.

## Routing e QR luoghi
Configurare una chiave OpenRouteService nell'elenco itinerari oppure PSR_ITIN_ORS_KEY in wp-config.php. Il calcolo avviene lato server solo per operatori autenticati, con nonce, limite per utente, cache di 30 minuti e modalità pedonale/ciclabile/auto. Nessuna chiamata a ogni visitatore. La rete stradale non certifica l'accessibilità: confermare sempre il percorso. La chiave non è esposta nel browser. In caso di errore, il wizard rimane utilizzabile manualmente. Il QR Google Maps per i luoghi è indipendente dall'attivazione del modulo itinerari ed è disponibile nella scheda pubblica e in modifica WordPress se dispone di coordinate GPS valide oppure indirizzo, CAP e Comune. I luoghi già pubblicati non devono essere salvati nuovamente. Non richiede chiave Google, punta direttamente alla posizione salvata; il QR stampato va ristampato se cambiano le coordinate. Il QR itinerario invece punta a un ID stabile.

## Revisione funzionale
Supportati percorso ad anello, importazione GPX locale (un segmento, max 3000 punti/2 MB), blocco salvataggio durante routing e verifica delle coordinate osservate dall'operatore. Indice dei luoghi collegati con migrazione a blocchi; aggiornamento sui salvataggi e duplicazioni. L'API dettaglio espone `anello` e `google_maps_url` nelle tappe. La pagina pubblica e l'app devono distinguere tracciato reale, proposta automatica e linea d'aria. I file JS/CSS usano versioni basate sulla data del file per evitare cache obsolete.

Il test browser usa HTML del wizard renderizzato da WordPress, risposte simulate del servizio routing e decodifica effettiva del QR Google Maps. Il test non contatta il provider di routing reale.

Integrazione WebApp: leggere `config` per ogni sito comunale e abilitare la voce soltanto se `enabled` è true. Usare l'URL `archive_url` per il collegamento web; per la sezione nativa usare l'elenco API paginato (filtra gli itinerari destinati all'app) e il dettaglio. Le coordinate del tracciato GeoJSON sono [longitudine,latitudine], mentre i marker usano lat/lng. Se `tracciato` è null usare solo marker e collegamenti tratteggiati; se `percorso_da_verificare` è true mostrare un avviso. Il campo `durata_stimata` indica che la durata è orientativa. Nessuna credenziale WordPress necessaria. Non memorizzare una chiave di routing nell'app.
