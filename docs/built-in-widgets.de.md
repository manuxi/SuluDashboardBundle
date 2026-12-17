# Eingebaute Kacheln

Die Kacheln dieses Bundles nutzen dasselbe Interface wie die Kacheln anderer Bundles ([Eigene Kachel in 5 Minuten](widgets.de.md)). Die Sprachauswahl in der Toolbar stellt die Inhaltssprache aller Kacheln ein.

| Schlüssel | Kachel | Art | Spalte | Recht |
|---|---|---|---|---|
| `sulu_pages` | Seiten: Summe und Aufteilung nach Status | number | row | Webspace-Recht der jeweiligen Seite |
| `sulu_articles` | Artikel: Summe und Aufteilung nach Status | number | row | Recht des Artikeltyps |
| `sulu_snippets` | Schnipsel | number | row | `sulu.snippet.snippets` |
| `sulu_media` | Medien | number | row | `sulu.media.collections` |
| `sulu_open_items` | Offene Entwürfe | custom | main | Webspace und Artikeltyp |
| `sulu_seo` | Suchmaschinen-Angaben: Ringe mit „Was fehlt?“ | custom | main | Webspace und Artikeltyp |
| `sulu_translations` | Übersetzungen (nur bei mehr als einer Sprache) | custom | side | Webspace und Artikeltyp |
| `sulu_activities` | Letzte Aktivität | custom | side | `sulu.activities.activities` |
| `sulu_system_*` | Tab „System“ (Gruppe `system`): Zustand (breit, zuerst), Sicherheitslücken (breit), Speicher, Versionen, Umgebung | custom | main, side | `sulu.settings.dashboard_system` |
| `sulu_visitors` | Besucher (7 Tage), nur mit der Log-Statistik und `log_stats.overview_tile: true`; sonst stehen die Besucher im Tab, siehe [Tabs](tabs.de.md) | custom | side | `sulu.settings.log_stats` |

![Das Dashboard](img/dashboard-overview.de.png)

## Rechte der Inhalte

Sulus List-API kann diese Fragen nicht in einer Anfrage beantworten (Zahlen je Workflow-Status über mehrere Webspaces und Artikeltypen, gemischte Listen aus Seiten und Artikeln). Das Bundle liest deshalb die aktuellen Zeilen der Inhaltstabellen selbst, nur lesend, und wendet dieselben Rechte an wie Sulu: Seiten nach dem Sicherheitskontext ihres Webspaces (`sulu.webspaces.<key>`), Artikel nach dem Kontext ihrer Typgruppe, wie die Artikelliste. Inhalte, die der Benutzer nicht sehen darf, werden weder gezählt noch aufgelistet. Die letzte Aktivität kommt aus Sulus eigener Aktivitäts-API, die Texte übersetzt und Rechte auf dem Server prüft.

Die Farben des Workflow-Status sind dieselben wie in Sulus Listen: Grün heißt, es gibt eine Live-Fassung, Orange heißt unveröffentlichte Änderungen.

## Offene Entwürfe

Seiten und Artikel, die nicht so live sind, wie sie bearbeitet wurden (nie veröffentlicht, unveröffentlichte Änderungen, zur Abnahme). Andere Bundles (Events, Bewertungen, ...) können ihre Inhalte ergänzen, siehe [Eigene Kachel](widgets.de.md#einträge-für-offene-entwürfe-liefern); dann erscheinen sie in der Tabelle und im Typ-Filter. Die Tabelle hat die Spalten Titel, Typ (Icon plus Titel des Templates, in der Admin-Sprache des Benutzers) und Geändert (Bearbeiter im Tooltip). Der Stift-Button öffnet den Eintrag. Filter (Typ, „Nur meine“) und Sortierung werden je Benutzer gespeichert. Zehn Zeilen sind sichtbar, „Alle anzeigen“ zeigt den Rest.

## Suchmaschinen-Angaben

Drei Ringe für die veröffentlichten Seiten und Artikel der gewählten Sprache: Anteil mit eigenem SEO-Titel, mit Meta-Beschreibung und mit Vorschaubild (Excerpt-Bild). Unter jedem Ring klappt „Was fehlt?“ die Liste der Seiten und Artikel auf, denen genau diese Angabe fehlt: Typ-Symbol, Titel, jüngste Änderung zuerst. Ein Klick auf den Titel öffnet das Formular in der gewählten Sprache direkt im passenden Tab: im Tab „SEO“ für SEO-Titel und Meta-Beschreibung, im Tab „Excerpt“ für das Vorschaubild. Zuerst erscheinen zehn Einträge, „Alle anzeigen“ zeigt bis zu 50. Es ist immer nur eine Liste offen. Gelistet wird nur, was der Benutzer ansehen darf (Webspace-Recht der Seite, Recht des Artikeltyps). Die Abfrage ist eine einzige je Inhaltsart (Seiten, Artikel) und liefert Zahlen und alle drei Listen zugleich. 

![Suchmaschinen-Angaben mit offener Liste „Ohne Vorschaubild“](img/dashboard-seo.de.png)

Die Kachel kennt nur, was Sulu speichert. Regeln eines Projekts (zum Beispiel eine Längenprüfung des Titels) gehören in eine Kachel dieses Projekts.

## Übersetzungen

Je Sprache außer dem Original: wie viele Seiten und Artikel übersetzt sind, wie viele fehlen und wie viele veraltet sind. Die Originalsprache ist die Standardsprache des Webspaces (Artikel nutzen die Standardsprache des ersten Webspaces). Eine Übersetzung ist veraltet, wenn das Original mehr als einen Tag nach ihr geändert wurde. „Was fehlt?“ listet die ersten Einträge und öffnet das Formular dieser Sprache.

## Recht für das Dashboard

Unter Einstellungen → Benutzerrollen → Einstellungen entscheidet das Recht `sulu.settings.dashboard` („Ansehen“), ob eine Rolle das Dashboard bekommt. Ohne das Recht verhält sich Sulu wie bisher: kein Menüpunkt, eine leere Startseite.
