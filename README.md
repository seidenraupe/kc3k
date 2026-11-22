# Karate-Club 3K Winterthur

Statische HTML-Website für [kc3k.ch](https://www.kc3k.ch). Ablösung der Wix-Seite: dieselben Vereinsinhalte, ohne monatliches Baukasten-Abo.

**Stand:** Entscheidungsgrundlage für den Vorstand. Tests und Deployment laufen auf **GitHub** (inkl. GitHub Pages als Vorschau). Auf **kreativmedia.ch** wird noch nichts eingerichtet.

## Lokal starten

```bash
npm install
npm run dev
```

Der Dev-Server läuft auf [http://127.0.0.1:43147](http://127.0.0.1:43147).

```bash
npm run check    # Build, HTML-Validierung, Inhaltstests
npm run build    # statische Dateien nach dist/
npm run preview  # Produktionsbuild lokal ansehen
```

## Seiten

| Seite | Inhalt |
| --- | --- |
| `index.html` | Start, Dojo, Trainingszeiten |
| `/upload/` | 3K-News hochladen (PHP, Passwort + 2FA) — [docs/UPLOAD.md](docs/UPLOAD.md) |
| `infos.html` | Training, Lager, Prüfungen, Sponsoren |
| `team.html` | Senseis und Vorstand |
| `leitbild.html` | Philosophie, Beiträge, Familie |
| `news.html` | KC3K-Journal und News aus `public/data/news.json` (PDFs unter `documents/news/`) |
| `galerie.html` | Alben mit Cover, Mehr Fotos und Video |
| `faq.html` | Beitrag, IBAN, Geschichte |
| `anmelden.html` | Schnupperanfrage per E-Mail |
| `impressum.html` / `datenschutz.html` | Rechtliches |

## Inhalte ändern

- Texte stehen in den HTML-Dateien unter `src/`.
- Eine neue Vereinszeitung: PDF nach `public/documents/news/`, Eintrag in `public/data/news.json` (oder `/upload/`).
- Kopf- und Fusszeile: `src/partials/`.
- Erscheinungsbild: `src/css/styles.css`.

## Dokumentation

- [Konzept](docs/KONZEPT.md) — Warum HTML, Architektur, Kosten
- [Hosting](docs/HOSTING.md) — kreativmedia / Plesk, Domain, Mail
- [GitHub](docs/GITHUB.md) — Tests, Pages, Deployment für den Vorstand
- [Secrets & Sync](docs/SECRETS-UND-SYNC.md) — Keys/Secrets Desktop → GitHub → Kreativmedia
- [Security & Rotation](docs/SECURITY-ROTATION.md) — Secrets rotieren, kein Risiko im Repo
- [Migration](docs/MIGRATION.md) — Schnitt von Wix nach kc3k.ch
- [Fotos](docs/FOTOS.md) — welche Wix-Bilder schon da sind und was noch fehlt

## Lizenz

Vereinsinhalte gehören dem Karate-Club 3K Winterthur. Das technische Gerüst darf der Verein frei weiterverwenden.
