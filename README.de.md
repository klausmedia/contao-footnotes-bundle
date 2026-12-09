# Fußnoten-Bundle für Contao

[English](README.md)

Fußnoten für Text-Elemente: im Editor einfügen, automatisch nummerieren und als barrierearme Liste ausgeben. Eine Fußnote lässt sich mehrfach verwenden, auch über mehrere Seiten mit durchgehender Nummerierung.

![Text mit Fußnoten und Fußnotenliste im Frontend](docs/images/frontend-adding-footnotes.png)

## Voraussetzungen

- Contao 5.7 oder Contao 6.x
- PHP 8.2 oder neuer (Contao 6 verlangt PHP 8.4)
- Für Fußnoten in Nachrichten: das News-Bundle von Contao (optional)

## Installation

Im Contao Manager nach `klausmedia/contao-footnotes-bundle` suchen, das Paket installieren und die Datenbank aktualisieren.

Oder auf der Konsole:

```bash
composer require klausmedia/contao-footnotes-bundle
vendor/bin/contao-console contao:migrate
```

Die Aktualisierung der Datenbank legt Folgendes an:

| Name | Zweck |
| --- | --- |
| `tl_footnotes` | Die Fußnotentexte |
| `tl_page.fn_continuous` | Einstellung **Fußnoten fortlaufend nummerieren** einer Seite |

## Fußnoten einfügen

Der Editor der Text-Elemente (und anderer Inhaltselemente, siehe unten) bekommt am Ende der Toolbar eine Fußnoten-Schaltfläche. Sie öffnet einen Dialog mit zwei Reitern:

- **Neu**: den Fußnotentext schreiben. Die Fußnote wird an der Cursorposition eingefügt.
- **Wiederverwenden**: eine Fußnote wählen, die es auf der Seite bzw. in der Nachricht schon gibt (bei fortlaufender Nummerierung: in der Gruppe). Sie behält ihre Nummer.

![Fußnoten-Schaltfläche am Ende der Editor-Toolbar](docs/images/backend-editor-button.png)

<p>
  <img src="docs/images/backend-dialog-new.png" width="49%" alt="Fußnoten-Dialog, Reiter Neu">
  <img src="docs/images/backend-dialog-reuse.png" width="49%" alt="Fußnoten-Dialog, Reiter Wiederverwenden">
</p>

Ein Doppelklick auf eine Fußnote im Text öffnet sie zum Bearbeiten. Im Text lässt sich eine Fußnote nicht überschreiben, nur als Ganzes löschen.

Das Bundle ersetzt das Editor-Template nicht. Die Schaltfläche kommt erst im Browser zum Editor dazu, angepasste `be_tinyMCE`-Templates behalten deshalb ihre eigenen Schaltflächen und Einstellungen. Das funktioniert mit TinyMCE (Contao 5.7) und HugeRTE (Contao 6).

## Fußnoten in anderen Feldern

