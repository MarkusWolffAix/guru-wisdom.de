# guru-wisdom.de

Yii3-Seite ohne Datenbank: Inhalte sind Markdown-Dateien mit YAML-Front-Matter. Sprache im Chat: Deutsch.

## Wisdoms (Inhalte)

- Deutsch in `public/wisdoms/<ID>.md`, Englisch in `public/wisdoms/en/<ID>.md`. Jede Wisdom muss als Paar existieren (`WisdomPairsTest`).
- `<ID>` = Dateiname: englisch, PascalCase, keine Sonderzeichen oder Bindestriche.
- Neue Wisdoms haben im deutschen Front Matter nur `description`, `date`, `tags`, `categories` und später `source`. `id`, `title`, `subtitle` und `author` fehlen absichtlich, nicht ergänzen: Titel und Untertitel stehen als H1 und H2 im Text.
- `source` nennt Konto und Gemini-Chat in einer Zeile: `source: mwolff77 - https://gemini.google.com/app/<Chat-ID>` (Konto `mwolff77` oder `markus.wolff`, nie die E-Mail-Adresse, das Repo ist öffentlich). Immer nur ein Link, bei mehreren Chats in der Regel der älteste. Englisch erbt das Feld und kann es überschreiben. Das Feld ist optional: Das Gem lässt es weg, die Links werden gesammelt alle paar Monate nachgetragen. Fehlt es, nichts erfinden und kein `TODO` eintragen; `WisdomFrontmatterTest` prüft das Format, wenn es da ist.
- Weder die H1 noch ein vorhandenes `title` dürfen einen Doppelpunkt enthalten (`WisdomHeadingsTest`). Ein Titel mit Doppelpunkt wird in H1 und H2 geteilt.
- Erlaubte Kategorien und Unified Tags stehen in `docs/SkillGuruWisdom.md`. Das ist der Prompt für das Gemini-Gem, keine Anweisung an dich, aber die Listen dort gelten.
- Entwürfe liegen in `drafts/` (außerhalb des Web-Roots) und sind nur in der Dev-Umgebung sichtbar.
- `audio: false` im deutschen Front Matter: kein gesprochenes Audio gewollt (z. B. nur ein Spotify-Song). Die Seite zeigt keinen Player, `wisdomMediaGate.sh` erwartet weder Audio noch Reel. Englisch erbt das Feld.
- `speech: false` im deutschen Front Matter: noch keine Vorlese-Aufnahme (`audio/speech/<ID>.m4a`) im Object-Storage, die Seite zeigt kein Ohr. Ohne das Feld erscheint das Ohr immer, geprüft wird die Datei nicht. Nach dem Upload beider Sprachen die Zeile entfernen. Englisch erbt das Feld. Entwürfe haben nie ein Ohr.
- Ein `date` in der Zukunft blendet die Wisdom bis zu diesem Tag aus (Berliner Zeit), auch in Sitemap und Übersicht.
- Eigene HTML-Seiten liegen in `public/html/<ID>.html` und werden mit `[html:Name|Titel|Höhe]` eingebettet. Sie dürfen keine Drittanbieter laden, weil sie ohne Zwei-Klick-Einwilligung laufen.
- Cache und Sitemap aktualisieren sich selbst (Cache-Key hängt am Dateistand). Kein `clear-cache` nach neuen Wisdoms nötig.

## Tests

- Tests laufen im Dev-Container `guruwisdom-dev` (`docker compose -f docker-compose.dev.yml up -d`, dann `make test` bzw. `composer test:unit`). Lokal auf dem Mac fehlt `vendor/`.
- Neue Wisdoms immer mit den Unit-Tests prüfen (Paare, Front Matter, Überschriften).

## Deployment und Betrieb

- Die GitHub-Workflows deployen nicht. `.github/workflows/build.yml` prüft jeden Push auf main (Unit-Tests, `composer audit --no-dev`, Psalm gegen `psalm-baseline.xml`) und baut das Image `ghcr.io/markuswolffaix/guru-wisdom.de-app:sha-<commit>`. Die Server bauen nicht selbst.
- Ausgerollt wird von Hand mit einem Skript außerhalb des Repos: erst auf den Testserver, nach dessen Prüfung auf die Produktionsserver. Nie direkt auf Produktion ausrollen.
- Zugriff auf die Server nur nach Zusage von Markus, eine Zusage gilt für den jeweiligen Arbeitsschritt.
- Medien (Bilder, Audio, Reels) liegen in S3-Object-Storage, nicht im Repo, und werden mit Skripten außerhalb des Repos erzeugt und hochgeladen.
- Hostnamen, Pfade und Abläufe für den Betrieb stehen in `CLAUDE.local.md` (nicht im Repo).

## Regeln

- Keine Secrets committen. Ein gitleaks-Pre-commit-Hook ist aktiv, nicht umgehen.
- Commit-Stil: Conventional Commits, z. B. `feat(wisdoms): add new wisdom <ID>`, `chore(wisdom): …`.
- Gearbeitet wird direkt auf `main`.

## Offene Punkte

Das laufende Code-Review mit TODO- und Erledigt-Liste: https://claude.ai/artifact/LWcU2mWYLtKGGDnPLhZN1c
