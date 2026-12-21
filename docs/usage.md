# Scaffolding a CRUD Resource

```bash
php artisan make:crud User
```

You will be prompted for the model class, pre-filled with a guess based on the resource name (e.g. `App\Models\User`).
Press Enter to accept, or clear the field to skip schema detection and generate empty Form/Table stubs.

Pass `--model` to skip the prompt entirely:

```bash
php artisan make:crud User --model=App\\Domain\\Auth\\Models\\User
```

The command prompts up to four times: for the model class, for the [Vue page style](vue-pages.md) (only when the
`pages` config is `ask`), for the delete button and for the [editable columns](#editable-columns) (only when the
`editable` config is `ask`). `--model`, `--shared` / `--pages`, `--destroy` and `--editable` each skip the matching
prompt, so passing them makes the command fully non-interactive. When a model is given, its detected
columns are printed before generation starts.

## What gets generated

| File                                      | Description                                  |
|-------------------------------------------|----------------------------------------------|
| `app/Http/Controllers/UserController.php` | Explicit controller with all CRUD methods    |
| `app/Forms/UserForm.php`                  | Form class with schema-detected fields       |
| `app/Tables/UserTable.php`                | Table class with schema-detected columns     |
| `app/Http/Requests/UserRequest.php`       | FormRequest using `UsesForm` with `UserForm` |
| `resources/js/pages/Users/Index.vue`      | Inertia index page                           |
| `resources/js/pages/Users/Show.vue`       | Inertia detail page                          |
| `resources/js/pages/Users/Form.vue`       | Inertia create/edit page                     |

With laravel-form-builder before 1.31.0 the request returns `UserForm::rules()` instead of using `UsesForm`.

The three Vue pages are only generated for the per-resource page style. With the shared style the published
`Crud/*.vue` pages are reused instead - see [Vue Pages](vue-pages.md). The `pages` segment follows your project's
convention and becomes `Pages` on projects that use `resources/js/Pages/`.

Then register the route:

```php
Route::resource('users', \App\Http\Controllers\UserController::class);
```

## The generated controller

The controller extends Laravel's `Controller` and includes all CRUD methods explicitly, using model route binding and
the generated form, table, and request classes:

```php
class UserController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Users/Index', [
            'table' => UserTable::build()->rowLink(fn ($row) => route('users.show', $row)),
            'title' => 'Users',
            'createRoute' => route('users.create'),
        ]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        User::create($request->validated());

        return redirect()
            ->route('users.index')
            ->with('success', __('vue-crud-builder::crud.created', ['name' => 'User']));
    }

    // show, create, edit, update, destroy …
}
```

All methods are written out explicitly - customise the controller directly.

The create and edit titles and the `created`, `updated` and `deleted` flash messages use the package translations
(`vue-crud-builder::crud.create_title`, `edit_title`, `created`, `updated` and `deleted`), so they follow the app locale.
English and Dutch ship with the package, see [Installation](installation.md) to publish them and change the wording or
add a locale. The index and show titles are the resource name (`Users`, `User`) and are not translated.

Controllers generated before 1.9.0, and controllers generated from a published `crud-controller.stub`, keep their
hardcoded English strings. Republish the stub or replace the strings by hand to get the translated ones.

## Available options

| Option              | Description                                                 |
|---------------------|-------------------------------------------------------------|
| `--model=FQCN`, `-m` | Model FQCN - skips the interactive prompt                   |
| `--shared`          | Use the shared `Crud/*.vue` pages                           |
| `--pages`           | Generate per-resource Vue pages                             |
| `--destroy`         | Include a delete button on the edit form (skips the prompt) |
| `--editable[=a,b]`  | Make table columns editable inline: every suitable column, or the listed ones (skips the prompt) |
| `--force`, `-f`     | Overwrite existing files                                    |

`--shared` wins over `--pages` when both are passed, and both win over the `pages` config value. `--editable` wins
over the `editable` config value.

## Delete button

`make:crud` prompts whether to add a delete button to the edit form. When confirmed, the generated `edit()` method
includes a `destroyRoute` prop that `Form.vue` uses to render the button: a `Trash2` icon button that asks for
confirmation in a dialog before it deletes. See [Vue pages](vue-pages.md#delete-button-on-the-edit-form).

Pass `--destroy` to skip the prompt and always include it:

```bash
php artisan make:crud Product --destroy
```

The generated `edit()` method will contain:

```php
return Inertia::render('Products/Form', [
    'form' => $form,
    'title' => __('vue-crud-builder::crud.edit_title', ['name' => 'Product']),
    'destroyRoute' => route('products.destroy', $product),
]);
```

## Editable columns

`make:crud` can give the generated table inline editing, so a user changes a cell in the list without opening the edit
form. See Inline Editing in the [TableBuilder docs](https://docs.comfycoders.nl/laravel-vue-table-builder) for the
editors and how a change is stored. The generated code needs `tranquil-tools/laravel-table-builder` 1.21 or later.

```bash
php artisan make:crud Product --model=App\\Models\\Product --editable
php artisan make:crud Product --model=App\\Models\\Product --editable=name,price,is_active
```

A bare `--editable` makes every suitable column editable, `--editable=name,price` only the listed ones. A listed column
that cannot be edited inline gets a warning and stays read only. Without the option, the `editable` config decides:
`false` (default) generates no editors, `true` every suitable one, and `'ask'` shows a prompt to pick the columns.

Each column gets the editor of its type, with the limits of the column as rules, see
[Auto Schema Detection](auto-schema.md#inline-editors):

```php
$table
    ->column('name', 'Name', sortable: true, editable: Editable::text()->rules([
        'required',
        'max:255',
    ])->can($this->canUpdate(...)))
    ->column('price', 'Price', sortable: true, editable: Editable::number(decimals: 2, min: -999999.99, max: 999999.99)->rules([
        'required',
    ])->can($this->canUpdate(...)))
    ->column('is_active', 'Is Active', sortable: true, boolean: true, editable: Editable::toggle()->can($this->canUpdate(...)));
```

With at least one editable column, the table class also gets its authorization:

```php
public function authorizeEdit(Request $request, string $column): bool
{
    return ! is_null($request->user());
}

private function canUpdate(Product $product): bool
{
    return (bool) auth()->user()?->can('update', $product);
}
```

`authorizeEdit()` lets a signed-in user reach the edit endpoint, and `can($this->canUpdate(...))` checks the `update`
ability of the model's policy per row. `authorizeEdit()` does not check `update` itself: it gets no row, and
`can('update', Product::class)` calls a policy `update(User $user, Product $product)` without its model and throws. A row the user may not update shows its
cells read only and the endpoint answers `403` for it. Without a policy or gate for `update`, no cell is editable.
Change `canUpdate()` or `authorizeEdit()` when your app decides this differently, for example per column.
