# WBCE Updater

Update-Assistent für WBCE CMS: prüft GitHub auf neue Releases, lädt sie herunter (oder nimmt ein manuell hochgeladenes ZIP entgegen) und bereitet die Installation vor.

**Version:** 1.2.0
**Kompatibel mit:** WBCE 1.4.x – 1.7.x

## Features

- **Update-Erkennung**: GitHub-Releases mit Risiko-Badges (Patch/Minor/Major), empfohlenes Update wird hervorgehoben, Zwischenversionen ausblendbar
- **Zwei Update-Wege**: automatischer Download von GitHub oder manueller ZIP-Upload, jeweils mit Wartungsmodus-Option
- **Individuelles Admin-Verzeichnis**: umbenannte Admin-Ordner werden erkannt und im Update-Paket automatisch berücksichtigt
- **Template-Schutz**: das aktuell aktive Standardtemplate/-theme wird beim Update nicht überschrieben, falls lokal angepasst
- **Umgebungsprüfung**: klare Meldung statt rohem Fehler, wenn `ZipArchive` fehlt oder `allow_url_fopen` deaktiviert ist
- **PHP-Kompatibilitätsprüfung**: nicht-blockierende Warnung samt EOL-Hinweis vor dem Update
- **Sicherheit**: nur Administratoren, CSRF-Schutz, Download-Adresse und Prüfsumme werden auf dem Server aus dem GitHub-Release ermittelt, Path-Traversal-Schutz beim Entpacken
- **Add-ons bleiben aktuell**: Module und Templates, die neuer sind als im Update-Paket (z. B. der Update-Assistent selbst), werden beim Core-Update nicht durch die ältere Fassung ersetzt

## Installation

1. ZIP im WBCE-Backend unter „Addons" → „Module" hochladen und installieren
2. Aufruf über „Admin-Tools" → „WBCE Update-Assistent"

Ein Update auf eine neuere Modulversion wird automatisch erkannt; Konfiguration und Cache bleiben erhalten.

## Konfiguration

Zentrale Einstellungen in `config_defaults.php`; dauerhafte, update-sichere Overrides gehören in `user_config.php` (aus `user_config.default.php` kopieren). Sie wird vor den Standardwerten geladen, Konstanten dort haben also Vorrang:

```php
define('WBCE_UPDATER_RELEASES_CACHE', 21600);              // Release-Liste 6 h zwischenspeichern („Updates prüfen“ fragt immer neu)
define('WBCE_UPDATER_MAX_UPLOAD_SIZE', 100 * 1024 * 1024); // 100 MB
$wbce_updater_github_token = '';                          // optional, hebt das GitHub-Limit von 60 auf 5000 Abfragen/Stunde
```

Ohne Token erlaubt GitHub 60 Abfragen pro Stunde und IP-Adresse; alle Websites auf einem Server teilen sich dieses Limit. Ist es erreicht, zeigt der Update-Assistent die zuletzt geladene Liste und die Uhrzeit, ab der GitHub wieder antwortet.

## Systemanforderungen

- WBCE CMS 1.4.x – 1.7.x, PHP 7.2+ (je nach WBCE-Version)
- PHP-Erweiterung `ZipArchive` (zwingend); `allow_url_fopen` nur für den automatischen Download
- Schreibrechte auf `WB_PATH` und `/temp`

## Troubleshooting

- **Updates werden nicht angezeigt**: Internetverbindung zu `api.github.com` prüfen, Cache löschen (`/temp/.wbce_releases_cache.json`), Browser-Konsole auf JS-Fehler prüfen
- **Upload schlägt fehl**: `upload_max_filesize`/`post_max_size` in php.ini (min. 12 MB empfohlen) sowie Schreibrechte auf `WB_PATH` prüfen
- **PHP-Kompatibilitätswarnung**: blockiert das Update nicht — PHP-Version nach dem Update gemäß Anforderungen anpassen

## Entwicklung & Support

- **Repository**: https://github.com/Beachbone/wbce_updater
- **Issues**: https://github.com/Beachbone/wbce_updater/issues
- **Änderungshistorie**: siehe GitHub Releases
- **WBCE Forum**: https://forum.wbce.org/

## Lizenz

MIT License — WBCE Community
