# Standalone tests

These tests run without Composer and without a Contao installation. Vendor classes are replaced by minimal stand-ins and the database by an in-memory simulation. They complement the PHPUnit tests in `tests/Footnote/`.

```bash
php tests/Standalone/run-all.php
```

| Test | What it checks |
|---|---|
| `run-unit-tests.php` | The PHPUnit tests in `tests/Footnote/`, run without PHPUnit |
| `signature-test.php` | Loads the classes that extend framework classes against the signatures of Contao 5.7 and 6.0 |
| `integration-test.php` | Numbering across page groups, the footnote list with back links, the list in the page layout, maintenance (usage, orphans, placeholders), cache tags, preview mode, the tree of the backend module and its links |
| `twig-test.php` | Renders `contao/templates/backend/footnote_overview.html.twig` with real Twig and the data of the integration test |
| `js/plugin-test.mjs` | Editor plugin (dialog, numbering, toolbar button, footnotes not editable) with a mocked TinyMCE and HugeRTE |
| `js/backend-test.mjs` | Adding the plugin to the editors of the configured fields, live update of the numbers in the backend element list, including the line at the bottom of the element |
| `js/overview-test.mjs` | Expanding, collapsing and filtering in the backend module (jsdom) |

## Requirements

- **PHP 8.2+** with `ext-mbstring`. If it is missing, set `FN_POLYFILL_MBSTRING` to a copy of [symfony/polyfill-mbstring](https://github.com/symfony/polyfill-mbstring).
- **Twig** for `twig-test.php`: taken from `vendor/twig/twig` after `composer install`, or from the directory in `FN_TWIG_SRC` (the `src` directory of [twig/twig](https://github.com/twigphp/Twig)). Without Twig the test is skipped.
- **Node.js** for the JS tests. `overview-test.mjs` also needs jsdom:

  ```bash
  cd tests/Standalone/js && npm install
  ```

Example without Composer (Bash):

```bash
FN_POLYFILL_MBSTRING=/path/to/polyfill-mbstring FN_TWIG_SRC=/path/to/Twig/src php tests/Standalone/run-all.php
```

The tests write temporary files (`klausmedia-footnotes-*`) to the system's temp directory, never to the bundle.

## Parent class signatures

`stubs/<version>/` contains the method signatures (no logic) of the framework classes the bundle extends, for Contao 5.7 and 6.0:

- `controllers.php`: Symfony and Contao `AbstractController`, `AbstractFragmentController`, `AbstractContentElementController` (parents of the footnote list)
- `data-container.php`: `System`, `Controller`, `Backend`, `DataContainer`, `DC_Table` (parents of the backend module)

PHP checks method declarations when a class is loaded. An incompatible override or a method with the same name as a parent method therefore fails in `signature-test.php` the same way as on the server. The integration test uses the 5.7 controller signatures.

To add a Contao version, download the source files of that version (for Symfony the `AbstractController` of a supported version) and generate the stubs, parent classes first:

```bash
php tests/Standalone/gen-upstream-stubs.php tests/Standalone/stubs/6.1/controllers.php \
    symfony/AbstractController.php contao/src/Controller/AbstractController.php \
    contao/src/Controller/AbstractFragmentController.php contao/src/Controller/ContentElement/AbstractContentElementController.php

php tests/Standalone/gen-upstream-stubs.php tests/Standalone/stubs/6.1/data-container.php \
    contao/contao/library/Contao/System.php contao/contao/library/Contao/Controller.php \
    contao/contao/classes/Backend.php contao/contao/classes/DataContainer.php contao/contao/drivers/DC_Table.php
```

The paths refer to `symfony/framework-bundle/Controller/` and `contao/core-bundle/`. Methods whose signature spans several lines are not included.
