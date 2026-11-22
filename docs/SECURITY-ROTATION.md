# Sicherheit: Secrets rotieren und sauberer Betrieb

Nach Verdacht auf **öffentlich sichtbare** oder **im Chat/Repo geleakte** Schlüssel: alle betroffenen Geheimnisse **ersetzen** (rotieren), nicht nur umbenennen. Alte Tokens sofort **widerrufen**.

**Zielbild (minimal, sicher):** nur **Cursor Desktop → GitHub → Actions → Kreativmedia**. Keine Tokens in Chat, Issues, Commits oder Screenshots.

---

## 1. Was wo hingehört (keine Geheimnisse im Repo)

| Geheimnis | Erlaubte Speicherorte | Niemals |
| --- | --- | --- |
| **Deploy-SSH** (`kc3k-deploy` Private) | GitHub Secret `SSH_PRIVATE_KEY`, lokal verschlüsselt auf dem Mac | Git, GitHub Code, Chat, Plesk-Passwortfeld |
| **Deploy-SSH** (`.pub`) | Plesk → `giger` → SSH-Schlüssel | überall sonst |
| **GitHub Push** (PAT oder SSH) | Mac Keychain / `gh auth` / GitHub SSH-Key | Repo, Agent-Chat |
| **Upload `/upload/`** | Nur **`config.php` auf dem Server** (wird beim Deploy nicht überschrieben) | **Nicht** in Git committen |
| **`GITHUB_PAT`** | Cursor Cloud → Runtime secrets (optional) | GitHub Repo Secrets, Chat |
| **`CURSOR_AGENT_GIT_URL`** | GitHub Repo Secrets (nur wenn Sync-Action genutzt wird) | Chat, Commits |

Ausführliche Deploy-Secrets: [SECRETS-UND-SYNC.md](SECRETS-UND-SYNC.md).

---

## 2. Sofort-Checkliste (Reihenfolge)

### A — Alles, was in Chats/Screenshots stand

Wenn **GitHub-PAT** (`ghp_…`), **Cursor-Git-Token** oder **SSH Private Key** je im Agent-Chat oder Screenshot war:

