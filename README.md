# Beamer und Audio – Plugin für easychurch

Plugin für easychurch, welches NEC-Beamer (PJLink) und Up2Stream-Audioverstärker in der Kirche verwaltet und bedient.
Läuft auch eigenständig auf einem beliebigen PHP-Webserver.

## Zweck

Dieses Projekt zeigt alle konfigurierten Projektoren in einem Browserfenster und erlaubt:
- Status anzeigen (Ein, Aus, Startphase, Abkuehlung)
- Projektor ein-/ausschalten
- Quelle (Input) waehlen, wenn der Projektor eingeschaltet ist

## Aktueller Projektstand (Ist-Analyse)

- Einstiegspunkt: `index.php`
- Konfiguration: `config.local.php`
- PJLink Kommunikation: `lib/pjlink.class.php`
- Hilfsfunktionen: `lib/functions.php`
- Async Status-Endpoint: `lib/get-status.php`
- Async Aktions-Endpoint (Ein/Aus/Quelle): `lib/set-action.php`
- LinkPlay Audio-Status: `lib/get-audio-status.php`
- LinkPlay Audio-Aktionen (Quelle/Lautstaerke): `lib/set-audio-action.php`
- Separate LinkPlay-Audio-Konsole: `audio.php`
- Frontend Assets lokal im Projekt:
  - Bootstrap 5.3.8 CSS (`css/bootstrap.min.css`)
  - Kein Bootstrap-JavaScript und kein jQuery erforderlich

### Wie die Seite aktuell funktioniert

1. `index.php` laedt `config.xml` und rendert sofort eine Karte pro Beamer
  mit Lade-Platzhalter (kein Warten auf PJLink beim Seitenaufbau). Die Karten
  sind nach OG, EG und UG in einem exklusiven Akkordeon gruppiert.
2. Ein Vanilla-JS-Script laedt anschliessend fuer jeden Beamer parallel den
   Status per `fetch()` von `lib/get-status.php` nach.
3. Je nach Status wird ein Ein-/Aus-Switch angezeigt.
4. Bei eingeschaltetem Beamer wird die Quellenauswahl angezeigt.
5. Klicks auf Ein/Aus/Quelle wechseln senden die Aktion per `fetch()` an
   `lib/set-action.php`, welches die PJLink-Aktion ausfuehrt und den neuen
   Status als JSON zurueckliefert (kein voller Seiten-Reload mehr noetig).
6. Konfigurierte LinkPlay-Verstaerker werden ebenfalls asynchron geladen.
  Angezeigt werden Health, Weboberflaeche, Audioquelle, Lautstaerke und
  vorhandene Wiedergabemetadaten. Der Multiroom-Gruppierungsstatus wird
  immer angezeigt; eine aktive Gruppe kann aufgeloest, eine inaktive Gruppe
  aber nicht ueber die UI eingeschaltet oder erstellt werden.
7. `audio.php` ist die separate LinkPlay-Konsole. Sie zeigt alle
  konfigurierten Verstaerker und bietet Quelle, Lautstaerke,
  Stummschaltung und das Verlassen einer aktiven Gruppe. Sie ist bewusst
  von der Projektor-Steuerung getrennt. Solange der Browser-Tab sichtbar
  ist, aktualisiert sie den Audio-Status alle 30 Sekunden; bei ausgeblendeter
  Seite wird das Polling pausiert.

## Projektstruktur

```text
.
|-- index.php
|-- cronsetdefaults.php
|-- audio.php
|-- settings.php
|-- start.php
|-- plugin.json
|-- config.example.php
|-- hooks/
|-- css/
|-- js/
`-- lib/
    |-- pjlink.class.php
    |-- functions.php
    |-- get-audio-status.php
    |-- get-status.php
    |-- set-audio-action.php
    |-- set-action.php
    |-- platform.php
    `-- portal.php
```

## Voraussetzungen

- Webserver mit PHP (PJLink Library gibt PHP >= 5.3 als Support an)
- Netzwerkzugriff vom Webserver auf die Projektoren (PJLink Standardport meist 4352)
- Gueltige `config.local.php`

## Konfiguration (`config.xml`)

Die Datei enthaelt:
- `allowedIP`: Kommagetrennte Netz-/IP-Praefixe fuer die Bedienfreigabe
  (lokal sind `127.0.0.1` und `::1` fuer die VPN-Entwicklung erlaubt)
