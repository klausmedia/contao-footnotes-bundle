# Changelog

## 1.0.3 – 2026-12-08

- Fixed: insert tags such as `{{date::Y}}` in footnotes are replaced in Contao 6 as well.
- Fixed: text pasted into the footnote editor keeps only bold, italic and links. Other formatting (fonts, colours, sizes …) is removed, also when saving.

## 1.0.2 – 2026-12-08

- Changed: use Contao's `StringUtil::restoreBasicEntities()`, so that `[zwsp]`, `[lsqb]` and `[rsqb]` are restored as well.

## 1.0.1 – 2026-12-05

- Fixed: basic entities such as `[nbsp]` are output as non-breaking spaces etc. in the footnote list and the backend module.

## 1.0.0 – 2026-12-04

First public release.
