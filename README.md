# Footnotes bundle for Contao

[Deutsch](README.de.md)

Footnotes for text elements: insert them in the rich text editor, number them automatically and output them as an accessible list. A footnote can be reused several times, also across several pages with continuous numbering.

![Text with footnotes and the footnote list in the front end](docs/images/frontend-adding-footnotes.png)

## Requirements

- Contao 5.7 or Contao 6.x
- PHP 8.2 or later (Contao 6 requires PHP 8.4)
- For footnotes in news: the Contao news bundle (optional)

## Installation

Search for `klausmedia/contao-footnotes-bundle` in the Contao Manager, install the package and update the database.

Or on the command line:

```bash
composer require klausmedia/contao-footnotes-bundle
vendor/bin/contao-console contao:migrate
```

The database update creates the following:

| Name | Purpose |
| --- | --- |
| `tl_footnotes` | The footnote texts |
| `tl_page.fn_continuous` | Setting **Continuous footnote numbering** of a page |

## Inserting footnotes

The rich text editor of text elements (and of other content elements, see below) gets a footnote button at the end of its toolbar. It opens a dialog with two tabs:

- **New**: write the footnote text. It is inserted at the cursor position.
- **Reuse**: choose a footnote that already exists on the page or news item (with continuous numbering: in the group). It keeps its number.

![Footnote button at the end of the editor toolbar](docs/images/backend-editor-button.png)

<p>
  <img src="docs/images/backend-dialog-new.png" width="49%" alt="Footnote dialog, tab New">
  <img src="docs/images/backend-dialog-reuse.png" width="49%" alt="Footnote dialog, tab Reuse">
</p>

Double-click a footnote in the text to edit it. A footnote cannot be overwritten in the text, only deleted as a whole.

The bundle does not replace the editor template. The button is added to the editor at runtime, so customized `be_tinyMCE` templates keep their own buttons and settings. This works with TinyMCE (Contao 5.7) and HugeRTE (Contao 6).

## Footnotes in other fields