- `devices`: Liste aller Projektoren
  - `name`, `host`, `password`
  - optional `audioAmplifier` (`name`, `host`, `protocol`) fuer zugeordnete
    Up2Stream-/LinkPlay-Verstaerker sowie `minVolume` und `maxVolume` fuer
    den sicheren Lautstaerkebereich
  - mehrere `source` Eintraege (`code`, `name`, `display`, `show`)

Beispiel (vereinfacht):

```xml
<beamer>
  <name>B-OG-Sitzung</name>
  <host>192.168.40.12</host>
  <password>1234</password>
  <audioAmplifier>
    <name>A-OG-Sitzung</name>
    <host>192.168.140.81</host>
    <protocol>linkplay</protocol>
  </audioAmplifier>
  <source>
    <code>31</code>
    <name>HDMI 1</name>
    <display>Chromecast</display>
    <show>true</show>
  </source>
</beamer>
```

## Zwei Betriebsarten, ein ZIP

`php tools/build-zip.php` baut `dist/beamer-<Version>.zip`. Es enthält keine Konfiguration, keine Passwörter und keine Logs und dient beidem:

**Eigenständig** (wie bisher, z. B. Synology): ZIP entpacken, `config.example.php` nach `config.local.php` kopieren und Geräte und Passwörter eintragen.
Wer im erlaubten Netz ist (`allowedIP`), darf bedienen. Logs liegen im Temp-Ordner oder in `<dataDir>`.

**Plugin für easychurch**: das ZIP im Portal unter Administration → Plugins installieren. `plugin.json` liegt im Wurzelordner, der Einstieg ist `start.php`
(Start-Ticket des Portals). Die Betriebsart ergibt sich daraus, dass easychurch bei der Installation `easychurch.key.php` mit dem API-Schlüssel anlegt
(oder mit der Umgebungsvariable `BEAMER_MODE=plugin|standalone`).

| Recht | Darf |
|---|---|
| `view` | Status der Projektoren und Verstärker ansehen |
| `operate` | zusätzlich bedienen (Ein/Aus, Quelle, Lautstärke, Stumm, Gruppierung) |
| `admin` | zusätzlich die Konfiguration bearbeiten (Seite «Konfiguration») |

Im Plugin-Betrieb zeigt die App kein Logo und keine Seitenleiste: Logo und Hauptmenü kommen vom Portal, das Menü der App (Projektoren, Audio-Steuerung,
Dokumentation, Konfiguration) steht waagrecht oben. «Konfiguration» sehen nur Benutzer mit dem Recht `admin`. Die Etagen wählt man in beiden
Betriebsarten über den Filter über den Projektoren (Alle, OG, EG, UG); die Wahl bleibt im Browser gespeichert.

Im Plugin-Betrieb gilt `allowedIP` nicht; die Rechte kommen vom Portal. Der Server mit easychurch muss die Projektoren und Verstärker im Gebäude erreichen
(PJLink Port 4352, Weboberfläche Port 80), sonst zeigt die App alle Geräte als nicht erreichbar.

Datenordner im Plugin-Betrieb (Einstellung `data_dir`, sonst `plugin-data/beamer` neben dem Ordner `plugins`): `config.xml` (die Konfiguration mit den Passwörtern,
bearbeitbar in der App; jede Fassung bleibt als `config.xml.bak-<Zeit>` erhalten, die letzten fünf), `actions.log` (wer wann was geschaltet hat), Sitzungen, Logs.
Der Ordner ist nicht abrufbar und gehört ins Backup. Der Hook `install` legt `config.xml` aus `config.example.php` an, ein späteres Update lässt sie in Ruhe.

Die Nachtschaltung stösst im Plugin-Betrieb easychurch an, täglich um 03:00 (`tasks` in `plugin.json`, sichtbar unter System → Geplante Aufgaben).
Ein eigener Eintrag im Aufgabenplaner ist dann überflüssig. Nur ein easychurch ohne diesen Tab braucht ihn weiterhin:
`php <Plugin-Ordner>/cronsetdefaults.php` (täglich 03:00).

Tests: `php tests/run.php` (Ticket, Rechte, Hooks, Konfigurationsprüfung, Plugin-Betrieb in eigenen Prozessen, Eigenständiger Betrieb).

## Gestaltung der eigenen Gemeinde

Logo, Texte und Unterlagen der eigenen Gemeinde sind nicht im Repository und nicht im ZIP. Jede Gemeinde legt sie selbst ab;
ein Update lässt sie stehen (`preserve` in `plugin.json`):

