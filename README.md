# guru-wisdom.de

Quellcode von [guru-wisdom.de](https://guru-wisdom.de) (Deutsch) und [guru-wisdom.com](https://guru-wisdom.com) (Englisch): philosophische, spirituelle und historische Texte („Wisdoms“) mit Bild, Audio und Musik.

Die Seite kommt ohne Datenbank aus. Jede Wisdom ist eine Markdown-Datei mit YAML-Front-Matter, die App liest die Dateien und hält einen Index im Datei-Cache.

## Technik

- [Yii3](https://github.com/yiisoft) auf [FrankenPHP](https://frankenphp.dev/) (PHP 8.5), ausgeliefert als Docker-Image
- Medien (Bilder, Audio, Reels) liegen in S3-Object-Storage, nicht im Repository
- Cloudflare vor der Seite, Seiten werden dort einige Minuten gecacht
- Keine Cookies, keine Drittanbieter ohne Zwei-Klick-Einwilligung

## Inhalte

| Ort | Inhalt |
|---|---|
| `public/wisdoms/<ID>.md` | Wisdom auf Deutsch |
| `public/wisdoms/en/<ID>.md` | dieselbe Wisdom auf Englisch (jede Wisdom gibt es als Paar) |
| `drafts/` | Entwürfe, nur in der Entwicklungsumgebung sichtbar |
| `public/html/<ID>.html` | eigene HTML-Seiten, eingebettet mit `[html:Name\|Titel\|Höhe]` |

Die `<ID>` ist zugleich Dateiname und URL (`/SaintNicholasLegend`): englisch, PascalCase, ohne Sonderzeichen. Ein `date` in der Zukunft blendet die Wisdom bis zu diesem Tag aus. Erlaubte Kategorien und Tags stehen in [`docs/SkillGuruWisdom.md`](docs/SkillGuruWisdom.md), die Regeln für Front Matter und Überschriften prüfen die Unit-Tests.

Cache und Sitemap aktualisieren sich selbst, sobald sich eine Datei ändert.

## Lokale Entwicklung

Voraussetzung: Docker mit Docker Compose.

```bash
git clone https://github.com/MarkusWolffAix/guru-wisdom.de.git
cd guru-wisdom.de
make up        # Dev-Container starten (docker-compose.dev.yml)
```

Danach läuft die Seite auf <http://localhost:8080> (Deutsch) und <http://en.localhost:8080> (Englisch). Der Quellcode ist in den Container eingebunden, Änderungen sind sofort sichtbar.

Weitere Befehle zeigt `make help`, die wichtigsten:

| Befehl | Zweck |
|---|---|
| `make test` | Unit- und Funktionstests (PHPUnit) |
| `make check` | alles, was die CI prüft: Tests, Psalm, Abhängigkeiten, `composer audit` |
| `make psalm` | statische Analyse |
| `make build` | Dev-Image neu bauen |
| `make shell` | Shell im Container |

## CI und Deployment

Jeder Push auf `main` startet [`.github/workflows/build.yml`](.github/workflows/build.yml):

1. Unit-Tests, `composer audit --no-dev`, Abhängigkeits-Check und Psalm (gegen `psalm-baseline.xml`)
2. Bau des Produktions-Images `ghcr.io/markuswolffaix/guru-wisdom.de-app:sha-<commit>`

Die Pipeline rollt nicht aus. Ausgerollt wird von Hand mit einem Skript außerhalb dieses Repositorys: Es wartet auf den Build des aktuellen Commits, lässt erst den Testserver und danach die beiden Produktionsserver das Image ziehen und bricht ab, sobald ein Server nicht mit HTTP 200 antwortet. Ein Rollback startet das vorherige Image. Die Server bauen nichts selbst, sie starten nur das fertige Image mit [`docker-compose.server.yml`](docker-compose.server.yml).

## Kontakt

Impressum und Kontakt: [guru-wisdom.de/imprint](https://guru-wisdom.de/imprint)
