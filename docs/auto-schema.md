# Auto Schema Detection

When you run `make:crud` with a model, the generated `UserForm` and `UserTable` are pre-populated with fields and
columns from the database schema. The detected columns are printed before generation starts.

Without a model - or when the class does not exist, or the schema cannot be read - an empty `Form` and a `Table` with a
single `id` column are generated instead, and the command warns about it.

## Column type mapping

Rules are applied top to bottom; the first match wins:

| Column                                                                    | Form field | Table column |
|---------------------------------------------------------------------------|------------|--------------|
| name ends with `_id` on an integer type                                   | `Select`   | sortable     |
| name contains `email`                                                     | `Email`    | sortable     |
| name contains `password`                                                  | `Password` | see below    |
| name contains `color` or `colour`                                         | `Color`    | sortable     |
| `boolean`, `bool`, `tinyint(1)` / name starts with `is_` or `has_`        | `Toggle`   | sortable     |
| `text`, `tinytext`, `mediumtext`, `longtext`, `json`, `jsonb`             | `Textarea` | not sortable |
| `integer`, `int`, `bigint`, `smallint`, `mediumint`, `tinyint`            | `Number`   | sortable     |
| `int2`, `int4`, `int8`                                                    | `Number`   | sortable     |
| `decimal`, `numeric`, `float`, `double`, `float4`, `float8`, `year`       | `Number`   | sortable     |
| `date`                                                                    | `Date`     | sortable     |
| `datetime`, `timestamp`, `timestamptz`                                    | `DateTime` | sortable     |
| `time`, `timetz`                                                          | `Time`     | not sortable |
| `varchar`, `char`, `string`, `bpchar`, `enum`, `uuid`                     | `Text`     | sortable     |
| any other type                                                            | skipped    | not sortable |

The types are the `type_name` values `Schema::getColumns()` reports, and those differ per database: Postgres reports
`int4`, `int8`, `bool`, `numeric`, `float8`, `bpchar` and `timestamptz`, SQLite reports a `decimal()` column as
`numeric`, and MySQL reports `integer()` as `int`. The list covers all three, so the same migration gives the same Form
and Table on SQLite, MySQL and Postgres. The exception is a column a database stores as another type: Postgres stores
`tinyText()` as `varchar`, so it is a `Text` there instead of a `Textarea`.

A `tinyint` is only a `Toggle` when it is a boolean: MySQL and SQLite report a `boolean()` column with the full type
`tinyint(1)`. Any other `tinyint`, such as a `tinyInteger('priority')`, is a `Number`, and a `tinyint` column ending in
`_id` is a relation `Select`.

Types not in this list (for example `binary` or `blob`) get no form field at all - the column is skipped
and you add the field by hand. They are still added as a non-sortable table column.

Nullable columns are generated as-is; non-nullable columns get `->required()`. Labels are the headline form of the
column name (`published_at` becomes `Published At`).

## Relation selects

A column ending in `_id` on an integer type becomes a `Select` instead of a `Number`. The related model is resolved
through the `namespaces.models` config (`user_id` → `App\Models\User`) and, when that class exists, the options are
filled from it:

```php
Select::make('user_id')
    ->label('User')
    ->options(\App\Models\User::query()->pluck('name', 'id')->toArray())
    ->required(),
```

The label column is the first of `name`, `title`, `label`, `email`, `username`, `slug` present on the related table,
falling back to `id`. When the related model class does not exist, the field gets an empty options array and a
`// TODO` comment after it:

```php
Select::make('team_id')
    ->label('Team')
    ->options([])
    ->required(), // TODO: add Team options
```

Nullable foreign keys get no `->required()`, like every other nullable column.

## Using the mapping at runtime

`make:crud` reads the type and name rules above from `TranquilTools\CrudBuilder\Schema\ColumnTypeMapper`. The same
class builds the fields and columns of a model at runtime:

```php
use TranquilTools\CrudBuilder\Schema\ColumnTypeMapper;

$fields = ColumnTypeMapper::formFields(User::class, exclude: ['id', 'password']);
$columns = ColumnTypeMapper::tableColumns(User::class, exclude: ['password']);
```

`formFields()` returns field objects and `tableColumns()` returns `key`, `label` and `sortable` per column. Unlike
`make:crud`, `formFields()` makes no relation `Select` (an integer `_id` column is a `Number`) and never makes a `Toggle`
required. `ColumnTypeMapper::fieldKind($name, ColumnTypeMapper::typeName($column))` gives the field kind of a single
column of `Schema::getColumns()` (`'Text'`, `'Number'`, or `null` when it is skipped). `typeName()` turns a
`tinyint(1)` into `boolean`.

## Inline editors

With [`--editable`](usage.md#editable-columns), `make:crud` gives each chosen table column the editor of its type:

| Column                                                        | Editor                                              | Rules                                        |
|---------------------------------------------------------------|-----------------------------------------------------|----------------------------------------------|
| `varchar`, `char`, `bpchar`, name contains `email` or `color` | `Editable::text()`                                  | `required` unless nullable, `max:N` from the length, `email` for an email column |
| MySQL `enum('a','b')`                                         | `Editable::select([...])` with the enum values      | `required` unless nullable                   |
| integer types, `year`                                         | `Editable::number()`, `min: 0` when unsigned        | `required` unless nullable                   |
| `decimal`, `numeric`, `float`, `double`                       | `Editable::number(decimals: N, min: …, max: …)`     | `required` unless nullable                   |
| `boolean`, `tinyint(1)`, `is_*`, `has_*`                      | `Editable::toggle()`, and the column gets `boolean: true` | -                                     |

A decimal reads its decimals and bounds from the precision and scale, so `decimal(8,2)` becomes
`decimals: 2, min: -999999.99, max: 999999.99`, and `min: 0` when it is unsigned. Without a known scale, such as a
`float` or a SQLite `numeric`, it gets `decimals: 2` and no bounds. A `varchar` without a reported length, as on SQLite,
gets no `max` rule. An enum is only a select where the database reports its values (MySQL): elsewhere it is a text
editor.

These columns stay read only, also when they are listed: the primary key and auto-increment columns,
`id`, `password`, `remember_token`, `email_verified_at`, `created_at`, `updated_at`, `deleted_at`, integer `_id`
relation columns, `uuid` columns, and every type without an editor (`text`, `json`, dates, times).

`TranquilTools\CrudBuilder\Schema\ColumnEditor::code($column)` returns the editor code of a single column of
`Schema::getColumns()`, or `null` when it gets no editor.

## Global search

If the table has any of `name`, `title`, `email`, `username`, `slug`, the generated `Table` enables global search on
exactly those columns:

```php
$table
    ->withGlobalSearch(columns: ['name', 'email'])
    ->column('id', 'ID', sortable: true)
    // …
    ->paginate(25);
```

## Excluded columns

Excluded from generated forms:

`id, password, remember_token, email_verified_at, created_at, updated_at, deleted_at`

Excluded from generated tables - by exact column name, not by a name match, so a column such as `password_hint` is
still added as a table column:

`password, remember_token`
