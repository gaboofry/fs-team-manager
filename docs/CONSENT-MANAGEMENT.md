# Anbindung an ein Consent-Management (CORE-Plugin `fabriel-team-manager`)

Spielpläne und Tabellen stammen vom externen Dienst **fussball.de**. Beim Laden
werden Daten der Besucher – unter anderem die IP-Adresse – an den Anbieter
übertragen. Dieses Dokument beschreibt, wie sich das Laden an eine Einwilligung
koppeln lässt.

Es gibt vier Wege. Sie lassen sich kombinieren.

---

## 1. Offizielle WP Consent API (automatisch & seiten-cache-fest)

Das Plugin unterstützt die offizielle **WP Consent API** (gegen den Quellcode
der WP Consent API v2.1.0 geprüft; deren „Tested up to“: WordPress 7.2) von Haus
aus – ohne zusätzliche Code-Snippets.

### Was das Plugin automatisch registriert (`includes/Support/ConsentApi.php`)

* **Site-Health-Nachweis:** Das Plugin meldet sich über den Filter
  `wp_consent_api_registered_fabriel-team-manager/fabriel-team-manager.php` als
  kompatibel an.
* **Speicher- und Dienst-Deklaration (`wp_add_cookie_info()` auf `init`):**
  * `fsTmWidgetConsent` (`Fabriel Team Manager`, Kategorie `functional`, Typ
    `LOCALSTORAGE`, dauerhaft bis Löschung/Widerruf) – merkt sich die
    ausdrückliche Zwei-Klick-Zustimmung im Browser.
  * `fsTmWidgetConsentSession` (`Fabriel Team Manager`, Kategorie `functional`,
    Typ `LOCALSTORAGE`, Sitzung) – merkt sich die einmalige Zustimmung bis zum
    Schließen des Tabs.
  * `fussballde_widget` (Dienst `fussball.de`, Kategorie `marketing`, Typ
    `API`, Domain `https://www.fussball.de`, Laufzeit: „Vom Anbieter
    fussball.de festgelegt (siehe dessen Datenschutzerklärung)“) – deklariert
    den externen Dienst für `WP_Consent_API::$cookie_info->get_service_info()`
    sowie dienstbezogene Abfragen (`wp_has_service_consent()`).

### Verhalten ohne bzw. mit CMP

* **Ohne WP Consent API oder ohne aktives CMP** (`wp_get_consent_type() === ''`
  und kein `wp_consent_api_waitfor_consent_hook`-Filter): Das Verhalten des
  Plugins bleibt **100 % unverändert**.
* **Mit aktivem CMP** (z. B. Complianz, CookieYes, Real Cookie Banner, Borlabs
  Cookie mit WP-Consent-API-Anbindung):
  1. Serverseitig liefert `BlockRegistrar::renderWidgetSlot()` automatisch den
     cache-sicheren Platzhalter (`.fs-tm-widget-slot`) aus und bindet
     `https://www.fussball.de/widgets.js` **nicht** ein. Dadurch bleibt das
     HTML voll kompatibel mit Full-Page-Caches (WP Rocket, LiteSpeed, Varnish,
     Nginx FastCGI …) und vor einer Einwilligung verlässt kein Byte die
     Website in Richtung fussball.de.
  2. Clientseitig prüft `build/frontend.js` die Einwilligung über
     `wp_has_service_consent('fussball.de')` (mit Fallback auf
     `wp_has_consent('marketing')`).
  3. Ist `window.waitfor_consent_hook` gesetzt (dynamische Regionserkennung per
     GeoIP), wartet das Skript auf das Event `wp_consent_type_defined`, bevor
     es eine Entscheidung trifft. Dabei wartet es bewusst sowohl bei
     `window.wp_consent_type === undefined` als auch bei einem leeren String
     `''`, damit ein leerer Rückfallwert niemals ein verfrühtes Laden auslöst.
  4. Reagiert live auf `wp_listen_for_consent_change` und
     `wp_consent_api_status_change_service`: Bei Zustimmung (`allow` / `true`)
     werden alle Widgets sofort ohne Seiten-Reload geladen; bei Widerruf
     (`deny` / `false`) werden sie sofort wieder entladen und durch den
     Platzhalter ersetzt.
  5. Auch ohne globale Marketing-Einwilligung im Cookie-Banner können Besucher
     einzelne Widgets direkt über die Schaltfläche „Inhalt laden“ freischalten
     (kontextbezogene Einwilligung); in diesem Fall erscheint unter der Karte
     automatisch der Link „Widget-Einwilligung zurücksetzen“. Liegt im CMP
     hingegen eine ausdrückliche Ablehnung vor (Kategorie-Cookie `deny` oder
     dienstbezogene Ablehnung via `wp_is_service_denied()`), lädt das Plugin
     **nicht** automatisch aus einem früher gespeicherten
     `localStorage`/`sessionStorage`-Eintrag – erst ein neuer Klick auf
     „Inhalt laden“ auf der aktuellen Seite lädt das Widget.

