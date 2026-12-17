# Der Tab „Bundles“

Für Administratoren: welche Pakete das Projekt direkt installiert hat und welche davon eine neuere Version haben. Der Tab beantwortet „Was ist installiert, und was ist veraltet?“, während der Tab [System](system.de.md) „Läuft der Server gesund?“ beantwortet. Er steht hinter „System“ und erscheint wie dieser nur für Benutzer mit dem Recht `sulu.settings.dashboard_system`, denn Versionslisten helfen Angreifern. Nichts davon steht auf der Übersicht.

**Nicht der Tab „Erweiterungen“:** „Erweiterungen“ zeigt Kacheln, die andere Bundles mitbringen (Bewertungen, Glossar ...). „Bundles“ zeigt die Composer-Pakete des Projekts selbst: Versionen, keine Inhalte.

## Aufbau

Wie „System“ besteht der Tab aus Kacheln (Gruppe `bundles`). Mit „Anpassen“ lassen sie sich anordnen, ausblenden und zurücksetzen; die Anordnung wird je Benutzer gespeichert (`sulu_dashboard.layout.bundles`). Der Tab hat weder Zeitraum noch Sprachauswahl. Die Kacheln bleiben in ihrer Spalte.

| Kachel | Spalte | Inhalt |
|---|---|---|
| Updates (`sulu_bundles_updates`) | breit, zuerst | die direkten Pakete mit neuerer Version, siehe unten |
| Installierte Pakete (`sulu_bundles_installed`) | breit | alle direkten Pakete, wie sie jetzt installiert sind: Name, Version, Herkunft |
| Hinweise (`sulu_bundles_notices`) | schmal | was einen Blick wert ist, siehe unten |

„Direkt“ heißt: was die `composer.json` des Projekts verlangt (`require` und, wo installiert, `require-dev`; ohne `php` und `ext-*`), alle Typen, kein Filter auf Bundles: Sulu- und Symfony-Pakete ebenso wie die eigenen Bundles. Pakete, die diese nach sich ziehen, stehen nie in der Liste.

## Die Kachel „Updates“

Die Überschrift sagt, wie viele Updates es gibt und wie viele davon keine Änderung der `composer.json` brauchen („6 Updates, davon 5 ohne Änderung der composer.json“). Darunter stehen die Pakete in bis zu drei Abschnitten, je eine Tabelle mit Paket, „Installiert → neueste“ und einem Link „Änderungen“:

- **Update ohne Änderung der composer.json** (grün): Die neuere Version bleibt innerhalb der Vorgabe der `composer.json`. Ein Befehl genügt: `composer update vendor/paket`.
- **Neue Hauptversion** (gelb): Die Vorgabe muss geändert werden, oft auch der Code der Seite. Vorher die Änderungen lesen.
- **Seit der Prüfung geändert** (nur wenn es zutrifft): Die installierte Version ist nicht mehr die, die die Prüfung kannte, zum Beispiel weil danach jemand `composer update` ausgeführt hat. Diese Pakete zählen nicht als Update und bekommen kein „Update verfügbar“, bis die Prüfung erneut gelaufen ist.

„Änderungen“ verweist auf die Release-Hinweise des Pakets: `…/releases` bei GitHub, `…/-/releases` bei GitLab, in einem neuen Tab. Der Link wird aus der Quelladresse gebaut, die Composer meldet; für jeden anderen Host gibt es keinen Link. Jeder Abschnitt zeigt zehn Zeilen, den Rest holt „Alle anzeigen“. Ohne Update steht in der Kachel „Alle Pakete sind aktuell.“ und wann geprüft wurde.

Die Liste stammt vom letzten Lauf von `sulu:dashboard:system-check` (siehe [System](system.de.md), „Ein zweiter Composer-Lauf“). Bis er gelaufen ist, sagt die Kachel, dass die Prüfung noch nie lief, und nennt den Befehl; ist der Lauf gescheitert, nennt sie den Grund (bei fehlendem GitHub-Token mit einem Text samt Ausweg).

## Die Kachel „Installierte Pakete“

Alle direkten Pakete, wie sie jetzt installiert sind (gelesen aus `vendor/composer/installed.json`, ohne Cron-Job), je mit Version und Herkunft:

| Herkunft | Bedeutung |
|---|---|
| Release | eine normale Version von Packagist oder einem anderen Composer-Repository |
| Git-Repository | aus einem Git-Repository gebaut, das die `composer.json` nennt |
| Eigene Definition | ein Paket, das die `composer.json` selbst definiert (`"type": "package"`) |
| Lokaler Ordner | ein Ordner auf der Festplatte (`path`-Repository) |

Eine Entwicklungsversion, die Composer als Release behandelt (`dev-main as 1.6.5`), zeigt die Version und darunter in Grau „gilt als 1.6.5“. Die Kachel zeigt die ersten 15 Zeilen, den Rest holt „Alle anzeigen“. Pakete der Vendoren aus `highlight_vendors` stehen zuerst und sind fett.

## Die Kachel „Hinweise“

Eine Kachel aus Fakten wie „Zustand“ im Tab System: eine Überschrift („Alles in Ordnung“ oder „2 Punkte brauchen Aufmerksamkeit“) und eine Zeile je Befund. Zeilen erscheinen nur, wo sie zutreffen:

- **Prüfung auf neue Versionen:** noch nie gelaufen oder gescheitert (mit Grund).
- **Pakete aus einem lokalen Ordner** und **Entwicklungsversionen** (`dev-…`): **rot in `prod`**, denn ein Server soll veröffentlichte Versionen laufen lassen. Auf einem Entwicklungsrechner sind sie normal und ohne Farbe.
- **Nicht mehr gepflegt:** aufgegebene direkte Pakete (aus `composer audit` und der Prüfung der Versionen), gelb.
- **Seit der Prüfung geändert:** siehe oben, gelb, mit dem Befehl, der die Prüfung erneut ausführt.
- **Versionen mit Alias:** welche Entwicklungsversion als welches Release gilt (Information).
- **Letzte Prüfung:** wie lange sie her ist, gelb, wenn sie älter ist als `sulu_dashboard.system.max_age` Stunden.

Die Kachel „Zustand“ im Tab [System](system.de.md) wiederholt zwei dieser Befunde, damit man sie sieht, ohne diesen Tab zu öffnen: eine Zeile **Bundle-Updates** (die Zahl und wie viele davon ohne Änderung der `composer.json` gehen) und, nur in `prod`, eine rote Zeile für Pakete aus einem lokalen Ordner oder in einer Entwicklungsversion. Sie verschwinden zusammen mit dem Tab (`sulu_dashboard.bundles.tab: false`).

## Konfiguration

```yaml
sulu_dashboard:
    bundles:
        tab: true                  # false: kein Tab und kein zweiter Composer-Lauf in sulu:dashboard:system-check
        highlight_vendors: []      # Vendor-Präfixe, die zuerst und fett stehen, z. B. ['acme/'] für eigene Bundles; leer: niemand
```

`highlight_vendors` wirkt in „Updates“ und „Installierte Pakete“: Pakete, deren Name mit einem der Präfixe beginnt, stehen zuerst. Der Standard ist leer; über deine Vendoren ist nichts eingebaut.

## Recht und was gezeigt wird

Dasselbe Recht wie der Tab System: `sulu.settings.dashboard_system`. Ohne es gibt es keinen Tab, und die Kacheln werden weder aufgelistet noch von der API geliefert. Gezeigt werden Paketnamen, Versionen, die Art der Herkunft und ein Link auf eine öffentliche Release-Seite; keine Pfade des Servers, keine Adressen mit Benutzernamen, keine Tokens.
