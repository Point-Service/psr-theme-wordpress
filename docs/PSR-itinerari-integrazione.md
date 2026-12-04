# Contratto API itinerari PSR – pubblico v1
Base: HTTPS del sito ufficiale del Comune + /wp-json/psr/v1/itinerari
GET JSON, nessuna chiave, token o login. Attivare il modulo dall'elenco WordPress; nessuna configurazione di servizi esterni.

| Endpoint | Risposta |
|---|---|
| /config | enabled, archive_url, schema_version=1, auth="public", site_url, lingua, comune, per_page_max=50 |
| /categorie | array di {slug,nome} |
| ?page=1&per_page=20 | {items,page,pages}, max 50 per pagina |
| /{id} | itinerario completo con tappe e geometrie |

## Campi
Elenco e dettaglio condividono: id (intero locale al Comune), titolo, descrizione_breve, descrizione, url, qr_url (permanente), guida_url, immagine (URL/null), categoria ({slug,nome}/null), modalita (walking/cycling/driving), modalita_label, difficolta (unknown/easy/medium/hard), difficolta_label, accessibilita (unknown/yes/partial/no), accessibilita_label, durata_minuti, durata_stimata, visita_minuti (somma visite), distanza_metri (int/null), distanza_linea_aria_metri (int/null), distanza_tipo (indicata/tracciato/linea_aria/null), tipo_tracciato (tracciato/linea_aria/solo_tappe), numero_tappe, percorso_da_verificare, anello, in_evidenza, aggiornato_gmt (ISO 8601), lingua, origine_tracciato (manuale/ors storico/null), app, avvertenze, partenza e arrivo ({lat,lng,titolo,luogo_id}).
Solo dettaglio: tappe ordinate [{ordine,luogo_id,titolo,nome_alternativo,url,immagine,indirizzo,cap,descrizione,descrizione_estesa,orari,accesso,ulteriori_informazioni,lat,lng,visita_minuti,nota,google_maps_url,indicazioni_url,distanza_precedente_linea_aria_metri,aggiornato_gmt}]. tracciato: GeoJSON LineString [lng,lat] del percorso reale inserito dall'operatore, o null. percorso_indicativo: GeoJSON LineString [lng,lat] che collega le tappe (anche ritorno se anello), o null. Non rappresenta strade. Le coordinate dei marker sono lat/lng. Se percorso_da_verificare=true non riutilizzare tracciati precedenti. Se anello=true aggiungere ritorno al primo luogo nel percorso guidato, non duplicare le visite. Distanza in linea d'aria e durata stimata non sono tempi/distanze di navigazione. I testi vengono dalle schede luoghi aggiornate; stringa vuota significa non disponibile. Solo itinerari pubblicati e abilitati all'app, nessun dato riservato. L'elenco può avere pagine parziali: seguire pages.

## Protezioni
Sola lettura, parametri limitati, blocco IP già previsti da PSR, quota automatica isolata (240 richieste/min per slot IP, 2400/min globale, IPv6 raggruppati /64, 1024 slot con possibili collisioni; nessun IP in chiaro; contatori atomici SQL, niente crescita illimitata). Rispettare 429 e Retry-After; 400 parametri invalidi, 403 IP bloccato, 404 non disponibile, 405 metodo non consentito, 503 temporaneamente occupato. Non fidarsi di header IP forniti dal client. Non è protezione anti-DDoS a livello rete. Config enabled=false è 200 valido. Risposte no-store: il portale può usare una cache applicativa breve per ente con invalidazione/refresh e controllo del flag; evitare polling continuo.

## Da sviluppare nella chat WebApp / ComuneApp
Portale: flag itinerari per Comune e URL base derivato dal dominio WordPress ufficiale, test GET /config, nessuna chiave. Backend: leggere e paginare i dati con timeout, cache breve per Comune e gestione errori; non accettare host arbitrari dall'app. App: elenco nativo e filtri locali, dettaglio, GPS nativo facoltativo, mappa, TTS, visita passo passo, memoria locale, cache offline dei contenuti scaricati. Usare (Comune,id) come identificativo. Gestire immagini/null, categorie e campi sconosciuti. Per QR aprire guida web; in futuro App Links/Universal Links con associazioni dei domini e identificativi app reali. Nessun intervento su portale o app in questo commit.