Not only the text field: every rich text field of a content element gets the footnote button, also in elements of other extensions and in [Rocksolid Custom Elements](https://github.com/madeyourday/contao-rocksolid-custom-elements), including the fields inside a field of the type `list` (`'inputType' => 'list'`, repeatable groups of fields). No configuration is needed. Within an element the footnotes are numbered in the order of the fields in the edit form (for custom elements: the order in their configuration), and several editors in one element continue each other's numbers while editing. The numbers must be the same on all pages, in back links and in the back end, so they cannot depend on the template, which is only evaluated when the element is displayed. If a template outputs the fields in a different order, arrange the fields in the configuration in the order of the template.

To switch the button off for a field, set `footnotes` to `false`. In the configuration of a custom element (`templates/rsce_*_config.php`):

```php
'fields' => [
    'text' => [
        'inputType' => 'textarea',
        'eval' => ['rte' => 'tinyMCE', 'footnotes' => false],
    ],
],
```

For the field of another extension, in `contao/dca/tl_content.php` of your application:

```php
$GLOBALS['TL_DCA']['tl_content']['fields']['field_name']['eval']['footnotes'] = false;
```

The template must output the field as HTML. If it removes the tags (e.g. with `striptags`) or uses the value in an attribute, an asterisk appears instead of the number. Switch the footnotes off for such fields.

## Numbering

Footnotes are numbered per page (all articles) or per news item, in the order in which the elements are displayed. Nested elements count directly after their parent element. A reused footnote keeps its number.

Hidden elements, articles, news items and pages do not count, also outside their start and stop dates. In the front end preview with unpublished content everything counts. In the back end the page or news item being edited always counts.

The numbers are not stored. They are calculated when the page is displayed, so moving, hiding or deleting an element renumbers automatically.

## Footnote list

The content element **Footnote list** shows the footnotes used on its page or news item. Each entry links back to the place in the text: “↑” for one place, “↑ a b c” for several places, also on other pages of a group.

### Footnote list in the page layout

The footnote list can also be created as a content element of the theme (**Themes → Content elements**) and added to the page layout. It then shows the footnotes of the page being displayed.

- On a news reader page without footnotes of its own it shows the footnotes of the news item. Add the list after “Article” in the layout, because the news item is only known once it has been rendered.
- If the page or news item contains a visible footnote list of its own, the list in the layout stays empty.
- A footnote list of another page, e.g. included with “Include content element”, also shows the footnotes of the page being displayed.

## Continuous numbering across pages

Enable **Continuous footnote numbering** in the **Footnotes** section of a page (regular page, website root or folder page). This page and all of its subpages form a group:

```
Manual  [x] Continuous footnote numbering
 ├─ Chapter 1   text: A[1] … B[2]         list: 1, 2
 ├─ Chapter 2   text: C[3] … B[2] … D[4]  list: 2, 3, 4
 └─ Chapter 3   text: E[5] … A[1]         list: 1, 5
```

![Setting Continuous footnote numbering in the page settings](docs/images/backend-page-settings.png)

- The pages are numbered in the order of the site structure: parent page before its subpages, siblings by their sorting. No start numbers are needed, moving a page renumbers the group.
- The footnotes belong to the group: **Reuse** offers the footnotes of all pages, and a reused footnote keeps its number on every page.
- The footnote list of a page contains all footnotes used on that page, with back links to every place on every page.
- A subpage with its own setting starts a separate group.
- When a group is switched on or off, the footnotes of the affected pages are copied to their new group. The old records then appear as orphaned in the backend module and can be deleted there.

![Second page of a group: the numbering continues with 4, footnote 2 from the first page keeps its number](docs/images/frontend-across-pages.png)

## Backend: Content → Footnotes

The module shows the footnotes in the site structure:

- Each page lists the footnotes used on it with their number. A footnote that is used on several pages appears under each of them, with “also on: …”.
- Groups with continuous numbering are marked. The mark opens the footnote settings of the page.
- News items are listed by archive. Footnotes no longer in use are marked as “not used” or listed under “Orphaned”.
- The tree can be expanded and collapsed, also all at once with **Expand/collapse all**. The state is remembered in the browser.
- Next to the pencil (edit the footnote text), each footnote has two buttons:
  - **Edit element** opens the content element with the reference, if the footnote is used in exactly one element of the page. The tooltip shows the element type.
  - **Element list** opens the element list of the article, news item or nested element in which the footnote is used.

**Search and filter** in the right column (the filter button on narrow screens):

| Input | Shows |
|---|---|
| `Imprint` | footnotes whose text contains the word, and all footnotes below a page, archive or news item with this title |
| `#3` or `[3]` | footnote number 3 on all pages |
| `#3-7` or `[3 – 7]` | numbers 3 to 7; `#10-` from 10, `#-5` up to 5 |
| `#1 #4-5` | several numbers, one of them has to match |
| `Imprint #2-4` | combined: numbers 2 to 4 below the page “Imprint” |

Every word has to match. **Unused only** shows only footnotes that are not used in any text, also combined with the search.

![Backend module Content → Footnotes](docs/images/backend-module.png)

**Editing** changes the footnote text everywhere it is used. The editor offers the same functions as in the footnote dialog.

![Editing a footnote in the backend module](docs/images/backend-module-edit.png)

**Deleting** a footnote removes its references from all texts. Before that, a version of each changed element is created. A deleted footnote can be restored under **System → Restore**. Then restore the previous version of the element in its version menu to put the reference back.

**Delete orphaned footnotes** removes all footnotes that are no longer used in any text. This cannot be undone.

## Back end element list

The numbers in the preview of the element list are updated without reloading the page when elements are hidden, shown, moved or deleted. A footnote list in the same article or nested element is updated as well. Changed elements are marked with a short line at their bottom edge.

![Element list with footnote numbers and a footnote list in the preview](docs/images/backend-element-list.png)

## Copying and moving

Copying or moving elements, articles, pages or news items takes the footnotes along. Moving an element to another page or news item copies its footnotes there.

## Storage

The text of the element contains only a placeholder:

```html
<span class="footnote-link" data-footnote-alias=":1782395428036">*</span>
```

The footnote text is stored in `tl_footnotes` (`ptable` = `tl_page` or `tl_news`, `pid`, `alias`, `content`). For a group with continuous numbering `pid` is the group's root page.

## Templates

| Template | Output |
| --- | --- |
| `component/_footnote.html.twig` | The reference in the text |
| `content_element/footnote_list.html.twig` | The footnote list |
| `backend/footnote_overview.html.twig` | The tree of the backend module |

## Limitations

- Footnotes are supported in the rich text fields of content elements, not in other tables (e.g. the teaser of a news item).
- If the type of an element is changed, e.g. from “Text” to “Headline”, Contao keeps the old text but no longer displays it. Its footnotes no longer count. The same applies to the data of a former custom element.
- Footnotes in elements that are displayed on another page with “Include content element” are numbered according to their original page.
- A reference always jumps to the footnote list of its own page. Every page with footnotes therefore needs a footnote list, either as a content element or in the page layout.

## Tests

```bash
composer install
vendor/bin/phpunit
```

Further tests that run without Composer and a Contao installation (integration test with a simulated database, signatures of Contao 5.7 and 6.0, template and JavaScript tests) are in `tests/Standalone/`, see the [README](tests/Standalone/README.md) there:

```bash
php tests/Standalone/run-all.php
```

## Reporting issues

Please use [GitHub Issues](https://github.com/klausmedia/contao-footnotes-bundle/issues).

## License

[MIT](LICENSE) © Benny Klaus

The software is provided free of charge and without warranty, see the [license](LICENSE) for details. Back up your files and database before installing or updating.
