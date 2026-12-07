# WooCommerce B2B Product Grouping

[English](#english) | [Italiano](#italiano)

## English

A set of WooCommerce customizations for a B2B catalog. It presents related products together in search results and product pages, making it easier to compare individual items and add them to the cart. This is a customized grouping mechanism; it does not create native WooCommerce variable products.

### Features

- Groups search results using catalog naming conventions, including family products whose SKU starts with `00_` and name-based groups without such a parent.
- Extends product search to include SKU matches.
- Displays related products in tables with SKU, barcode, custom fields, price, stock and quantity controls.
- Provides AJAX add-to-cart controls for individual items and uses WooCommerce price display methods.
- On a `00_` product page, replaces the parent's standard purchase control with a table of matching items.

### Repository files

- `group-product.php`: search grouping, SKU search, result tables and related cart and display hooks.
- `prodotti-interni.php`: related-item table and purchase controls on `00_` product pages.

### Integration and considerations

- These files contain PHP snippets, not a packaged installable WordPress plugin. They require integration into an appropriate WordPress/WooCommerce environment; adapt PHP opening tags to the integration method and test in staging.
- Grouping relies on the store's SKU and product-title conventions. Parent associations are inferred from product names rather than native WooCommerce variation relationships, so review matches for the target catalog.
- Barcode and extra columns read specific product metadata fields, including Danea Easyfatt-related fields; other stores may need different mappings.
- Search processing reads the published product catalog and performs additional matching queries. Evaluate performance and result accuracy with the actual catalog size and theme.
- The backorder filters in `group-product.php` are not limited to grouped items and can override failed add-to-cart validation for products allowing backorders. Review their interaction with other plugins before deployment.
- Uses WooCommerce hooks and jQuery; theme layout, AJAX cart behavior and third-party integrations should be verified in staging.

### Technologies

PHP, WordPress, WooCommerce, SQL, JavaScript, jQuery and CSS.

---

## Italiano

Insieme di personalizzazioni WooCommerce per un catalogo B2B. Presenta prodotti correlati insieme nei risultati di ricerca e nelle pagine prodotto, facilitando il confronto e l'aggiunta al carrello dei singoli articoli. È un meccanismo di raggruppamento personalizzato: non crea prodotti variabili nativi di WooCommerce.

### Funzionalità

- Raggruppa i risultati di ricerca seguendo le convenzioni del catalogo, inclusi i prodotti famiglia con SKU che inizia per `00_` e i gruppi basati sul nome senza un prodotto padre di questo tipo.
- Estende la ricerca dei prodotti alle corrispondenze per SKU.
- Mostra gli articoli correlati in tabelle con SKU, codice a barre, campi personalizzati, prezzo, disponibilità e controlli di quantità.
- Permette l'aggiunta AJAX dei singoli articoli al carrello e utilizza i metodi WooCommerce per la visualizzazione dei prezzi.
- Nella pagina di un prodotto con SKU `00_`, sostituisce il normale controllo di acquisto del padre con una tabella di articoli corrispondenti.

### File del repository

- `group-product.php`: raggruppamento nella ricerca, ricerca per SKU, tabelle dei risultati e relativi hook per carrello e visualizzazione.
- `prodotti-interni.php`: tabella degli articoli correlati e controlli di acquisto nelle pagine prodotto `00_`.

### Integrazione e aspetti da valutare

- I file contengono snippet PHP, non un plugin WordPress installabile come pacchetto. Richiedono l'integrazione in un ambiente WordPress/WooCommerce appropriato; adatta i tag PHP al metodo scelto e verifica in staging.
- Il raggruppamento dipende dalle convenzioni del negozio per SKU e nomi dei prodotti. Le associazioni al padre sono dedotte dai nomi e non sono relazioni native tra variazioni WooCommerce: verifica le corrispondenze sul catalogo effettivo.
- Codice a barre e colonne aggiuntive leggono metadati specifici dei prodotti, inclusi campi legati a Danea Easyfatt; altri negozi potrebbero richiedere mappature diverse.
- La ricerca legge il catalogo dei prodotti pubblicati ed esegue ulteriori query di corrispondenza. Valuta prestazioni e precisione con le dimensioni reali del catalogo e il tema in uso.
- I filtri per i backorder in `group-product.php` non sono limitati agli articoli raggruppati e possono superare una validazione di aggiunta al carrello non riuscita per prodotti che consentono ordini arretrati. Verifica le interazioni con gli altri plugin prima del rilascio.
- Utilizza hook WooCommerce e jQuery; verifica in staging il layout del tema, il carrello AJAX e le integrazioni di terze parti.

### Tecnologie

PHP, WordPress, WooCommerce, SQL, JavaScript, jQuery e CSS.
