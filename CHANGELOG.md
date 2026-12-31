# Changelog

Il formato segue [Keep a Changelog](https://keepachangelog.com/it/1.1.0/);
le versioni seguono [SemVer](https://semver.org/lang/it/).

## [Non rilasciato]

### 0.1.1 - aggiornamenti da oxywp.com, mPDF 8.4.0 (31/12/2026)

`self-update.php` e l'intestazione `Update URI`: il plugin non sta su wordpress.org,
quindi un sito non veniva mai avvisato di una versione nuova. Ora la domanda va a
oxywp.com e il pacchetto si installa solo se la sua impronta SHA-256 corrisponde a
quella pubblicata. Il file e' generato dal modello di famiglia (sito-oxysoft,
`strumenti/aggiornatore-plugin/`): si modifica il modello, mai la copia.

mPDF 8.3.1 -> 8.4.0 e FPDI 2.6.8 -> 2.6.12: `composer audit --locked --no-dev` torna
a zero avvisi. Provato con WordPress 7.2 e WooCommerce 11.4.

### Contratto di estensione 1.1 (01/09/2026)

Tre agganci per gli add-on, aggiunti per il PRO ma pubblici per chiunque:
`oxycatalog_layouts` (ci si **aggiunge** un'impaginazione, non si sostituisce il
registro), `oxycatalog_document_head` e `oxycatalog_document_body`.

Il motore raccoglie i titoli per un indice anche nel gratuito, e non lo stampa
mai: serve un `<tocpagebreak>`, che nel gratuito non emette nessuno. Raccogliere
costa un array e permette a un add-on di stampare quella pagina aggiungendo un
pezzo invece di sostituire il motore.

### Sprint 5 - traduzioni, readme, Plugin Check (01/09/2026)

**Plugin Check non trova errori.** Interfaccia e PDF escono in italiano.

- **73 stringhe** estratte nel `.pot`, 72 tradotte in italiano, `.mo` compilato.
  Restano vuote di proposito quattro voci - nome del plugin, autore e i due URL:
  sono identita', non testo.
- `readme.txt` per wordpress.org, che dice anche quel che il plugin **non** fa e
  riporta i limiti misurati invece di promettere «veloce».
- **L'intestazione del plugin prometteva copertina e indice**, che sono del PRO.
  Se n'e' accorto il `.pot`, mettendomi la frase sotto gli occhi fuori dal
  contesto. Corretta anche in `composer.json`.
- **Plugin Check, prima segnalazione**: `vendor/` senza `composer.json` accanto
  sembra strumentazione di sviluppo dimenticata. Ora il `composer.json` va nel
  pacchetto: e' cosi' che si dichiara una libreria incorporata invece di
  limitarsi ad averla.
- **Plugin Check, seconda segnalazione**: la query del contatore era costruita a
  pezzi. Era preparata correttamente, ma una query assemblata a runtime non puo'
  essere letta come sicura da chi non la sta eseguendo - e la revisione della
  directory non la esegue. Riscritta come **stringa costante** con due segnaposto
  sempre presenti e `0` a significare «niente da escludere». Nessun commento per
  zittire il controllo: e' il codice a essere cambiato.

### Prima prova su un WordPress vero (01/09/2026)

Banco di prova: WP 7.1, WooCommerce 11.0.1, 91
prodotti seminati coi casi scomodi (una categoria senza prodotti suoi, due vuote,
un prodotto in due categorie, uno esaurito, uno nascosto, uno senza foto, un
variabile, nomi accentati). Il plugin costruito con `scripts/build.sh` e
installato dallo zip, non copiato a mano.

**Quattro difetti trovati che nessuna prova locale poteva mostrare:**

- **Il prezzo dei prodotti variabili usciva doppio.** WooCommerce mette nel
  prezzo uno `<span class="screen-reader-text">` per i lettori di schermo:
  togliere i tag ne teneva il testo, e sul catalogo compariva
  `39,00 € – 71,00 €Price range: 39,00 € through 71,00 €`. Invisibile su una
  pagina web, impossibile da non vedere su carta. Estratto in `plain_price()`,
  con sette test.
- **La colonna «disponibilità» era vuota su 90 righe su 91.**
  `wc_get_stock_html()` restituisce quel che il negozio *sceglie di mostrare*, e
  per un prodotto disponibile e non gestito a magazzino non mostra niente. Ora si
  ripiega sullo stato vero: su carta conta il dato, non la preferenza di
  visualizzazione.
- **Il PDF salvato era scaricabile per URL diretta.** L'`.htaccess` non serviva a
  niente: nginx ha un blocco che serve una sessantina di estensioni da solo, pdf
  compreso, e ad Apache la richiesta non arriva mai. Misurato file per file: con
  un'estensione che nginx non conosce la richiesta passa ad Apache e il divieto
  vale. I cataloghi si salvano ora con estensione `.oxypdf` e la URL diretta
  risponde **403**.
- **`scripts/build.sh` non aveva mai girato.** Due difetti suoi: `wp i18n
  make-pot` rifiuta di partire come root e con `set -e` fermava tutto, e
  `set -o pipefail` con `grep -q` faceva fallire i controlli del pacchetto
  *proprio quando trovavano* quel che cercavano (grep chiude la pipe, unzip
  prende un SIGPIPE).

Quel che ha funzionato al primo colpo: albero e potatura delle categorie vuote,
prodotto in due categorie stampato due volte, prodotto nascosto escluso,
immagini prese nella dimensione intermedia, coda con Action Scheduler, archivio,
download dietro capability e nonce, cancellazione, e la stima — **7 pagine
previste, 7 uscite**.

### Sprint 4 - coda, archivio, download (01/09/2026)

Il tetto dei venti secondi non c'e' piu': la schermata registra il lavoro e
torna subito, la coda lo costruisce, e il file compare nell'archivio.

- **Coda** su Action Scheduler (arriva con WooCommerce). Il lavoratore e'
  idempotente: Action Scheduler ripete un'azione il cui processo e' morto, e una
  ripetizione che ricominciasse a costruire raddoppierebbe la memoria su un host
  che ha appena dimostrato di non averne abbastanza.
- **Un lavoro sa dire di essere morto.** Porta con se' quando e' stato chiesto e
  quando e' partito; chi guarda l'elenco dopo li confronta con due limiti e lo
  marca fallito, distinguendo «la coda non e' mai passata» (cron di WordPress
  spento, il caso piu' comune) da «il processo e' morto a meta'» (memoria).
  Una riga che dice «in costruzione» per sempre e' peggio di una che dice
  «fallito».
- **Archivio** degli ultimi 20 cataloghi, con stato, pagine, dimensione e data.
- **Download protetto**: capability, nonce, e il nome del file *cercato* a
  partire dall'id del lavoro, mai accettato dalla URL. Nell'indirizzo viaggia
  solo l'id.
- **Pulizia**: il file se ne va col lavoro che esce dall'archivio, e una
  manutenzione giornaliera toglie i file che nessun lavoro nomina piu' - quelli
  rimasti da un salvataggio interrotto, che sono i piu' grossi che il plugin
  crea.
- `ClockInterface`: nessun `time()` sparso, cosi' i limiti sui lavori si provano
  senza aspettare.
- 103 test unitari. phpcs e phpstan livello 8 puliti.

### Sprint 3 - la schermata (01/09/2026)

Si genera dall'interfaccia. La cosa che la distingue e' che **dice quanto costa
prima che qualcuno prema il bottone**, con numeri veri e non con un generico
«potrebbe volerci molto».

- Albero delle categorie con le spunte, il conteggio dei prodotti accanto a
  ognuna, e spuntare un ramo spunta quel che ci sta sotto.
- `ProductCounter`: **una sola interrogazione raggruppata** per tutte le
  categorie, non una per categoria. Su un negozio con duecento categorie sarebbe
  stato duecento viaggi a ogni spunta.
- `Estimate`: pagine, secondi e memoria, da un modello lineare **tarato sui
  quattro run misurati** nello Sprint 2. I coefficienti li usa anche il
  JavaScript, presi da PHP e non riscritti: due copie di un calcolo sono due
  calcoli.
- **Rifiuto preventivo** quando la selezione non entra nella memoria del sito,
  invece di dieci minuti di attesa e una pagina bianca.
- La stima ora conta anche **quel che WordPress sta gia' occupando**. I quattro
  run erano misurati in un processo CLI nudo, quindi il modello da solo
  prometteva che 5000 prodotti con foto stanno in 256 MB: non ci stanno. C'e' un
  test che tiene fermo proprio questo sbaglio.
- `Submission`: l'unico posto che legge il modulo, e in un ordine solo -
  capability, nonce, e solo dopo i valori.
- `scripts/smoke/`: tre prove a mano che fanno girare il codice vero contro
  sostituti di WordPress, perche' su questa macchina non c'e' un WordPress. Con
  un README che dice chiaramente che **non sostituiscono il banco**.
- 90 test unitari. phpcs e phpstan livello 8 puliti.

### Sprint 2 - il livello PDF (01/09/2026)

Il primo PDF vero esce: 85 prodotti su 6 pagine, accenti ed euro corretti col
DejaVu tagliato, segnalibri annidati sulle pagine giuste, pie' di pagina con la
numerazione.

- Motore **mPDF** dietro `PdfRendererInterface`, con quattro impostazioni che
  sono decisioni e non preferenze - la principale: `whitelistStreamWrappers`
  ridotto a `['file']`, che e' la porta sulla rete e per difetto e' aperta.
- **Scrittura a frammenti.** mPDF rifiuta l'HTML piu' lungo di
  `pcre.backtrack_limit` e solleva un'eccezione invece di troncare: sopra i
  ~2500 prodotti non usciva nessun catalogo. Ora `render()` prende un iterable e
  l'impaginatore spezza la tabella contando i byte, non le righe.
- `ImageResolver`: chiede a WordPress la dimensione intermedia invece
  dell'originale, e converte l'**AVIF** in JPEG con cache - mPDF il WebP lo
  gestisce da solo, l'AVIF per niente, e WordPress lo accetta dalla 6.5.
- `CollectingLogger`: tiene solo warning e oltre. mPDF chiacchiera in debug a
  ogni file aperto, e «6 avvisi» dopo un render perfetto insegna a ignorarli.
- `TableLayout` + quattro template **sovrascrivibili dal tema**
  (`oxycatalog/pdf/` nel tema, prima il figlio poi il padre).
- `CatalogBuilder`: un'interrogazione per categoria **senza i figli**, cosi' un
  prodotto in due categorie esce sotto entrambe; prezzo preso dall'HTML di
  WooCommerce e ripulito, mai ricalcolato.
- `scripts/build.sh`: taglia i font **nel build**, e controlla il pacchetto
  (barre giuste, niente file di sviluppo, niente font che dovevano sparire,
  sotto i 12 MB).
- **Scala misurata** con immagini tutte distinte: 2000 prodotti 8,3 s e 100 MB;
  5000 21,7 s e 216 MB; senza foto 20 000 in 73 s e 60 MB. Il costo sono le
  immagini, non i prodotti.
- 76 test unitari, fra cui tutte le 32 combinazioni di colonne che devono
  sommare a 100. phpcs e phpstan livello 8 puliti.

### Sprint 1 - il Domain (01/09/2026)

Tutto PHP puro: nessuna funzione WordPress, nessun `$wpdb`. **30 test unitari
verdi in 8 millisecondi, senza database** - che su questa macchina, dove Postgres
e Docker non ci sono, e' l'unica suite che gira in locale.

- `Category` e `CategoryTree`: l'albero costruito da una lista piatta.
  - l'ordine e' quello del negozio (`menu_order`), e solo a parita' il nome, con
    `strnatcasecmp` perche' "Size 10" viene dopo "Size 2";
  - una categoria **il cui genitore manca diventa radice**: e' il caso normale,
    non l'eccezione, perche' appena si spunta una sola sottocategoria il suo
    genitore non e' nell'insieme. Scartarla stamperebbe un catalogo vuoto;
  - un **ciclo** di parent (impossibile dall'interfaccia, visto dopo un import
    sbagliato) viene interrotto invece di far girare a vuoto la richiesta;
  - `expand()` risponde in ordine di stampa, non di spunta.
- `Section`, `ProductRow`, `Catalog`: le sezioni e le righe.
  - `Catalog::prune()` toglie le intestazioni vuote **ma tiene quella che ha
    qualcosa piu' sotto**: una categoria usata come solo titolo e' un negozio
    ordinato, non un difetto. Una passata all'indietro, cosi' i figli arrivano
    prima del genitore che deve decidere;
  - un prodotto in due categorie **si stampa due volte**: `row_count()` conta le
    stampe, `product_count()` i prodotti distinti.
- `CatalogRequest`: quel che un modulo ha il permesso di chiedere. Un layout
  sconosciuto ricade sulla tabella invece di rompersi - e' come si presenta un
  negozio il giorno in cui scade la licenza PRO.
- `phpcs`, `phpstan` livello 8 e `phpunit` tutti puliti.

### Sprint 0 — bootstrap (01/09/2026)

- Identità bloccata: `oxycatalog-for-woocommerce`, namespace `Oxysoft\OxyCatalog`,
  prefisso `oxycatalog_`. Nome verificato libero su wordpress.org, Packagist e GitHub.
- Avvio del plugin con guardie su PHP, WordPress e WooCommerce, e dichiarazione
  di compatibilità HPOS.
- Container dei servizi con l'aggancio `oxycatalog_register_services`, perché il
  PRO possa sostituire un servizio senza toccare un file del gratuito.
- Capability `oxycatalog_generate`, concessa anche a `init` e non solo
  all'attivazione: `shop_manager` può non esistere ancora quando si attiva.
- Impostazioni in una riga sola, non autoloaded.
- Cartella di lavoro in uploads con suffisso casuale per sito, `.htaccess` e
  `index.html`; il suffisso è la protezione vera, l'`.htaccess` non vale dove
  davanti c'è nginx.
- Disinstallazione che toglie capability, opzioni e PDF generati.
- Pagina «PDF Catalogue» sotto WooCommerce (per ora solo il titolo).
- Motore PDF scelto e **misurato**: mPDF 8.3.1, pacchetto 12,4 MB scompattato e
  5,5 MB di zip coi soli font DejaVu.
- Icona nei formati di wordpress.org.
- Nel gratuito **una sola
  impaginazione**, la tabella con miniatura. Copertina, indice, griglia con foto e
  scheda a piena pagina passano al PRO. Restano gratuiti i segnalibri PDF, che non
  si stampano e senza i quali un catalogo lungo non si sfoglia.
- Il motore resta mPDF anche nel gratuito: il PRO estende e non si porta un motore
  suo, se no il PDF cambierebbe aspetto il giorno dell'acquisto.