Nicht nur das Textfeld: Jedes Editor-Feld eines Inhaltselements bekommt die Fußnoten-Schaltfläche, auch in Elementen anderer Erweiterungen und in [Rocksolid Custom Elements](https://github.com/madeyourday/contao-rocksolid-custom-elements), einschließlich der Felder innerhalb eines Feldes vom Typ `list` (`'inputType' => 'list'`, wiederholbare Feldgruppen). Eine Konfiguration ist nicht nötig. Innerhalb eines Elements werden die Fußnoten in der Reihenfolge der Felder im Bearbeitungsformular nummeriert (bei Custom Elements: in der Reihenfolge ihrer Konfiguration). Die Nummern müssen auf allen Seiten, in den Rücksprüngen und im Backend gleich sein. Sie können deshalb nicht vom Template abhängen, das erst bei der Ausgabe ausgewertet wird. Gibt ein Template die Felder in anderer Reihenfolge aus, legt man die Felder in der Konfiguration in der Reihenfolge des Templates an. Mehrere Editoren in einem Element setzen ihre Nummern schon beim Bearbeiten fort.

Um die Schaltfläche für ein Feld abzuschalten, setzt man `footnotes` auf `false`. In der Konfiguration eines Custom Elements (`templates/rsce_*_config.php`):

```php
'fields' => [
    'text' => [
        'inputType' => 'textarea',
        'eval' => ['rte' => 'tinyMCE', 'footnotes' => false],
    ],
],
```

Für das Feld einer anderen Erweiterung, in `contao/dca/tl_content.php` der eigenen Anwendung:

```php
$GLOBALS['TL_DCA']['tl_content']['fields']['feldname']['eval']['footnotes'] = false;
```

Das Template muss das Feld als HTML ausgeben. Entfernt es die Tags (z. B. mit `striptags`) oder nutzt es den Wert in einem Attribut, erscheint dort ein Sternchen statt der Nummer. Für solche Felder schaltet man die Fußnoten ab.

## Nummerierung

Die Fußnoten werden pro Seite (alle Artikel) bzw. pro Nachricht nummeriert, in der Reihenfolge, in der die Elemente erscheinen. Verschachtelte Elemente zählen direkt nach ihrem Eltern-Element. Eine wiederverwendete Fußnote behält ihre Nummer.

Ausgeblendete Elemente, Artikel, Nachrichten und Seiten zählen nicht mit, auch außerhalb ihrer Start- und Stoppzeit. In der Frontend-Vorschau mit unveröffentlichten Inhalten zählt alles. Im Backend zählt die gerade bearbeitete Seite bzw. Nachricht immer mit.

Die Nummern werden nicht gespeichert, sondern bei der Ausgabe berechnet. Wer ein Element verschiebt, ausblendet oder löscht, bekommt die neue Nummerierung also automatisch.

## Fußnotenliste

Das Inhaltselement **Fußnotenliste** zeigt die Fußnoten, die auf seiner Seite bzw. in seiner Nachricht verwendet werden. Jeder Eintrag springt zurück zur Stelle im Text: „↑“ bei einer Stelle, „↑ a b c“ bei mehreren, auch auf anderen Seiten einer Gruppe.

### Fußnotenliste im Seitenlayout

Die Fußnotenliste lässt sich auch als Inhaltselement des Themes anlegen (**Themes → Inhaltselemente**) und ins Seitenlayout einbinden. Sie zeigt dann die Fußnoten der jeweils angezeigten Seite.

- Auf einer News-Leserseite ohne eigene Fußnoten zeigt sie die Fußnoten der Nachricht. Dafür muss die Liste im Layout nach „Artikel“ stehen, weil die Nachricht erst nach ihrer Ausgabe bekannt ist.
- Enthält die Seite bzw. Nachricht selbst eine sichtbare Fußnotenliste, bleibt die Liste im Layout leer.
- Eine Fußnotenliste einer anderen Seite, z. B. über „Inhaltselement einfügen“ eingebunden, zeigt ebenfalls die Fußnoten der angezeigten Seite.

## Fortlaufende Nummerierung über mehrere Seiten

In den Einstellungen einer Seite (reguläre Seite, Startpunkt oder Ordnerseite) im Bereich **Fußnoten** die Option **Fußnoten fortlaufend nummerieren** aktivieren. Diese Seite und alle Unterseiten bilden dann eine Gruppe:

```
Handbuch  [x] Fußnoten fortlaufend nummerieren
 ├─ Kapitel 1   Text: A[1] … B[2]         Liste: 1, 2
 ├─ Kapitel 2   Text: C[3] … B[2] … D[4]  Liste: 2, 3, 4
 └─ Kapitel 3   Text: E[5] … A[1]         Liste: 1, 5
```

![Einstellung Fußnoten fortlaufend nummerieren in den Seiteneinstellungen](docs/images/backend-page-settings.png)

- Die Seiten werden in der Reihenfolge der Seitenstruktur nummeriert: Elternseite vor ihren Unterseiten, Geschwister nach ihrer Sortierung. Startnummern sind nicht nötig, wer eine Seite verschiebt, nummeriert die Gruppe neu.
- Die Fußnoten gehören der Gruppe: **Wiederverwenden** bietet die Fußnoten aller Seiten an, und eine wiederverwendete Fußnote trägt auf jeder Seite dieselbe Nummer.
- Die Fußnotenliste einer Seite enthält alle Fußnoten, die auf dieser Seite vorkommen, mit Rücksprüngen zu allen Stellen auf allen Seiten.
- Eine Unterseite mit eigener Einstellung bildet eine eigene Gruppe.
- Beim Ein- oder Ausschalten einer Gruppe werden die Fußnoten der betroffenen Seiten in ihre neue Gruppe kopiert. Die alten Datensätze erscheinen danach im Backend-Modul als verwaist und lassen sich dort löschen.

![Zweite Seite einer Gruppe: Die Nummerierung geht mit 4 weiter, Fußnote 2 von der ersten Seite behält ihre Nummer](docs/images/frontend-across-pages.png)

## Backend: Inhalte → Fußnoten

Das Modul zeigt die Fußnoten in der Seitenstruktur:

- Unter jeder Seite stehen die Fußnoten, die auf ihr vorkommen, mit ihrer Nummer. Eine Fußnote, die auf mehreren Seiten vorkommt, steht unter jeder davon, mit „auch auf: …“.
- Gruppen mit fortlaufender Nummerierung sind gekennzeichnet. Die Kennzeichnung öffnet die Fußnoten-Einstellungen der Seite.
- Nachrichten stehen nach Archiv geordnet. Fußnoten, die nicht mehr verwendet werden, sind als „nicht verwendet“ gekennzeichnet oder stehen unter „Verwaist“.
- Der Baum lässt sich auf- und zuklappen, mit **Alle öffnen/schließen** auch auf einmal. Der Zustand bleibt im Browser gespeichert.
- Neben dem Stift (Fußnotentext bearbeiten) hat jede Fußnote zwei Schaltflächen:
  - **Element bearbeiten** öffnet das Inhaltselement mit dem Verweis, wenn die Fußnote auf der Seite in genau einem Element steht. Der Tooltip nennt den Elementtyp.
  - **Elementliste** öffnet die Elementliste des Artikels, der Nachricht oder des verschachtelten Elements, in dem die Fußnote steht.

**Suchen und filtern** in der rechten Spalte (auf schmalen Bildschirmen über die Filter-Schaltfläche):

| Eingabe | Zeigt |
|---|---|
| `Impressum` | Fußnoten, deren Text das Wort enthält, und alle Fußnoten unter einer Seite, einem Archiv oder einer Nachricht mit diesem Titel |
| `#3` oder `[3]` | Fußnote Nummer 3 auf allen Seiten |
| `#3-7` oder `[3 – 7]` | Nummern 3 bis 7; `#10-` ab 10, `#-5` bis 5 |
| `#1 #4-5` | mehrere Nummern, eine davon muss passen |
| `Impressum #2-4` | kombiniert: Nummern 2 bis 4 unter der Seite „Impressum“ |

Jedes Wort muss passen. **Nur nicht verwendete** zeigt nur Fußnoten, die in keinem Text verwendet werden, auch zusammen mit der Suche.

![Backend-Modul Inhalte → Fußnoten](docs/images/backend-module.png)

**Bearbeiten** ändert den Fußnotentext an allen Stellen, an denen die Fußnote verwendet wird. Der Editor bietet dieselben Funktionen wie im Fußnoten-Dialog.

![Bearbeiten einer Fußnote im Backend-Modul](docs/images/backend-module-edit.png)

**Löschen** entfernt die Fußnote aus allen Texten. Vorher entsteht von jedem geänderten Element eine Version. Eine gelöschte Fußnote lässt sich unter **System → Wiederherstellen** zurückholen. Danach im Element über die Versionsauswahl die vorherige Version einspielen, dann steht die Fußnote wieder im Text.

**Verwaiste Fußnoten löschen** entfernt alle Fußnoten, die in keinem Text mehr vorkommen. Das lässt sich nicht rückgängig machen.

## Elementliste im Backend

Die Nummern in der Vorschau der Elementliste aktualisieren sich ohne Neuladen, sobald Elemente aus- oder eingeblendet, verschoben oder gelöscht werden. Eine Fußnotenliste im selben Artikel oder verschachtelten Element aktualisiert sich mit. Geänderte Elemente zeigen kurz eine Linie an ihrem unteren Rand.

![Elementliste mit Fußnotennummern und einer Fußnotenliste in der Vorschau](docs/images/backend-element-list.png)

## Kopieren und Verschieben

Beim Kopieren oder Verschieben von Elementen, Artikeln, Seiten oder Nachrichten kommen die Fußnoten mit. Wird ein Element auf eine andere Seite oder in eine andere Nachricht verschoben, werden seine Fußnoten dorthin kopiert.

## Speicherung

Im Text des Elements steht nur ein Platzhalter:

```html
<span class="footnote-link" data-footnote-alias=":1782395428036">*</span>
```

Der Fußnotentext liegt in `tl_footnotes` (`ptable` = `tl_page` oder `tl_news`, `pid`, `alias`, `content`). Bei einer Gruppe mit fortlaufender Nummerierung ist `pid` die oberste Seite der Gruppe.

## Templates

| Template | Ausgabe |
| --- | --- |
| `component/_footnote.html.twig` | Der Verweis im Text |
| `content_element/footnote_list.html.twig` | Die Fußnotenliste |
| `backend/footnote_overview.html.twig` | Der Baum des Backend-Moduls |

## Einschränkungen

- Fußnoten funktionieren in den Editor-Feldern von Inhaltselementen, nicht in anderen Tabellen (z. B. im Teaser einer Nachricht).
- Ändert man den Typ eines Elements, z. B. von „Text“ in „Überschrift“, behält Contao den alten Text, gibt ihn aber nicht mehr aus. Seine Fußnoten zählen dann nicht mehr mit. Das gilt auch für die Daten eines früheren Custom Elements.
- Fußnoten in Elementen, die über „Inhaltselement einfügen“ auf einer anderen Seite erscheinen, werden nach ihrer ursprünglichen Seite nummeriert.
- Ein Verweis springt immer zur Fußnotenliste der eigenen Seite. Jede Seite mit Fußnoten braucht deshalb eine Fußnotenliste, als Inhaltselement oder im Seitenlayout.

## Tests

```bash
composer install
vendor/bin/phpunit
```

Weitere Tests, die ohne Composer und ohne Contao-Installation laufen (Integrationstest mit nachgebildeter Datenbank, Signaturen von Contao 5.7 und 6.0, Template- und JavaScript-Tests), liegen in `tests/Standalone/`, siehe die [README](tests/Standalone/README.md) dort:

```bash
php tests/Standalone/run-all.php
```

## Fehler melden

Bitte als [GitHub Issue](https://github.com/klausmedia/contao-footnotes-bundle/issues).

## Lizenz

[MIT](LICENSE) © Benny Klaus

Die Software wird kostenlos und ohne Gewährleistung bereitgestellt, die Einzelheiten regelt die [Lizenz](LICENSE). Vor Installation und Aktualisierung empfiehlt sich eine Sicherung von Dateien und Datenbank.