### Kategorie oder Dienstnamen anpassen

Standardmäßig ist fussball.de der Kategorie `marketing` und dem Dienstnamen
`fussball.de` zugeordnet. Beides lässt sich per Filter anpassen:

```php
// Beispiel: fussball.de der Kategorie „preferences“ zuordnen.
add_filter( 'fs_tm_consent_category', function () {
    return 'preferences';
} );

// Beispiel: Dienstnamen an die eigene CMP-Konfiguration anpassen.
add_filter( 'fs_tm_consent_service', function () {
    return 'fussball-de';
} );
```

---

## 2. Eingebaute Zwei-Klick-Lösung (ohne Zusatz-Plugin)

„Fabriel Software → Einstellungen → Datenschutz & externe Inhalte →
**Zwei-Klick-Lösung aktivieren**".

Statt des Widgets erscheint ein Hinweisfeld mit der Auswahl „Auswahl für diesen
Browser merken" und der Schaltfläche „Inhalt laden". Erst der Klick baut die
Verbindung zu fussball.de auf.

* Die Entscheidung fällt **im Browser** – sie funktioniert daher auch hinter
  einem Seiten-Cache.
* Ohne Häkchen gilt sie für die laufende Sitzung (`sessionStorage`), mit
  Häkchen dauerhaft für diesen Browser (`localStorage`).
* Unter jeder Karte steht der Link „Widget-Einwilligung zurücksetzen".

---

## 3. Filter `fs_tm_load_remote_widgets` (serverseitig)

Der Filter ist unverändert wirksam. Er wird in
`TeamRepository::remoteWidgetsEnabled()` ausgewertet und von
`BlockRegistrar::renderWidgetSlot()` **vor jeder** Ausgabe geprüft. Gibt er
`false` zurück, entsteht weder ein Widget-Container noch die Zwei-Klick-Box,
und das Skript des Anbieters wird gar nicht erst eingebunden
(`wp_enqueue_script()` wird in diesem Fall nicht erreicht). Es verlässt also
kein einziges Byte in Richtung fussball.de.

### Complianz

Complianz unterstützt die WP Consent API (Weg 1) direkt. Alternativ stellt
Complianz `cmplz_has_consent( $category )` bereit
(`functional`, `preferences`, `statistics`, `marketing`):

```php
// In der functions.php des Child-Themes oder in einem kleinen Mu-Plugin.
add_filter( 'fs_tm_load_remote_widgets', function ( $enabled ) {
    if ( ! function_exists( 'cmplz_has_consent' ) ) {
        return $enabled;
    }

    return (bool) cmplz_has_consent( 'marketing' );
} );
```

Damit die Seite nach der Einwilligung sofort die Widgets zeigt, empfiehlt sich
bei rein serverseitiger Filterung zusätzlich die Complianz-Einstellung „Seite
nach Zustimmung neu laden" (*Reload after consent*).

### Borlabs Cookie

Ab Version 3 stellt Borlabs Cookie die PHP-Schnittstelle `borlabsCookieApi()`
bereit; der Dienstschlüssel steht im Borlabs-Backend unter „Services".

