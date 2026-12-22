# Configuration

Publish the config file:

```bash
php artisan vendor:publish --tag=crud-builder-config
```

## `config/vue-crud-builder.php`

```php
return [
    // 'per-resource' - generate Index.vue + Show.vue + Form.vue per resource
    // 'shared'       - use the published Crud/ pages
    // 'ask'          - prompt during make:crud (default)
    'pages' => 'ask',

    // false  - no editable table columns unless --editable is passed (default)
    // true   - make every suitable table column editable inline
    // 'ask'  - prompt for the editable columns during make:crud
    'editable' => false,

    // Namespaces used during code generation.
    'namespaces' => [
        'models' => 'App\\Models',
        'forms' => 'App\\Forms',
        'tables' => 'App\\Tables',
        'requests' => 'App\\Http\\Requests',
    ],
];
```

Change `pages` in the published file to pick a style for good. To choose it per environment, read an environment
variable of your own there, for example `'pages' => env('CRUD_BUILDER_PAGES', 'ask')`; the package default no longer
does, because Larastan flags `env()` outside the application's config directory.

`editable` picks the inline editable table columns when `make:crud` runs without `--editable`, see
[Editable columns](usage.md#editable-columns). A config file published before 1.10.0 has no `editable` key and behaves
as `false`.

`crud-builder:install` publishes this file for you; the command above is only needed when you skipped the installer or
deleted the file.

## Namespaces

The `namespaces` values are used when generating code and when resolving related classes by convention:

| Key        | Used for                                                                                    |
|------------|---------------------------------------------------------------------------------------------|
| `models`   | The model fallback when the prompt is left empty, and the model behind a relation `Select`   |
| `forms`    | Namespace and path of the generated `…Form` class                                            |
| `tables`   | Namespace and path of the generated `…Table` class                                           |
| `requests` | The `…Request` namespace imported by the generated controller                                 |

The path of a generated Form or Table class is derived from its namespace relative to the application namespace, so
`App\Domain\Forms` writes to `app/Domain/Forms/`.

The FormRequest itself is created by the FormBuilder's `make:form-request` command, which decides its own location -
change `requests` only when that command writes somewhere else too, otherwise the generated controller imports a class
that does not exist.

The interactive model prompt is always pre-filled with `<AppNamespace>Models\<Resource>` and ignores `namespaces.models`;
pass `--model` when your models live elsewhere.
