# Changelog

All notable changes to `laravel-vue-crud-builder` will be documented in this file.

## 1.10.0 - 2026-12-21
* `make:crud --editable` makes every suitable table column editable inline, `--editable=name,price` the listed ones.
  Each column gets the `Editable` editor of its type: a text with `required` and `max:N` from the column, a select with
  the values of a MySQL enum, a number with the decimals and bounds of a decimal and `min: 0` when unsigned, or a toggle
  with `boolean: true`. The primary key, timestamps, `_id` relations, `uuid`, `text`, `json` and date columns stay read
  only. The generated code needs `tranquil-tools/laravel-table-builder` 1.21 or later.
* A table with editable columns gets `authorizeEdit()` and a private `canUpdate()` that each editor uses through
  `can()`, so a row is only editable when the `update` ability of the model's policy allows it. `authorizeEdit()` only
  requires a signed-in user: a class-level `can('update', Product::class)` would call a policy
  `update(User $user, Product $product)` without its model and throw.
* The `editable` config (`false` by default, `true` or `'ask'`) decides the editable columns when `--editable` is not
  passed. `'ask'` prompts for them.
* `crud-table.stub` has a new `{{ authorization }}` placeholder. A stub published before 1.10.0 gets the methods before
  its closing brace.
* `ColumnEditor::code()` returns the editor code of a single column, `ColumnTypeMapper::isDecimalType()` tells whether a
  type is a decimal.
* Requires `tranquil-tools/laravel-vue-table-builder` 1.36 or later, which brings `tranquil-tools/laravel-table-builder`
  1.21.

## 1.9.1 - 2026-12-07
* Describe the form request `make:crud` generates, in the README, `docs/index.md` and `docs/usage.md`, as one that uses
  `UsesForm` with the form class, as `make:form-request` generates since `tranquil-tools/laravel-form-builder` 1.31.0. A
  form-builder before 1.31.0 still generates a request that returns `UserForm::rules()`.

## 1.9.0 - 2026-12-04
* The controller `make:crud` generates uses the package translations for its create and edit titles and its `created`,
  `updated` and `deleted` flash messages (`vue-crud-builder::crud.create_title`, `edit_title`, `created`, `updated` and
  `deleted`), so a Dutch app gets `Product aanmaken` and `Product aangemaakt.` instead of the English strings. Only newly
  generated controllers change: existing controllers, and apps that published `crud-controller.stub`, keep their
  hardcoded English strings until the stub is republished or the lines are replaced by hand.

## 1.8.2 - 2026-12-04
* `ColumnTypeMapper` is the single column type mapping: `make:crud` reads its field kinds and sortable types from it, so
  the type fixes below also apply to `ColumnTypeMapper::formFields()` and `tableColumns()`. New public helpers
  `typeName()`, `fieldKind()`, `isIntegerType()` and `isSortableType()`.
* The package tests run against MySQL or Postgres when `CRUD_BUILDER_TEST_DATABASE_URL` holds a database URL (for
  example `mysql://root:secret@127.0.0.1:3306/crud_builder`), and against in-memory SQLite without it.
* `make:crud` detects the Postgres column types: `int2`, `int4` and `int8` are a `Number` (and a relation `Select` when
  the name ends in `_id`), `bool` a `Toggle`, `numeric`, `float4` and `float8` a `Number`, `bpchar` a `Text` and
  `timestamptz` a `DateTime`, all sortable. Before, these columns got no field and no sorting, and no `_id` column
  became a relation.
* MySQL `int` columns (`integer()`, `unsignedInteger()`) are a sortable `Number`, and a relation `Select` when the name
  ends in `_id`.
* A `tinyint` is only a `Toggle` when it is a boolean (`tinyint(1)`). A `tinyInteger()` column is a `Number`, and a
  `tinyint` `_id` column a relation `Select`.
* SQLite reports `decimal()` as `numeric`: it is a sortable `Number` now.
* `json` and `jsonb` columns are a `Textarea` and `enum` and `uuid` columns a sortable `Text` on every database, as
  SQLite already did. `time` columns get the form builder's `Time` field.