```php
add_filter( 'fs_tm_load_remote_widgets', function ( $enabled ) {
    if ( ! function_exists( 'borlabsCookieApi' ) ) {
        return $enabled;
    }

    return (bool) borlabsCookieApi()->consentApi()->hasConsent( 'fussball-de' );
} );
```

### Real Cookie Banner

`wp_rcb_consent_given()` beantwortet die Frage nach der Einwilligung für einen
Dienst; der Slug stammt aus der Dienstliste des Plugins.

```php
add_filter( 'fs_tm_load_remote_widgets', function ( $enabled ) {
    if ( ! function_exists( 'wp_rcb_consent_given' ) ) {
        return $enabled;
    }

    return (bool) wp_rcb_consent_given( 'fussball-de' );
} );
```

### Kombination: Zwei-Klick-Lösung nur ohne Einwilligung

Wer die Widgets bei erteilter Einwilligung direkt zeigen und andernfalls das
Hinweisfeld einblenden möchte, nutzt am besten Weg 1 (WP Consent API) oder
schaltet die Zwei-Klick-Lösung dynamisch:

```php
add_filter( 'fs_tm_click_to_load', function ( $enabled ) {
    if ( ! function_exists( 'cmplz_has_consent' ) ) {
        return $enabled;
    }

    return ! cmplz_has_consent( 'marketing' );
} );
```

### Hinweis zum Seiten-Cache

Die Filter `fs_tm_load_remote_widgets` und `fs_tm_click_to_load` werden
**beim Aufbau der Seite** ausgewertet. Liefert ein Seiten-Cache (WP Rocket,
LiteSpeed, Varnish …) dieselbe HTML-Datei an alle Besucher, gilt für alle die
Entscheidung des ersten Aufrufs. Hinter einem Seiten-Cache sind deshalb die
**WP Consent API (Weg 1)** oder die **Zwei-Klick-Lösung (Weg 2)** die
verlässliche Wahl – beide entscheiden im Browser und sind vollständig
cache-fest.

---

## 4. Blockieren des Anbieter-Skripts durch das Consent-Plugin

Ohne aktive Zwei-Klick-Lösung und ohne WP-Consent-API-CMP bindet das Plugin das
Skript des Anbieters ganz normal über `wp_enqueue_script()` ein (Handle
`fussballde-widgets`, URL `https://www.fussball.de/widgets.js`). Consent-Plugins
mit Skript-Blocker erkennen es dadurch und stellen es auf einen nicht
ausführbaren Typ um (`type="text/plain"` und ein eigenes Attribut für die
Adresse).

`build/frontend.js` erkennt diesen Zustand: Ist das Skript stillgelegt, lädt das
Plugin auch beim Umschalten eines Zeitraums **keine** Inhalte nach und zeigt
keine Ladeanzeige. Es entsteht also kein Umweg an der Blockade vorbei.

Der Skript-Blocker allein blendet allerdings keinen Platzhalter des
Consent-Plugins ein und verhindert nichts, was serverseitig bereits im HTML
steht. Verlässlicher sind deshalb Weg 1, Weg 2 oder Weg 3.

---

## 5. Prüfliste für Betreiber

1. Datenschutzerklärung um den Dienst fussball.de ergänzen (Anbieter,
   übertragene Daten, Links siehe `readme.txt`, Abschnitt „External services").
2. Einen der Wege aktivieren (z. B. WP Consent API + kompatibles CMP oder
   Zwei-Klick-Lösung).
3. Im privaten Fenster prüfen: Vor der Einwilligung darf im Netzwerk-Protokoll
   des Browsers **keine** Anfrage an `fussball.de` oder `next.fussball.de`
   erscheinen.
4. Zeitraum-Umschaltung ebenfalls vor der Einwilligung prüfen – auch dort darf
   keine Anfrage entstehen.
5. Bei Nutzung der WP Consent API prüfen: Zustimmung im Cookie-Banner lädt das
   Widget live nach; Widerruf entlädt es wieder.
