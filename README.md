# Kick Tours – Guided Tours für Kund:innen ausliefern

Ein Joomla-Systemplugin, das eigene **Geführte Touren** (Guided Tours) als installierbares Paket ausliefert:

- Alle Touren aus `tours/*.json` werden bei der Installation angelegt und bei jedem Plugin-Update aktualisiert.
- Entfernst du eine JSON-Datei, verschwindet die Tour beim nächsten Update von den Kundenseiten.
- Bei der Deinstallation werden Touren, Schritte und der gespeicherte Autostart-Zustand der Benutzer entfernt.
- Tourtexte liegen als Sprachdateien im Plugin, Joomla lädt sie automatisch.
- Jede Tour lässt sich per Link starten: `administrator/index.php?starttour=TOUR-KENNUNG`.
- Das JSON-Format ist das des JSON-Exports aus dem [Guided Tours Toolkit](https://github.com/joomla-extensions/tours-toolkit).

Entstanden für Türchen 16 der [Joomla-Tipps im Advent 2026](https://www.joomla.de/wissen/joomla-tipps-im-advent/2026).

## Voraussetzungen

- Joomla 5.4 oder 6.x, PHP 8.1 oder neuer
- Plugin „System – Geführte Touren“ aktiviert (Standard)

Getestet mit Joomla 6.2.2 (PostgreSQL 16) und Joomla 5.4.12 (MariaDB), jeweils Installation, Update, Deinstallation und eine komplette Tour im Browser.

## Installation und Updates

Das ZIP `plg_system_kicktours_<version>.zip` aus den [Releases](https://github.com/Kicktemp/plg_system_kicktours/releases) unter **System → Installieren → Erweiterungen** hochladen. Das Plugin wird bei der Erstinstallation aktiviert.

Neue Versionen kommen danach über **System → Aktualisieren → Erweiterungen**: Das Plugin bringt einen Update-Server mit, der auf die `update.xml` in diesem Repo zeigt.

Zwei Beispieltouren sind dabei:

| Kennung | Inhalt |
| --- | --- |
| `plg_system_kicktours.weihnachtsangebot` | Angebot als Beitrag anlegen, inklusive Ablaufdatum (Beiträge) |
| `plg_system_kicktours.willkommen` | Kurzer Rundgang, startet automatisch auf dem Dashboard |

## Eigene Touren ausliefern

1. **Tour bauen** – auf einer Staging-Seite unter *System → Verwalten → Geführte Touren*.
2. **Exportieren** – mit dem [Guided Tours Toolkit](https://github.com/joomla-extensions/tours-toolkit) als JSON.
3. **Ablegen** – die JSON-Datei nach `src/structure/plugins/system/kicktours/tours/` kopieren, die Sprachdateien nach `src/structure/plugins/system/kicktours/language/`. Mehrere Touren pro Datei sind erlaubt.
4. **Version erhöhen** – `version` in `package.json` hochzählen und einen Eintrag in `changelog.xml` ergänzen.
5. **Ausrollen** – committen und `npm run publishtag` (siehe [Build und Release](#build-und-release)). Die Kundenseiten bekommen die neue Version als Joomla-Update.

> **Wichtig für Forks:** Trage in `package.json` unter `placeholder` bei `[OWNER]` und `[REPO]` dein eigenes Repo ein. Sonst holen sich deine Kundenseiten Updates aus diesem Repo, und ein Update ersetzt deine Touren durch unsere Beispieltouren: Touren, die im neuen Paket fehlen, werden entfernt.

### Kennung (uid)

Jede Tour bekommt das Präfix `plg_system_kicktours.`. Fehlt es in der JSON-Datei, ergänzt der Installer es automatisch: aus `kicktemp-oeffnungszeiten` wird `plg_system_kicktours.kicktemp-oeffnungszeiten`. Fehlt die Kennung ganz, wird sie aus dem Dateinamen gebildet. Über das Präfix findet Joomla die Sprachdateien im Plugin, und der Installer erkennt seine eigenen Touren beim Update und bei der Deinstallation.

### JSON-Format

```json
{
  "tours": [
    {
      "uid": "plg_system_kicktours.weihnachtsangebot",
      "title": "PLG_SYSTEM_KICKTOURS_GUIDEDTOUR_WEIHNACHTSANGEBOT_TITLE",
      "description": "PLG_SYSTEM_KICKTOURS_GUIDEDTOUR_WEIHNACHTSANGEBOT_DESCRIPTION",
      "extensions": ["com_content"],
      "url": "administrator/index.php?option=com_content&view=articles",
      "published": 1,
      "access": 1,
      "language": "*",
      "autostart": 0,
      "steps": [
        {
          "title": "…_STEP_TITLE_TITLE",
          "description": "…_STEP_TITLE_DESCRIPTION",
          "target": "#jform_title",
          "position": "bottom",
          "type": "interactive",
          "interactive_type": "text",
          "params": { "required": 1, "requiredvalue": "" }
        }
      ]
    }
  ]
}
```

| Feld | Werte |
| --- | --- |
| `type` | `next` (0), `redirect` (1), `interactive` (2) |
| `interactive_type` | `submit` (1), `text` (2), `other` (3), `button` (4), `checkbox_radio` (5), `select` (6) |
| `position` | `top`, `bottom`, `left`, `right`, `center` |
| `url` | relativ zum Joomla-Root, z. B. `administrator/index.php?option=com_content&view=articles` |
| `extensions` | Komponenten, in denen die Tour im Touren-Menü erscheint und automatisch starten darf; `["*"]` für alle |
| `access` | ID oder Titel der Zugriffsebene, z. B. `"Redaktion"`. IDs unterscheiden sich von Website zu Website, der Titel ist portabel. Gibt es die Ebene auf der Zielseite nicht, wird die Tour öffentlich (Public) angelegt und der Installer warnt |

Zahlen (wie im Toolkit-Export) und Namen sind gleichwertig. `title` und `description` können Klartext oder Sprachschlüssel sein.

### Sprachdateien

Für eine Tour mit der Kennung `plg_system_kicktours.weihnachtsangebot` lädt Joomla:

```
src/structure/plugins/system/kicktours/language/de-DE/plg_system_kicktours.weihnachtsangebot.ini        ← Titel und Beschreibung der Tour
src/structure/plugins/system/kicktours/language/de-DE/plg_system_kicktours.weihnachtsangebot_steps.ini  ← alle Schritte
```

Bindestriche in der Kennung werden im Dateinamen zu Unterstrichen. Die Sprachschlüssel müssen `GUIDEDTOUR` enthalten, sonst verpackt der Editor die Beschreibung beim Speichern im Backend in `<p>`-Tags und der Schlüssel wird nicht mehr übersetzt.

## Verhalten bei Update und Deinstallation

| Situation | Ergebnis |
| --- | --- |
| Tour existiert schon | Inhalt und Schritte werden ersetzt, **Status und Zugriffsebene bleiben**, die Tour-ID bleibt stabil (der Autostart-Zustand der Benutzer bleibt erhalten) |
| JSON-Datei entfernt | Tour, Schritte und Autostart-Zustände werden gelöscht |
| Plugin deinstalliert | Alle Touren mit dem Präfix werden gelöscht |

Änderungen, die jemand auf der Kundenseite direkt an den Schritten einer ausgelieferten Tour macht, werden beim nächsten Update überschrieben.

## Tour per Link starten

```
https://kunde.de/administrator/index.php?starttour=plg_system_kicktours.weihnachtsangebot
```

Funktioniert mit allen Touren, auch den Core-Touren (`starttour=joomla-articles`). Ist niemand angemeldet, startet die Tour direkt nach dem Login. Der Parameter wird danach aus der Adresszeile entfernt, und auf dieser Seite hat der Link Vorrang vor einer Autostart-Tour. Abschaltbar in den Plugin-Optionen.

## Hilfe-Center im Dashboard

Ohne Plugin-Code: ein „Eigenes Modul“ auf dem Home-Dashboard mit Buttons wie

```html
<button type="button" class="btn btn-primary button-start-guidedtour" data-gt-uid="plg_system_kicktours.weihnachtsangebot">Weihnachtsangebot veröffentlichen</button>
```

Kein Icon in den Button packen: Joomla wertet nur Klicks aus, die direkt auf dem Button-Element landen.

## Touren in einer eigenen Komponente

Das gleiche Prinzip funktioniert ohne dieses Plugin in jeder Erweiterung: Kennung mit dem Erweiterungsnamen beginnen (`com_beispiel.erste-schritte`), Sprachdateien als `com_beispiel.erste_schritte.ini` und `…_steps.ini` in den Sprachordner der Komponente, die Touren im Installationsskript anlegen und bei der Deinstallation per Präfix wieder entfernen. `src/structure/plugins/system/kicktours/script.php` kann dafür als Vorlage dienen.

## Build und Release

Aufbau wie bei den anderen Kicktemp-Erweiterungen: Der Quellcode liegt unter `src/structure/`, Platzhalter wie `[VERSION]` oder `[OWNER]` aus `package.json` werden beim Build in PHP-, XML- und INI-Dateien ersetzt. Die Tour-JSONs kommen unverändert ins Paket.

```bash
npm install
npm run buildintern   # baut archives/plg_system_kicktours_<version>.zip zum Testen
```

Release:

1. `version` in `package.json` erhöhen, `changelog.xml` ergänzen, committen.
2. `npm run publishtag` pusht und setzt den Tag `v<version>`.
3. Die GitHub Action baut das ZIP, legt das Release an und schreibt den neuen Eintrag samt Prüfsummen in `update.xml` auf `main`. Ab dann sehen alle Installationen das Update.

`update.xml` nicht von Hand ändern und kein lokal erzeugtes `update.xml` committen. Das macht die Action.

**Sicherheitsrelease:** In `package.json` `[SECURITY]` auf 1 (niedrig) bis 4 (kritisch) setzen und in `changelog.xml` für die Version einen `<security>`-Abschnitt anlegen. Joomla 6.2 zeigt die Stufe in der Update-Liste an. Passen beide nicht zusammen, bricht der Release-Build ab. Für normale Releases bleibt `[SECURITY]` auf 0.

**Prüfungen und Dependabot:** Jeden Pull Request und jeden Push auf `main` baut die Action `build.yml` und prüft PHP-Syntax, Tour-JSON und übrig gebliebene Platzhalter. Dependabot schlägt montags Updates für die Build-Werkzeuge und die GitHub Actions vor; kleinere Updates kommen gebündelt in einem Pull Request.

**Testinstallationen:** `npm run download:joomla5` bzw. `download:joomla6` lädt das aktuelle Joomla nach `dist5/` bzw. `dist6/`, `npm run copy` kopiert den Plugin-Quellcode in beide.

## Lizenz

GNU General Public License version 2 or later, siehe [LICENSE.txt](LICENSE.txt).

---

**English summary:** Joomla system plugin that ships Guided Tours as an installable package and updates them through this repository's update server. Tours in `src/structure/plugins/system/kicktours/tours/*.json` (Guided Tours Toolkit JSON export format) are created on install, updated on every plugin update (published state and access level are preserved) and removed on uninstall. Tour texts live in language files inside the plugin. Any tour can be started from a link with `?starttour=TOUR-UID`. Requires Joomla 5.4 or 6.x. Build with `npm install && npm run buildintern`; releases are built by the GitHub Action on `v*` tags. Forks must change `[OWNER]`/`[REPO]` in `package.json`.