1. **GitHub:** [Developer settings → Tokens](https://github.com/settings/tokens) → betroffene PATs **löschen** → neuen PAT nur mit **`repo`** (+ **`workflow`** falls nötig), Ablaufdatum setzen.
2. **Cursor:** Neues Git-Zugangs-Token / API Key; altes in Cursor invalidieren (Dashboard → API Keys).
3. **GitHub Repo** `seidenraupe/kc3k`: Secrets **`CURSOR_AGENT_GIT_URL`** und ggf. falsch eingetragene Werte **aktualisieren oder entfernen** (siehe Abschnitt 4).

### B — Deploy-SSH (Kreativmedia)

1. **Neues Paar** (Mac, sicherer Ordner, **nicht** im Projektordner committen):

   ```bash
   ssh-keygen -t ed25519 -f ~/secrets/kc3k-deploy-2026 -C "github-actions-kc3k" -N ""
   ```

2. **Plesk** bei **`giger`**: neuen **öffentlichen** Key eintragen; **alten** Deploy-Key entfernen.
3. **GitHub** → Secrets → **`SSH_PRIVATE_KEY`** mit Inhalt der **neuen** Private-Datei ersetzen.
4. Test: `ssh -i ~/secrets/kc3k-deploy-2026 -p 2121 giger@80.74.151.81 "echo ok"`
5. **Actions → Deployment** manuell starten.

### C — Upload-Portal `/upload/` (2FA)

Falls `config.php` jemals öffentlich im GitHub-Repo lag: **TOTP-Secrets und Passwörter gelten als kompromittiert.**

1. Auf dem **Server** (oder lokal kopiert) `upload/config.php` bearbeiten — **nicht** ins Repo.
2. Neue Passwörter: `php -r "echo password_hash('NEUES_PASSWORT', PASSWORD_BCRYPT), PHP_EOL;"`
3. Neue TOTP-Secrets (pro User) neu in Authenticator-App einrichten (alte Einträge löschen).
4. Siehe [UPLOAD.md](UPLOAD.md).

### D — Persönlicher GitHub-Zugang (Desktop)

- Lieber **SSH-Key** nur für GitHub (getrennt von `kc3k-deploy`) statt langlebigem PAT.
- PAT: nur **Fine-grained**, Repo `seidenraupe/kc3k`, minimale Rechte, **Verfall** z. B. 90 Tage.

---

## 3. Empfohlene Architektur (weniger Risiko)

```text
[Cursor Desktop]  --SSH/PAT nur lokal-->  [GitHub main]
                                              |
                                              v
                                    [Actions: Deployment]
                                    nur 4 SSH-Secrets
                                              |
                                              v
                                    [Kreativmedia /kc3k.ch]
```

**Entfernen oder nicht einrichten** (wenn du nur Desktop nutzt):

| Weg | Aktion |
| --- | --- |
| Cloud-Agent-Push | **`GITHUB_PAT`** im Cursor-Environment **löschen** |
| Sync-Action | GitHub Secret **`CURSOR_AGENT_GIT_URL`** **löschen**; Workflow nur bei Bedarf manuell nutzen |
| Doppelte Remotes mit Token in URL | `git remote -v` — URLs **ohne** eingebettetes Token |

Entwicklung: ein Klon mit `origin = github.com/seidenraupe/kc3k`, `git push origin main`.

---

## 4. GitHub Repository — Secrets prüfen

https://github.com/seidenraupe/kc3k/settings/secrets/actions

| Secret | Behalten? | Inhalt |
| --- | --- | --- |
| `SSH_HOST` | Ja | `80.74.151.81` (kein Geheimnis) |
| `SSH_USER` | Ja | `giger` |
| `SSH_TARGET_DIR` | Ja | `/kc3k.ch` |
| `SSH_PRIVATE_KEY` | Ja, nach Rotation neu | Private Key **eine Zeile pro Block**, keine Anführungszeichen |
| `CURSOR_AGENT_GIT_URL` | **Nein**, wenn Desktop-only | Enthält Token — nach Leak **rotieren** oder Secret löschen |

**Forks / Logs:** Secrets sind in Forks nicht sichtbar; Workflow-Logs zeigen Secrets maskiert (`***`). Trotzdem nie Secrets in `echo` oder Fehlermeldungen printen (im Repo bereits vermieden).

---

## 5. Cursor Cloud

| Secret | Empfehlung |
| --- | --- |
| `GITHUB_PAT` | Nach Leak **widerrufen**; nur neu anlegen wenn Agent push braucht — sonst **weglassen** |
| Environment-Repos | Nur Repos, die der Agent wirklich nutzt (`kc3k-web` / aktuelles Origin-Repo) |

Agent-Chat-Verlauf kann Tokens enthalten — **nicht** in geteilten Transkripten vertrauen.

---

## 6. Repo-Hygiene (technisch)

- `kc3k-deploy` / `kc3k-deploy.pub` → `.gitignore` (bereits)
- `public/upload/config.php` → **nur auf Server**, nicht in Git (siehe Commit, der `config.php` aus dem Index entfernt)
- Keine `ghp_…` / Private Keys in Doku-Beispielen — nur Platzhalter `<TOKEN>`
- `.env` → `.gitignore` (bereits)

**Git-Historie:** Wenn echte Secrets **jemals** committet wurden, reicht Löschen im letzten Commit nicht für absolute Sicherheit — trotzdem **rotieren**, optional später History-Bereinigung (`git filter-repo`) nur bei Bedarf.

---

## 7. Nach der Rotation verifizieren

```bash
# GitHub Deploy
curl -fsSL https://kc3k.ch/version.txt

# SSH (lokal)
ssh -i <NEUER_KEY> -p 2121 giger@80.74.151.81 "test -d /kc3k.ch && echo ok"

# Upload: neues Passwort + TOTP testen unter https://kc3k.ch/upload/

# Kein Secret im Repo
git grep -i 'BEGIN OPENSSH PRIVATE' || echo OK
git grep -i 'ghp_' || echo OK
```

---

## 8. Wer was wann meldet

| Vorfall | Massnahme |
| --- | --- |
| PAT im Chat | PAT sofort löschen, neuer nur als Secret |
| SSH Private im Chat | Neues Keypaar + Plesk + GitHub Secret |
| Upload-TOTP im Repo/GitHub | Neue Secrets/Passwörter nur auf Server |
| Unbekannter Zugriff auf Plesk | Passwort `giger` zurücksetzen, SSH-Keys prüfen |

Bei akutem Missbrauch zusätzlich: Kreativmedia/Support, GitHub „Review authorized OAuth Apps“.