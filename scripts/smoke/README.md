# Prove a mano, fuori da WordPress

Tre script che fanno girare il codice vero contro **sostituti** delle funzioni di
WordPress. Servono su questa macchina, dove non c'è né un WordPress né un
database: senza di loro l'impaginatore, i template e la schermata resterebbero
codice che nessuno ha mai eseguito.

**Non sostituiscono il banco.** I sostituti sono scritti da noi: se una funzione
di WordPress si comporta diversamente da come l'abbiamo immaginata, questi script
non se ne accorgono e danno una falsa sicurezza. La suite di integrazione, quando
ci sarà, vale di più. Questi servono a trovare presto la classe di difetti che
costa meno trovare presto: una funzione che non esiste, un template che non
chiude un tag, un valore che non viene sfuggito.

## Come si lanciano

```bash
php scripts/smoke/smoke-layout.php     # impaginatore + template + motore -> un PDF vero
php scripts/smoke/smoke-screen.php     # la schermata admin -> screen.html, tag bilanciati, escape
node scripts/smoke/test-admin-js.mjs   # la stima dal vivo, in jsdom
```

`smoke-layout.php` vuole delle miniature in `scripts/smoke/thumbs/*.jpg`. Non ce
ne sono nel repo, di proposito: 27 MB di immagini finte non stanno in un plugin.
Se ne generano quante servono con qualunque cosa a portata di mano.

`test-admin-js.mjs` va lanciato **dopo** `smoke-screen.php`, che è quello che
scrive lo `screen.html` su cui poi lavora. Vuole jsdom, e lo cerca accanto a sé,
non nella radice del progetto — Node risolve gli import a partire dalla cartella
dello script:

```bash
cd scripts/smoke && npm install --no-save jsdom
```

## Cosa hanno trovato davvero

Vale la pena scriverlo, perché è la ragione per cui esistono:

* **il limite `pcre.backtrack_limit` di mPDF** — sopra i ~2500 prodotti non
  usciva nessun catalogo. Emerso solo spingendo la scala, non leggendo il codice;
* **la stima che dimenticava WordPress** — i quattro run erano misurati in un
  processo CLI nudo, quindi la stima prometteva che 5000 prodotti con foto
  stanno in 256 MB. Non ci stanno;
* due attese sbagliate nei test JS, che si sono rivelate comportamento corretto:
  spuntare una categoria porta con sé le sottocategorie, e l'ordine è quello di
  stampa (alfabetico a parità di `menu_order`), non quello degli id;
* la conferma che il **riconoscimento dei lavori abbandonati** funziona: con
  quattro lavori seminati, i due lasciati apposta in sospeso troppo a lungo
  vengono marcati falliti da soli, ognuno con la sua ragione.