* MySQL `year` columns are a sortable `Number`, as they already were on SQLite and Postgres.
* A nullable `_id` relation `Select` is generated without `->nullable()`, which form fields do not have: the generated
  form threw a `BadMethodCallException` when it was built. It gets no `->required()`, like every other nullable field.
* The `// TODO: add ... options` comment of a relation `Select` without a related model is written after the field's
  closing comma. Inside `->options([] // TODO ...)` it swallowed the closing parenthesis, so the generated form did not
  parse.

## 1.8.1 - 2026-11-07
* The delete dialog of the edit form stays open while the delete request runs: Esc and a click on the overlay no
  longer close it halfway, in `Crud/Form.vue` and in `form-page.stub`.

## 1.8.0 - 2026-11-07
* The delete button of the edit form, in the shared `Crud/Form.vue` and in the `form-page.stub` that `make:crud`
  generates from, no longer asks through `window.confirm()`. It is an icon button with the Lucide `Trash2` icon, its
  label as `aria-label` and tooltip, and asks through the handler registered with `registerConfirmHandler()` of
  laravel-vue-table-builder, so it uses the app's own dialog like the table actions. Without a handler it opens its
  own dialog built on the `Dialog` components of laravel-vue-form-builder. Republish `Crud/Form.vue` or regenerate a
  per-resource `Form.vue` to pick it up.
* New `cancel` translation, in English and Dutch, for the cancel button of that dialog.
* Requires `tranquil-tools/laravel-vue-table-builder` 1.17, the version with `registerConfirmHandler()`.
* The `docs/` folder ships with the package, so `vendor/tranquil-tools/laravel-vue-crud-builder/docs` holds the same
  pages as the repository.

## 1.7.1 - 2026-10-27
* The introduction page explains who the package is for, how it combines the FormBuilder and TableBuilder, a quick
  start from install to a working resource route, and when to use `make:form` or `make:table` instead.

## 1.7.0 - 2026-10-13
* The Vite and `tsconfig.json` patching moved to laravel-vue-form-builder, so other packages share it:
  `crud-builder:install` now uses its `InstallsFrontendAliases` trait, and the install command, `make:crud` and the
  service provider take `DetectsPagesDirectory` from there. The output and the files written are unchanged.
* `TranquilTools\CrudBuilder\Installer\ViteConfigPatcher`, `TranquilTools\CrudBuilder\Installer\TsConfigPatcher` and
  `TranquilTools\CrudBuilder\Concerns\DetectsPagesDirectory` are deprecated: they are aliases of the same names under
  `TranquilTools\VueFormBuilder\Support\Installer` and are removed in the next minor. Use the new names. The aliases
  resolve through PSR-4 only, so an app that dumps with `--classmap-authoritative` cannot load the old names.
* Requires laravel-vue-form-builder 1.10 or newer.

## 1.6.0 - 2026-10-12
* Require laravel-vue-form-builder 1.9 and laravel-vue-table-builder 1.8. A crud-builder install now pulls in the
  table builder's row key (`rowKey`, the model's key name by default, so uuid-keyed models get working selection, bulk
  actions and reordering), a selection held by row key that survives paging and clears when a filter or the search
  changes, and the posted table state for tables built on a Spatie query builder, together with the form builder 1.9
  changes: Day.js date format tokens, form columns from the schema and the `@form-builder/types/...` imports.

## 1.5.0 - 2026-10-12
* Require laravel-vue-form-builder 1.8 and laravel-vue-table-builder 1.7. A crud-builder install now pulls in the
  table builder's "Select all N results" that runs a bulk action over every filtered row instead of the current page,
  the confirmation of bulk actions in the Vue component, chunking that no longer skips rows of a sorted table, and
  `withoutColumnToggle()` to hide the "Columns" menu, together with the form builder 1.8 changes.

## 1.4.0 - 2026-10-11
* Require laravel-vue-form-builder 1.7 and laravel-vue-table-builder 1.6. A crud-builder install now pulls in the
  table builder's totals row, CSV export, download row actions, date filter timezones, overlap mode and presets,
  tie-safe reordering and expiring signed routes with authorization hooks, and the form builder's new field types.
* Both builders import their icons from `@lucide/vue`, so `crud-builder:install` no longer aliases `lucide-vue-next` to
  `@lucide/vue` in Vite. It warns when `@lucide/vue` is missing from `package.json`. An alias added by 1.3 is harmless
  and stays untouched; the installer still only adds what is missing.