| Was | Wo |
|---|---|
| Logo (weiss, etwa 3 : 1) | `img/logo.png`. Fehlt es oder steht `<showLogo>false</showLogo>` in der Konfiguration, steht der Seitentitel (`pageTitle`) da. Nur eigenständig; im Plugin zeigt die App kein Logo. |
| Symbol im Browser-Tab | `img/icon.png`. Fehlt es, gilt das neutrale `img/icon.svg`. |
| Anleitung Chromecast | `chromecast_anleitung.pdf`. Nur wenn die Datei da ist, erscheint der Knopf «Chromecast». |
| Hinweis für Unberechtigte | `unauthorizedHint` in der Konfiguration, z. B. der Name des WLAN für Mitarbeiter |
| Fusszeile | `footer` in der Konfiguration, leer = keine Fusszeile |

## Konfiguration im eigenständigen Betrieb

`config.local.php` enthält die Passwörter, gehört nicht ins Git und wird von Hand auf den Server kopiert. Vorlage: `config.example.php`.
Es ist bewusst eine PHP-Datei: Manche Webserver (z. B. Synology) ignorieren `.htaccess`, XML-Dateien wären sonst öffentlich abrufbar.
Logs liegen ausserhalb des Web-Ordners (Temp-Ordner des Systems oder `<dataDir>` in der Konfiguration).

## Betrieb

1. ZIP in den Webroot entpacken.
2. Sicherstellen, dass `config.local.php` vorhanden und korrekt ist.
3. Seite im Browser aufrufen (z. B. `/beamer`).
4. Projektoren steuern und Status pruefen.

### Synology-Nachtlauf

`cronsetdefaults.php` kann per Kommandozeile oder per HTTP direkt vom NAS
selbst aufgerufen werden. HTTP-Aufrufe von anderen Rechnern werden mit 403
abgewiesen.
Das Skript laeuft nur zwischen 23:00 und 04:59 Uhr in der unter
`cronDefaults/timezone` konfigurierten Zeitzone. Es schaltet aktive
Projektoren aus und setzt konfigurierte LinkPlay-Verstaerker auf Line In und
40 Prozent Lautstaerke. Bereits korrekte Werte werden nicht erneut gesetzt.

Im Synology-Aufgabenplaner einen benutzerdefinierten Task taeglich um 03:00
Uhr anlegen. Beispiel, PHP-Pfad und Webroot je nach NAS-Installation anpassen:

```sh
/usr/local/bin/php /volume1/web/beamer/cronsetdefaults.php
```

Alternativ kann der NAS-Aufgabenplaner den lokalen Webserver aufrufen:

```sh
wget http://<Server>/beamer/cronsetdefaults.php --no-check-certificate
```

Die Ausgabe ist JSON und kann vom Aufgabenplaner protokolliert oder per E-Mail
versendet werden. Zusaetzlich wird jeder Lauf dauerhaft und menschenlesbar in
`logs/cronsetdefaults.log` protokolliert. Der Ordner wird beim ersten Lauf
automatisch erstellt. Aufrufe ausserhalb des Zeitfensters veraendern keine
Geraete, werden aber ebenfalls protokolliert.

## Bekannte technische Schulden / Hinweise

- Bootstrap 5.3.8 wird lokal als CSS eingebunden; JavaScript-Komponenten von
  Bootstrap und jQuery werden aktuell nicht benoetigt.
- Logik und Darstellung liegen noch gemeinsam in `index.php`; die
  Power-/Input-Aktionen wurden aber bereits in eigene Async-Endpoints
  (`lib/get-status.php`, `lib/set-action.php`) ausgelagert.

## Release

Die Version steht in `plugin.json`. Kommt eine neue Version auf `main`, setzt `.github/workflows/release.yml` den Tag `vX.Y.Z`
selbst, baut das ZIP und legt das Release an. Gibt es den Tag schon, passiert nichts.

## Lizenz

[PolyForm Noncommercial License 1.0.0](LICENSE), wie easychurch. Erlaubt ist jede nicht-kommerzielle Nutzung, ausdrücklich auch durch
Kirchen, Vereine und andere gemeinnützige Organisationen. Kommerzielle Nutzung braucht eine eigene Lizenz – Anfrage an info@easychurch.ch.
Nicht unter dieser Lizenz: Bootstrap (MIT), Montserrat (SIL Open Font License).

