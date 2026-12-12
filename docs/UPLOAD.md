# 3K-News veröffentlichen (`/upload-news/`)

Redaktion auf **https://kc3k.ch/upload-news/**. Anmeldung per **E-Mail-Code** (6 Stellen, 10 Minuten gültig). Titel, Kurztext und PDF reichen; Datum (Europe/Zurich) und Rubrik KC3K-Journal setzt das Formular. Neue Ausgaben landen in `documents/news/` und `data/news-uploads.json` und lassen sich dort wieder löschen. Die News-Seite lädt diese Datei beim Aufruf nach — ein weiterer Deploy ist dafür nicht nötig. Deploy löscht weder `upload-news/var/` (Zugriffsliste) noch `data/news-uploads.json` noch zusätzliche PDFs.

Die ersten drei Adressen dürfen weitere E-Mails freischalten oder entfernen. Die Liste liegt auf dem Server in `upload-news/var/editors.json` und wird beim ersten Aufruf angelegt.

Der ältere Bereich **https://kc3k.ch/upload/** (Passwort plus Authenticator-App) bleibt bestehen, ist aber nicht mehr der vorgesehene Weg.

# 3K-News Upload (`/upload/`)

Redaktionsbereich auf **https://kc3k.ch/upload/** — Passwort plus **2FA (TOTP)**. Nach dem Upload erscheinen Ausgaben auf [News](../src/news.html) sortiert nach **sortDate** absteigend.

## Voraussetzung auf Kreativmedia

**PHP** muss im Ordner `kc3k.ch/upload/` laufen (Plesk: PHP für diese Domain aktivieren). Der statische Deploy per GitHub Actions löscht hochgeladene Dateien **nicht** (Ausnahmen siehe Workflow).

## Zugänge (Initial)

| E-Mail | 2FA-Secret (Base32) |
| --- | --- |
| thomas.giger@cloud-7.net | `***REMOVED***` |
| nicole.straehl@cloud-7.net | `***REMOVED***` |

**Erstes Passwort (beide Konten, bitte nach Go-Live ändern):** `***REMOVED***`

In der Authenticator-App Konto «KC3K Upload» anlegen (otpauth-Link erscheint auf der 2FA-Seite nach dem Passwort-Login).

## Konfiguration auf dem Server

- `upload/config.php` — Zugänge und TOTP-Secrets **nur auf dem Server** (aus `config.example.php` anlegen). Liegt **nicht** im Git-Repo — siehe [SECURITY-ROTATION.md](SECURITY-ROTATION.md) bei Leak/Rotation.
- `data/news.json` — News-Liste für die öffentliche Seite (wird beim Deploy aus dem Repository aktualisiert).
- `documents/news/` — Journal-PDFs auf dem Server; beim Deploy werden Dateien aus dem Repository übertragen (Uploads mit gleichem Dateinamen werden aktualisiert).

Passwort ändern: neuen bcrypt-Hash erzeugen (`password_hash` in PHP) und in `config.php` eintragen.

## Ablauf

1. `/upload/` → E-Mail + Passwort  
2. 6-stelliger Code aus der Authenticator-App  
3. Titel, Anzeige-Datum, Sortierdatum (ISO), Kurztext, PDF → **Veröffentlichen**

Die News-Seite wird beim Build mit `public/data/news.json` gebündelt. Nach einem Upload auf dem Server einen Deploy auslösen (Push auf `main`), damit Links und PDFs auf kc3k.ch übereinstimmen.
