# Sedute del Consiglio comunale nell’Agenda intelligente

Per integrare la WebApp o ComuneApp, usare il feed pubblico del sito WordPress ufficiale di ciascun ente. La sorgente è il contenuto **Consiglio comunale** già compilato dalla redazione. La visibilità segue l’impostazione del portale per l’elenco dei Consigli comunali. Entrambe le chiamate sono GET in sola lettura e funzionano senza credenziali.

## URL da usare

| Uso | Percorso dalla radice del sito WordPress |
| --- | --- |
| Sedute del mese visualizzato | `/wp-json/psr/v1/consiglio-comunale?dal=2026-12-01&al=2026-12-31&page=1&per_page=50` |
| Ordine del giorno e diretta della singola seduta | `/wp-json/psr/v1/consiglio-comunale/{id}` |

Esempio per il sito di [Motta Camastra, dicembre 2026](https://comune.mottacamastra.me.it/wp-json/psr/v1/consiglio-comunale?dal=2026-12-01&al=2026-12-31&page=1&per_page=50). Per il dettaglio, usare un `id` effettivamente ricevuto dall’elenco dello stesso ente. Il percorso presuppone che il sito esegua la versione del tema che include questa API.

## Elenco e intervalli

| Parametro | Regola |
| --- | --- |
| `dal`, `al` | Date civili in formato `YYYY-MM-DD`. Entrambe comprese. Durata massima di 366 giorni inclusi. |
| Solo `dal` | 30 giorni a partire da `dal`, compreso. |
| Solo `al` | 30 giorni fino ad `al`, compreso. |
| Nessuna data | Oggi nel fuso del sito e i 29 giorni successivi. Per l’Agenda è preferibile inviare sempre i due estremi della vista richiesta. |
| `page` | Intero da 1 a 10000. Il valore predefinito è 1. |
| `per_page` | Intero da 1 a 50. Il valore predefinito è 20. |

La risposta include la versione del contratto, lo stato del modulo, il fuso WordPress, l’intervallo effettivo e la paginazione. L’elenco è ordinato per data della seduta e, a parità di giorno, per ID. Per ottenere un ordine cronologico nella vista giornaliera, ordinare le righe anche per `ora_inizio`. Gli orari presenti usano il formato a 24 ore `HH:mm`.

**Esempio JSON interamente fittizio** per una seduta di un ente dimostrativo.

```json
{
  "schema_version": 1,
  "enabled": true,
  "timezone": "Europe/Rome",
  "dal": "2026-12-01",
  "al": "2026-12-31",
  "page": 1,
  "pages": 1,
  "items": [
    {
      "id": 123,
      "titolo": "Convocazione del Consiglio comunale",
      "descrizione_breve": "Seduta ordinaria.",
      "data": "2026-12-14",
      "ora_inizio": "18:30",
      "ora_fine": null,
      "url": "https://comune.example/consiglio/seduta-dicembre/"
    }
  ]
}
```

## Dettaglio da aprire su richiesta

La risposta positiva del dettaglio è un singolo oggetto con tutti i campi della riga, più `ordine_del_giorno` e `url_streaming`. Il primo è testo semplice e può essere vuoto. Conservare gli a capo e visualizzare il testo in un controllo che effettui l’escape. Il secondo è un URL HTTP o HTTPS oppure `null`. Mostrare il pulsante della diretta solo in presenza dell’URL. Per la scheda istituzionale usare il permalink `url` restituito da WordPress.

Una data di seduta valida è necessaria per entrare nell’elenco. I campi `ora_inizio` e `ora_fine` possono mancare indipendentemente e in tal caso valgono `null`. Mantenere il giorno civile di `data` anche se il dispositivo si trova in un altro fuso. Usare `timezone` quando serve interpretare l’ora locale. Evitare di ricavare un orario di mezzanotte, una durata, un luogo, uno stato di annullamento o un numero di punti dell’ordine del giorno dal titolo o dalla descrizione. La pagina ufficiale resta il riferimento per le informazioni redazionali e gli eventuali allegati.

## Integrazione per Codex

1. Aggiungere **Consiglio comunale** tra le fonti dell’Agenda e richiedere l’intervallo effettivamente visibile. Derivare la base REST dalla configurazione WordPress dell’ente selezionato. Il dominio di Motta Camastra nell’esempio serve soltanto al relativo ente.
2. Assegnare alle voci la chiave composta `(ente, "consiglio_comunale", id)`. Aggiornare la stessa voce quando cambiano titolo, data o orari. Tenere distinta la categoria dalle altre fonti anche quando gli ID numerici coincidono.
3. Per ogni intervallo iniziare da pagina 1 e raccogliere tutte le pagine fino a `pages`, anche se una pagina è vuota o contiene meno righe di `per_page`. Solo dopo aver ricevuto e validato l’intero risultato dello stesso ente e intervallo, sostituire le voci di **questa fonte** nell’intervallo richiesto. Un risultato valido e vuoto rimuove le precedenti sedute nell’intervallo. Un aggiornamento più vecchio o per un ente precedentemente selezionato deve restare isolato dalla vista corrente.
4. Aprire subito il calendario con le altre fonti disponibili. Richiedere il dettaglio solo quando il cittadino apre una seduta. Presentare ordine del giorno, scheda ufficiale e diretta in base ai campi ricevuti.

| Esito | Comportamento del client |
| --- | --- |
| Elenco `200`, `enabled: true`, zero sedute | Mostrare le altre categorie e aggiornare normalmente la cache della fonte per l’intervallo. |
| Elenco `200`, `enabled: false` | Il Comune ha disattivato la pubblicazione del modulo. Nascondere anche le sedute memorizzate per questa fonte dell’ente. Rivalutare lo stato al successivo aggiornamento. |
| Elenco `404` | Trattare la fonte come indisponibile per quell’ente. Può accadere con una versione precedente del tema. Evitare errori bloccanti e riprovare con il normale aggiornamento. |
| Dettaglio `404` | Mostrare «Seduta non disponibile». Il dettaglio restituisce un esito generico anche quando il modulo è disattivato o la scheda non è più pubblica. Aggiornare l’elenco per riallineare la vista. |
| `400` | Correggere date o paginazione. Per intervalli oltre i 366 giorni suddividere la lettura in finestre valide. |
| Timeout, `429`, `5xx`, JSON incompleto o versione non supportata | Conservare l’ultimo elenco completo eventualmente disponibile, indicare che l’aggiornamento della fonte non è riuscito e riprovare successivamente. Una risposta parziale non deve cancellare dati già acquisiti. |

Per il collaudo del client verificare un mese con sedute nei giorni estremi, una seduta senza ora di fine, un intervallo vuoto, il cambio di ente e un’interruzione tra due pagine. Verificare anche che la disattivazione del modulo rimuova le sedute dalla vista e lasci consultabili eventi, differenziata e promemoria.
