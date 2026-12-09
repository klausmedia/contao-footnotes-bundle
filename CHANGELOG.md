# Changelog

## 1.1.0 – 2026-12-09

- Added: footnotes in all rich text fields of content elements, also of other extensions and of Rocksolid Custom Elements, including the fields inside a field of the type `list` (`'inputType' => 'list'`). A field can be excluded with `'eval' => ['footnotes' => false]`.
- Added: the backend module searches page, archive and news titles and footnote numbers (`#3`, `[3]`, ranges such as `#3-7`), and has the filter “Unused only”.
- Added: “Expand/collapse all” in the backend module.
- Added: a button in the backend module opens the content element with the reference directly, if the footnote is used in exactly one element of the page. The tooltip shows the element type.
- Changed: the buttons of a footnote in the backend module are ordered: edit footnote, edit element, element list, delete, details.
- Changed: the mark of a group with continuous numbering opens the footnote settings of the page.
- Fixed: colours in the backend module are readable in the dark mode.

## 1.0.3 – 2026-12-08

- Fixed: insert tags such as `{{date::Y}}` in footnotes are replaced in Contao 6 as well.
- Fixed: text pasted into the footnote editor keeps only bold, italic and links. Other formatting (fonts, colours, sizes …) is removed, also when saving.

## 1.0.2 – 2026-12-08

- Changed: use Contao's `StringUtil::restoreBasicEntities()`, so that `[zwsp]`, `[lsqb]` and `[rsqb]` are restored as well.

## 1.0.1 – 2026-12-05

- Fixed: basic entities such as `[nbsp]` are output as non-breaking spaces etc. in the footnote list and the backend module.

## 1.0.0 – 2026-12-04

First public release.
