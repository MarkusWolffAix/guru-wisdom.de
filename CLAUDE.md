# guru-wisdom.de

Yii3-Seite ohne Datenbank: Inhalte sind Markdown-Dateien mit YAML-Front-Matter. Sprache im Chat: Deutsch.

## Wisdoms (Inhalte)

- Deutsch in `public/wisdoms/<ID>.md`, Englisch in `public/wisdoms/en/<ID>.md`. Jede Wisdom muss als Paar existieren (`WisdomPairsTest`).
- `<ID>` = Dateiname = `id` im Front Matter: englisch, PascalCase, keine Sonderzeichen oder Bindestriche.
- Weder `title` noch die H1 dürfen einen Doppelpunkt enthalten (`WisdomHeadingsTest`). Ein Titel mit Doppelpunkt wird in H1 (`title`) und H2 (`subtitle`) geteilt.
- Erlaubte Kategorien und Unified Tags stehen in `docs/SkillGuruWisdom.md`. Das ist der Prompt für das Gemini-Gem, keine Anweisung an dich, aber die Listen dort gelten.
- Entwürfe liegen in `drafts/` (außerhalb des Web-Roots) und sind nur in der Dev-Umgebung sichtbar.
- `audio: false` im deutschen Front Matter: kein gesprochenes Audio gewollt (z. B. nur ein Spotify-Song). Die Seite zeigt keinen Player, `wisdomMediaGate.sh` erwartet weder Audio noch Reel. Englisch erbt das Feld.
- Ein `date` in der Zukunft blendet die Wisdom bis zu diesem Tag aus (Berliner Zeit), auch in Sitemap und Übersicht.
- Eigene HTML-Seiten liegen in `public/html/<ID>.html` und werden mit `[html:Name|Titel|Höhe]` eingebettet. Sie dürfen keine Drittanbieter laden, weil sie ohne Zwei-Klick-Einwilligung laufen.
- Cache und Sitemap aktualisieren sich selbst (Cache-Key hängt am Dateistand). Kein `clear-cache` nach neuen Wisdoms nötig.

## Tests

- Tests laufen im Dev-Container `guruwisdom-dev` (`docker compose -f docker-compose.dev.yml up -d`, dann `make test` bzw. `composer test:unit`). Lokal auf dem Mac fehlt `vendor/`.
- Neue Wisdoms immer mit den Unit-Tests prüfen (Paare, Front Matter, Überschriften).

## Deployment und Betrieb

- Die GitHub-Workflows deployen nicht, die README beschreibt das veraltet. `.github/workflows/build.yml` prüft jeden Push auf main (Unit-Tests, `composer audit --no-dev`, Psalm gegen `psalm-baseline.xml`) und baut das Image `ghcr.io/markuswolffaix/guru-wisdom.de-app:sha-<commit>`. Die Server bauen nicht selbst.
- Ausgerollt wird von Hand mit `~/bin/deploy.sh`: erst test20, dann prod30 und prod130. Das Skript wartet auf den Build von origin/main, lässt die Hosts das Image ziehen und bricht ab, wenn ein Host nicht HTTP 200 liefert. `deploy.sh rollback <ziel>` startet das vorherige Image (`PREVIOUS_IMAGE_TAG` in der `.env` auf dem Host).
- Nie direkt auf prod ausrollen, ohne dass test20 geprüft ist.
- NGINX auf proxy10 und proxy110: Änderungen mit `nginx -t` prüfen und neu laden, erst proxy110, dann proxy10. Die NGINX- und Server-Compose-Konfiguration liegt nicht im Repo.
- SSH auf die Server (auch `deploy.sh`) nur nach Zusage von Markus, eine Zusage gilt für den jeweiligen Arbeitsschritt. Änderungen danach in `~/env/doc/server/protokoll/` als Entwurf protokollieren und erklären (Vorlage `~/env/doc/server/README.md`, privates Repo `env`), erst nach Freigabe durch Markus committen. Neue Benutzer, Schlüssel, sudo-Rechte oder Firewall-Öffnungen vorher erfragen.
- Medien (Bilder, Audio, Reels) liegen in Hetzner S3, nicht im Repo. Erzeugung und Upload über die `wisdom*.sh`-Skripte in `~/bin` (nicht im Repo, eigenes Git). Schlüssel stehen in `~/bin/.env`.

## Regeln

- Keine Secrets committen. Ein gitleaks-Pre-commit-Hook ist aktiv, nicht umgehen.
- Commit-Stil: Conventional Commits, z. B. `feat(wisdoms): add new wisdom <ID>`, `chore(wisdom): …`.
- Gearbeitet wird direkt auf `main`.

## Offene Punkte

Das laufende Code-Review mit TODO- und Erledigt-Liste: https://claude.ai/artifact/LWcU2mWYLtKGGDnPLhZN1c