* The package config defaults `pages` to `'ask'` instead of reading `env('CRUD_BUILDER_PAGES')`, which Larastan flags
  outside the application's config directory.

### Upgrade notes
* Apps that only have `lucide-vue-next` need `npm install @lucide/vue`.
* `CRUD_BUILDER_PAGES` is only read when your published `config/vue-crud-builder.php` reads it. Published configs keep
  their `env()` call; without a published config, set `pages` in a published copy.

## 1.3.1 - 2026-10-11
* Require laravel-vue-form-builder 1.6 and laravel-vue-table-builder 1.5, so a crud-builder install pulls in the
  row actions, empty states, reorder persistence, date filters and configurable query keys of the table builder, and
  the timezone-aware date fields, per-use form overrides, translatable built-in texts, file previews, sections and
  method spoofing for uploads of the form builder.

## 1.3.0 - 2026-10-11

Makes `crud-builder:install` safe on Laravel's current Vue starter kit (Inertia 3, `vite-plus`, `@lucide/vue`).

* Stop rewriting the Inertia entry file. The installer no longer injects a `resolve` with `as any` and
  `page.default.layout ??= AppLayout`, which overrode the starter kit's `layout` callback and put the app layout on the
  welcome page. It now only reports whether a layout setup exists.
* Resolve the Vite aliases with `fileURLToPath(new URL(…, import.meta.url))` from `node:url` instead of
  `path.resolve(__dirname, …)`, which ES module configs do not define. Existing `__dirname` aliases get a warning.
* Add the builder `types` and `composables` paths to `tsconfig.json`, so `vue-tsc` passes on generated and published
  pages. Comments in the file are preserved.
* Alias `lucide-vue-next` to `@lucide/vue` in Vite when the app only has `@lucide/vue`.
* Running the installer twice changes nothing; it only adds what is missing.

### Upgrade notes
* Projects installed with an earlier version keep their `path.resolve(__dirname, …)` aliases. Switch them to the
  `fileURLToPath` form shown in the installation docs if your Vite config runs as an ES module.

## 1.2.0 - 2026-08-14

Released together with form-builder 1.2.0 and table-builder 1.2.0. **Read the form-builder upgrade
note:** WYSIWYG editors are now opt-in, so a project using `->editor('quill')` registers the adapter
in its app entrypoint or gets a textarea.

* Require form-builder and table-builder at `^1.2`. The 1.1 line of form-builder still carries the
  PHP that has since moved to `tranquil-tools/laravel-form-builder`, and its `make:form-request`
  command is broken on Laravel 13.24 and later, so `crud:make` fails against it.
* Add a `package.json` declaring `@inertiajs/vue3` as this package's only direct frontend peer.
* `export-ignore` the manifest, lockfile and CI config, keeping dist installs to `resources/`, `src/`,
  `config/`, `lang/` and `stubs/`.

## 1.1.0 - 2026-07-31
* `crud-builder:install` now patches the Vite aliases, adds this package's own `@source`, and register the missing `crud-builder-stubs` publish tag.
* Fix generated output: per-resource `Form.vue` supports the delete button, model-less `Table` classes type-check and no longer call `->paginate()`, and pages land in `js/Pages` when that is the project's convention
* Rewrite the installation and customizing docs to match what the code actually does.
* Fix `composer analyse` and add Pest testsuite

### Upgrade notes
* Republish your stubs if you published them (`--tag=crud-builder-stubs --force`); old copies silently miss the fixes above.
* Projects on `resources/js/Pages` get newly generated pages there instead of in `resources/js/pages`. Move the old ones so the two do not diverge.

## 1.0.3 - 2026-06-15
* Cleanup & translations

## 1.0.2 - 2026-06-15
* Add support for an optional delete button on the edit form which is prompted during scaffolding, skippable with `--destroy`

## 1.0.1 - 2026-06-15
* Generated `Table` classes use return type `Illuminate\Database\Eloquent\Builder` for the `for()` method by default
* Action-required messages in `crud:make` output now use `WARN` instead of `INFO` for better visibility

## 1.0.0 - 2026-05-26
* Initial release
