# Verbindliche Regeln für Fabriel Team Manager (Core)

Gilt für jede Änderung – von Menschen und von Coding-Agents. Das Plugin ist Teil der
Fabriel-Software-Suite; dieselben Regeln stehen in allen Suite-Repositories.

## Barrierefreiheit: WCAG 2.2, Ziel AAA

1. **Pflicht ist WCAG 2.2 AA** (EN 301 549 / BITV 2.0). **Ziel ist AAA**; was das Plugin selbst
   ausgibt, darf in keinem Prüfwerkzeug einen A-, AA- oder AAA-Verstoß auslösen.
2. **Kontrast (1.4.6, AAA):** Text mindestens **7:1**, großer Text (ab 24 px bzw. 18,66 px fett)
   mindestens **4.5:1**. Bedienelemente, Rahmen und Fokusanzeige mindestens **3:1** (1.4.11; dafür
   gibt es keine AAA-Stufe). Die Werte stehen als `MIN_TEXT`, `MIN_LARGE` und `MIN_UI` im
   Kontrastmodul (`includes/Support/Contrast.php` und `src/shared/contrast.js`; Ableitung in `includes/Design/Scheme.php` und `src/design/design.js`) und dürfen nicht gesenkt werden.
3. **Keine festen Schriftfarben.** Schrift kommt aus dem Kontrastmodul. Steht eine gedämpfte Farbe
   auf mehreren Flächen (Grundfläche, abgesetzte Bereiche, Kartenkopf und -rumpf), wird sie gegen
   **alle** berechnet (`softInk(…, alsoOn)` bzw. `$also_on`).
4. **Gewählte Farben werden bei der Ausgabe abgesichert**, nicht nur angemahnt: Schrift wird so wenig
   wie nötig nachgezogen, Flächen für Schwarz-/Weißschrift so wenig wie nötig abgedunkelt bzw.
   aufgehellt, bis der Mindestkontrast erreicht ist.
5. **Text nie per `opacity` oder halbtransparenter Farbe abschwächen.** Ausgenommen sind deaktivierte
   Bedienelemente und rein dekorative Symbole (`aria-hidden`).
6. Der zugängliche Name eines Bedienelements enthält den sichtbaren Text, möglichst am Anfang (2.5.3).
7. Klickziele mindestens 24 × 24 px (2.5.8), sichtbarer Fokus, `prefers-reduced-motion` beachten,
   keine automatische Bewegung vor einer Nutzeraktion und immer mit Pause (2.2.2).
8. **Prüfung vor jedem Release:** axe-core mit den Tags `wcag2a`, `wcag2aa`, `wcag21aa`, `wcag22aa`
   und `wcag2aaa` auf den betroffenen Seiten, Desktop und Mobil. Ergebnis: keine Verstöße, die aus
   diesem Plugin stammen.

## Code-Qualität und WordPress

- **Keine Unterdrückungen:** kein `phpcs:ignore`, kein `eslint-disable`, keine Ausnahmen in den
  Regelsätzen, um Warnungen oder Fehler zu verstecken. Die Ursache wird behoben.
- **100 % WordPress-kompatibel:** nur WordPress-APIs, Nonce und `current_user_can()` bei jedem
  schreibenden Vorgang, Eingaben bereinigen, Ausgaben maskieren.
- **Performance ohne Funktionsverlust:** Assets nur dort laden, wo sie gebraucht werden; nichts
  renderblockierend, was erst nach dem Laden sichtbar wird; Skripte nach Möglichkeit mit
  `strategy => defer`.
- Dieses Plugin wird auf **WordPress.org** veröffentlicht. Jede Änderung muss den Plugin Check (`wp plugin check`) ohne neue Fehler oder Warnungen bestehen und den Richtlinien des Plugin-Verzeichnisses entsprechen.
- Die Hooks der Pro-Schnittstelle (`fs_tm_addon_active`, `fs_tm_register_addon_blocks`, `fs_tm_admin_pages`, `fs_tm_import_external_backup`, `fs_tm_allowed_card_html`, `fs_tm_design_palette`) nicht umbenennen; das Pro-Add-on bricht sonst stillschweigend.
- Oberfläche, Kommentare, Commit-Nachrichten und Dokumentation sind deutsch.
- Gearbeitet wird immer in einem eigenen Branch.
- **Versionskonsistenz:** Jede abgeschlossene funktionale Änderung bzw. jeder Fix-Branch erhöht vor Build und Auslieferung verbindlich die Versionsnummer (Patch für Fixes und kleinere Ergänzungen, Minor für größere Features). Dabei müssen `fabriel-team-manager.php` (Header `Version:` und `FS_TM_VERSION`), `readme.txt` (`Stable tag:` inkl. Changelog-Eintrag), `package.json`, `package-lock.json` (ausschließlich die eigenen Wurzel-Einträge, niemals per globalem Suchen/Ersetzen über Drittpakete) und alle `src/blocks/*/block.json` (inkl. Spiegelung nach `build/blocks/*/block.json` durch den Build) gemeinsam aktualisiert werden. `npm run build` prüft dies lokal über das `VersionConsistencyPlugin` in `webpack.config.js` und bricht bei Abweichungen ab.
