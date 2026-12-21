<?php

declare(strict_types=1);

namespace TranquilTools\CrudBuilder\Commands;

use Illuminate\Console\GeneratorCommand;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Console\Input\InputOption;
use TranquilTools\CrudBuilder\Schema\ColumnEditor;
use TranquilTools\CrudBuilder\Schema\ColumnTypeMapper;
use TranquilTools\VueFormBuilder\Support\Installer\DetectsPagesDirectory;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

class CrudMakeCommand extends GeneratorCommand
{
    use DetectsPagesDirectory;

    private const NON_EDITABLE_COLUMNS = [
        'id',
        'password',
        'remember_token',
        'email_verified_at',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $name = 'make:crud';

    protected $type = 'Controller';

    protected $description = 'Create a new CRUD resource with controller, form, table, and request classes';

    private string $modelFqn = '';

    private string $pageStyle = '';

    private bool $withDestroy = false;

    /**
     * @var array<int, string>
     */
    private array $editableColumns = [];

    public function handle(): ?bool
    {
        $this->modelFqn = $this->resolveModelFqn();
        $this->showDetectedColumns();
        $this->pageStyle = $this->resolvePageStyle();
        $this->withDestroy = $this->resolveWithDestroy();
        $this->editableColumns = $this->resolveEditableColumns();

        if (parent::handle() === false && ! $this->option('force')) {
            $this->fail('Could not create the controller - nothing else was generated.');
        }

        $this->generateFormClass();
        $this->generateTableClass();
        $this->generateFormRequest();
        $this->generateVuePages();
        $this->printRouteSnippet();

        return null;
    }

    protected function buildClass($name): string
    {
        $stub = parent::buildClass($name);

        $resource = $this->resourceName();
        $routePrefix = Str::kebab(Str::plural($resource));
        $modelParam = Str::camel(Str::singular($resource));

        $modelsNs = config('vue-crud-builder.namespaces.models', 'App\\Models');
        $formsNs = config('vue-crud-builder.namespaces.forms', 'App\\Forms');
        $tablesNs = config('vue-crud-builder.namespaces.tables', 'App\\Tables');
        $requestsNs = config('vue-crud-builder.namespaces.requests', 'App\\Http\\Requests');

        $modelFqn = $this->modelFqn ?: $modelsNs.'\\'.$resource;
        $formFqn = $formsNs.'\\'.$resource.'Form';
        $tableFqn = $tablesNs.'\\'.$resource.'Table';
        $requestFqn = $requestsNs.'\\'.$resource.'Request';

        $imports = $this->formatImports([
            $formFqn,
            $modelFqn,
            $requestFqn,
            $tableFqn,
            'Illuminate\\Http\\RedirectResponse',
            'Illuminate\\Routing\\Controller',
            'Inertia\\Inertia',
            'Inertia\\Response',
        ]);

        $destroyRoute = $this->withDestroy
            ? "\n            'destroyRoute' => route('{$routePrefix}.destroy', \${$modelParam}),"
            : '';

        return str_replace(
            [
                '{{ imports }}',
                '{{ modelClass }}',
                '{{ modelParam }}',
                '{{ formClass }}',
                '{{ tableClass }}',
                '{{ requestClass }}',
                '{{ routePrefix }}',
                '{{ indexPage }}',
                '{{ showPage }}',
                '{{ formPage }}',
                '{{ title }}',
                '{{ singularTitle }}',
                '{{ destroyRoute }}',
            ],
            [
                $imports,
                class_basename($modelFqn),
                $modelParam,
                class_basename($formFqn),
                class_basename($tableFqn),
                class_basename($requestFqn),
                $routePrefix,
                $this->pagePathFor('Index'),
                $this->pagePathFor('Show'),
                $this->pagePathFor('Form'),
                Str::headline(Str::plural($resource)),
                Str::headline($resource),
                $destroyRoute,
            ],
            $stub,
        );
    }

    protected function pagePathFor(string $page): string
    {
        if ($this->pageStyle === 'shared') {
            return "Crud/{$page}";
        }

        return Str::studly(Str::plural($this->resourceName()))."/{$page}";
    }

    protected function resolveModelFqn(): string
    {
        if ($model = $this->option('model')) {
            return $model;
        }

        $default = $this->laravel->getNamespace().'Models\\'.$this->resourceName();

        return text(
            label: 'Model class',
            default: $default,
            hint: 'Clear to skip schema detection and generate empty Form/Table.',
        );
    }

    protected function showDetectedColumns(): void
    {
        if (! $this->modelFqn || ! class_exists($this->modelFqn)) {
            if ($this->modelFqn) {
                $this->components->warn("Model [{$this->modelFqn}] not found - generating empty Form/Table.");
            }

            return;
        }

        try {
            $exclude = ['id', 'password', 'remember_token', 'email_verified_at', 'created_at', 'updated_at', 'deleted_at'];
            $table = (new $this->modelFqn)->getTable();
            $columns = collect(Schema::getColumns($table))
                ->reject(fn ($col) => in_array($col['name'], $exclude, true))
                ->map(fn ($col) => $col['name'].' ('.$col['type_name'].($col['nullable'] ? ', nullable' : '').')')
                ->values()
                ->all();

            if (empty($columns)) {
                $this->components->warn("No columns detected on [{$table}].");

                return;
            }

            $this->components->info('Detected '.count($columns).' column(s) on ['.$table.']:');
            foreach ($columns as $col) {
                $this->line("    - {$col}");
            }
        } catch (\Exception $e) {
            $this->components->warn("Could not read schema for [{$this->modelFqn}]: {$e->getMessage()}");
        }
    }

    protected function getNameInput(): string
    {
        return $this->resourceName().'Controller';
    }

    protected function resourceName(): string
    {
        return Str::studly(Str::replaceLast('Controller', '', trim($this->argument('name'))));
    }

    protected function generateFormClass(): void
    {
        $resource = $this->resourceName();
        $namespace = config('vue-crud-builder.namespaces.forms', 'App\\Forms');
        $className = $resource.'Form';
        $path = $this->classToPath($namespace.'\\'.$className);

        if (file_exists($path) && ! $this->option('force')) {
            $this->components->warn("Form class already exists: [{$path}]");

            return;
        }

        [$imports, $fields] = $this->buildFormContent();

        $stub = file_get_contents($this->resolveStubPath('crud-form.stub'));
        $content = str_replace(
            ['{{ namespace }}', '{{ class }}', '{{ imports }}', '{{ fields }}'],
            [$namespace, $className, $imports, $fields],
            $stub,
        );

        $this->ensureDirectory(dirname($path));
        file_put_contents($path, $content);
        $this->components->info("Form class [{$path}] created successfully.");
    }

    protected function generateTableClass(): void
    {
        $resource = $this->resourceName();
        $namespace = config('vue-crud-builder.namespaces.tables', 'App\\Tables');
        $className = $resource.'Table';
        $path = $this->classToPath($namespace.'\\'.$className);

        if (file_exists($path) && ! $this->option('force')) {
            $this->components->warn("Table class already exists: [{$path}]");

            return;
        }

        [$imports, $forType, $forReturn, $columns, $pagination, $authorization] = $this->buildTableContent();

        $stub = file_get_contents($this->resolveStubPath('crud-table.stub'));

        if (! str_contains($stub, '{{ authorization }}')) {
            $stub = preg_replace('/\n}\s*$/', "{{ authorization }}\n}\n", $stub);
        }

        $content = str_replace(
            [
                '{{ namespace }}',
                '{{ class }}',
                '{{ imports }}',
                '{{ forType }}',
                '{{ forReturn }}',
                '{{ columns }}',
                '{{ pagination }}',
                '{{ authorization }}',
            ],
            [
                $namespace,
                $className,
                $imports,
                $forType,
                $forReturn,
                $columns,
                $pagination,
                $authorization,
            ],
            $stub,
        );

        $this->ensureDirectory(dirname($path));
        file_put_contents($path, $content);
        $this->components->info("Table class [{$path}] created successfully.");
    }

    protected function generateFormRequest(): void
    {
        $resource = $this->resourceName();

        $this->call('make:form-request', [
            'name' => $resource.'Request',
            '--form' => $resource.'Form',
        ]);
    }

    protected function buildFormContent(): array
    {
        $baseImports = [
            'TranquilTools\\FormBuilder\\AbstractForm',
            'TranquilTools\\FormBuilder\\Fields\\Submit',
            'TranquilTools\\FormBuilder\\FormConfig',
        ];

        if (! $this->modelFqn || ! class_exists($this->modelFqn)) {
            return [$this->formatImports($baseImports), ''];
        }

        try {
            return $this->schemaToFormContent($this->modelFqn, $baseImports);
        } catch (\Exception $e) {
            $this->components->warn("Schema detection failed ({$e->getMessage()}). Generating empty Form.");

            return [$this->formatImports($baseImports), ''];
        }
    }

    protected function schemaToFormContent(string $modelClass, array $baseImports): array
    {
        $exclude = ['id', 'password', 'remember_token', 'email_verified_at', 'created_at', 'updated_at', 'deleted_at'];
        $table = (new $modelClass)->getTable();

        $allImports = $baseImports;
        $fieldLines = [];

        foreach (Schema::getColumns($table) as $column) {
            $name = $column['name'];
            $type = ColumnTypeMapper::typeName($column);
            $nullable = (bool) $column['nullable'];

            if (in_array($name, $exclude, true)) {
                continue;
            }

            if ($this->isRelationColumn($name, $type)) {
                [$line, $extraImports] = $this->buildRelationFieldLine($name, $nullable);
                $fieldLines[] = $line;
                $allImports = array_merge($allImports, $extraImports);

                continue;
            }

            [$fieldClass, $fqcn] = $this->fieldClassFor($name, $type);

            if (is_null($fieldClass)) {
                continue;
            }

            $allImports[] = $fqcn;
            $label = Str::headline($name);
            $req = $nullable ? '' : "\n                ->required()";
            $fieldLines[] = "            {$fieldClass}::make('{$name}')\n                ->label('{$label}'){$req},";
        }

        $imports = $this->formatImports(array_unique($allImports));
        $fields = $fieldLines ? implode("\n\n", $fieldLines)."\n\n" : '';

        return [$imports, $fields];
    }

    protected function fieldClassFor(string $name, string $type): array
    {
        $kind = ColumnTypeMapper::fieldKind($name, $type);

        if (is_null($kind)) {
            return [null, null];
        }

        return [$kind, ColumnTypeMapper::FIELD_NAMESPACE.$kind];
    }

    protected function isRelationColumn(string $name, string $type): bool
    {
        return str_ends_with($name, '_id') && ColumnTypeMapper::isIntegerType($type);
    }

    protected function buildRelationFieldLine(string $name, bool $nullable): array
    {
        $relationName = Str::studly(Str::replaceLast('_id', '', $name));
        $modelFqn = config('vue-crud-builder.namespaces.models', 'App\\Models').'\\'.$relationName;
        $label = Str::headline($relationName);
        $req = $nullable ? '' : "\n                ->required()";
        $imports = [ColumnTypeMapper::FIELD_NAMESPACE.'Select'];

        $options = '[]';
        $todo = " // TODO: add {$relationName} options";

        if (class_exists($modelFqn)) {
            $labelCol = $this->detectLabelColumn($modelFqn);
            $imports[] = $modelFqn;
            $options = "\\{$modelFqn}::query()->pluck('{$labelCol}', 'id')->toArray()";
            $todo = '';
        }

        $line = "            Select::make('{$name}')\n"
            ."                ->label('{$label}')\n"
            ."                ->options({$options}){$req},{$todo}";

        return [$line, $imports];
    }

    protected function detectLabelColumn(string $modelFqn): string
    {
        try {
            $table = (new $modelFqn)->getTable();
            $columnNames = array_column(Schema::getColumns($table), 'name');
            $candidates = ['name', 'title', 'label', 'email', 'username', 'slug'];

            foreach ($candidates as $candidate) {
                if (in_array($candidate, $columnNames, true)) {
                    return $candidate;
                }
            }
        } catch (\Exception) {
        }

        return 'id';
    }

    protected function buildTableContent(): array
    {
        $baseImports = [
            'Illuminate\\Database\\Eloquent\\Builder',
            'TranquilTools\\TableBuilder\\AbstractTable',
            'TranquilTools\\TableBuilder\\TableBuilder',
        ];

        if (! $this->modelFqn || ! class_exists($this->modelFqn)) {
            return $this->emptyTableContent($baseImports);
        }

        try {
            return $this->schemaToTableContent($this->modelFqn, $baseImports);
        } catch (\Exception $e) {
            $this->components->warn("Schema detection failed ({$e->getMessage()}). Generating empty Table.");

            return $this->emptyTableContent($baseImports);
        }
    }

    protected function emptyTableContent(array $baseImports): array
    {
        $imports = array_values(array_diff($baseImports, ['Illuminate\\Database\\Eloquent\\Builder']));

        return [
            $this->formatImports($imports),
            'array',
            '[]',
            "\n            // Add ->paginate(25) once for() returns a query builder\n            ->column('id', 'ID', sortable: true)",
            '',
            '',
        ];
    }

    protected function schemaToTableContent(string $modelClass, array $baseImports): array
    {
        $exclude = ['password', 'remember_token'];
        $basename = class_basename($modelClass);
        $table = (new $modelClass)->getTable();

        $allImports = array_merge($baseImports, ['Illuminate\\Database\\Eloquent\\Builder', $modelClass]);
        $searchCandidates = ['name', 'title', 'email', 'username', 'slug'];
        $searchCols = [];
        $columnLines = [];
        $hasEditableColumns = false;

        foreach (Schema::getColumns($table) as $column) {
            $name = $column['name'];

            if (in_array($name, $exclude, true)) {
                continue;
            }

            $label = Str::headline($name);
            $sortable = $this->isSortableType($column['type_name']);
            $sortableStr = $sortable ? ', sortable: true' : '';
            $editableStr = $this->editableArguments($modelClass, $column);
            $columnLines[] = "            ->column('{$name}', '{$label}'{$sortableStr}{$editableStr})";

            if ($editableStr !== '') {
                $hasEditableColumns = true;
            }

            if (in_array($name, $searchCandidates, true)) {
                $searchCols[] = "'{$name}'";
            }
        }

        if ($hasEditableColumns) {
            $allImports[] = ColumnEditor::IMPORT;
            $allImports[] = 'Illuminate\\Http\\Request';
        }

        $imports = $this->formatImports(array_unique($allImports));
        $forReturn = $basename.'::query()';
        $searchLine = $searchCols
            ? '            ->withGlobalSearch(columns: ['.implode(', ', $searchCols)."])\n"
            : '';
        $columns = "\n".$searchLine.implode("\n", $columnLines);
        $authorization = $hasEditableColumns ? $this->editAuthorization($basename) : '';

        return [$imports, 'Builder', $forReturn, $columns, "\n            ->paginate(25)", $authorization];
    }

    /**
     * @param  array{name: string, type_name: string, type?: string, nullable: bool|int, auto_increment?: bool|int}  $column
     */
    protected function editableArguments(string $modelClass, array $column): string
    {
        if (! in_array($column['name'], $this->editableColumns, true) || ! $this->isEditableColumn($modelClass, $column)) {
            return '';
        }

        $boolean = ColumnEditor::isBoolean($column) ? ', boolean: true' : '';

        return sprintf('%s, editable: %s->can($this->canUpdate(...))', $boolean, ColumnEditor::code($column));
    }

    /**
     * @param  array{name: string, type_name: string, type?: string, nullable: bool|int, auto_increment?: bool|int}  $column
     */
    protected function isEditableColumn(string $modelClass, array $column): bool
    {
        if (in_array($column['name'], self::NON_EDITABLE_COLUMNS, true)) {
            return false;
        }

        if ($column['name'] === (new $modelClass)->getKeyName()) {
            return false;
        }

        return ColumnEditor::supports($column);
    }

    protected function editAuthorization(string $basename): string
    {
        $parameter = Str::camel($basename);

        return <<<PHP


            public function authorizeEdit(Request \$request, string \$column): bool
            {
                return ! is_null(\$request->user());
            }

            private function canUpdate({$basename} \${$parameter}): bool
            {
                return (bool) auth()->user()?->can('update', \${$parameter});
            }
        PHP;
    }

    /**
     * @return array<int, string>
     */
    protected function editableCandidates(): array
    {
        if (! $this->modelFqn || ! class_exists($this->modelFqn)) {
            return [];
        }

        try {
            $table = (new $this->modelFqn)->getTable();

            return collect(Schema::getColumns($table))
                ->filter(fn (array $column): bool => $this->isEditableColumn($this->modelFqn, $column))
                ->pluck('name')
                ->values()
                ->all();
        } catch (\Exception $e) {
            $this->components->warn("Could not read the editable columns ({$e->getMessage()}). Every column stays read only.");

            return [];
        }
    }

    /**
     * @return array<int, string>
     */
    protected function resolveEditableColumns(): array
    {
        $option = $this->option('editable');
        $configured = config('vue-crud-builder.editable', false);

        if ($option === false && ! in_array($configured, [true, 'ask'], true)) {
            return [];
        }

        $candidates = $this->editableCandidates();

        if (is_null($option)) {
            return $candidates;
        }

        if ($option !== false) {
            return $this->requestedEditableColumns((string) $option, $candidates);
        }

        if ($configured === true) {
            return $candidates;
        }

        if ($candidates === []) {
            return [];
        }

        return array_values(multiselect(
            label: 'Which columns should be editable inline in the table?',
            options: $candidates,
            hint: 'Leave empty to keep every column read only.',
        ));
    }

    /**
     * @param  array<int, string>  $candidates
     * @return array<int, string>
     */
    protected function requestedEditableColumns(string $option, array $candidates): array
    {
        $requested = array_values(array_filter(array_map('trim', explode(',', $option))));

        foreach (array_diff($requested, $candidates) as $column) {
            $this->components->warn("Column [{$column}] cannot be edited inline - it stays read only.");
        }

        return array_values(array_intersect($requested, $candidates));
    }

    protected function isSortableType(string $type): bool
    {
        return ColumnTypeMapper::isSortableType($type);
    }

    protected function formatImports(array $fqcns): string
    {
        sort($fqcns);

        return implode("\n", array_map(fn ($i) => "use {$i};", $fqcns));
    }

    protected function classToPath(string $fqcn): string
    {
        $relative = Str::replaceFirst($this->laravel->getNamespace(), '', $fqcn);

        return app_path(str_replace('\\', DIRECTORY_SEPARATOR, $relative).'.php');
    }

    protected function ensureDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
    }

    protected function generateVuePages(): void
    {
        $pagesDir = $this->detectPagesDir();

        if ($this->pageStyle === 'shared') {
            if (! file_exists(resource_path("js/{$pagesDir}/Crud/Index.vue"))) {
                $this->components->warn('Using shared Crud/ Vue pages. Run [php artisan vendor:publish --tag=crud-builder-pages] to publish them.');
            }

            return;
        }

        $resource = Str::studly(Str::plural($this->resourceName()));
        $basePath = resource_path("js/{$pagesDir}/{$resource}");

        $this->generateVuePage('index-page', "{$basePath}/Index.vue", $resource);
        $this->generateVuePage('show-page', "{$basePath}/Show.vue", $resource);
        $this->generateVuePage('form-page', "{$basePath}/Form.vue", $resource);
    }

    protected function resolveWithDestroy(): bool
    {
        if ($this->option('destroy')) {
            return true;
        }

        return confirm(
            label: 'Add a delete button to the edit form?',
            default: true,
        );
    }

    protected function resolvePageStyle(): string
    {
        if ($this->option('shared')) {
            return 'shared';
        }

        if ($this->option('pages')) {
            return 'per-resource';
        }

        $configured = config('vue-crud-builder.pages', 'ask');

        if ($configured !== 'ask') {
            return $configured;
        }

        return select(
            label: 'Which Vue page style?',
            options: [
                'per-resource' => 'Per-resource - generate Index.vue + Form.vue for this resource',
                'shared' => 'Shared - use the published Crud/Index.vue and Crud/Form.vue',
            ],
            default: 'per-resource',
        );
    }

    protected function generateVuePage(string $stub, string $destination, string $resource): void
    {
        if (file_exists($destination) && ! $this->option('force')) {
            $this->components->warn("Vue page already exists: {$destination}");

            return;
        }

        $routePrefix = Str::kebab(Str::plural($this->resourceName()));
        $stubContent = file_get_contents($this->resolveStubPath("{$stub}.stub"));

        $content = str_replace(
            ['{{ resource }}', '{{ routePrefix }}'],
            [$resource, $routePrefix],
            $stubContent,
        );

        $this->ensureDirectory(dirname($destination));
        file_put_contents($destination, $content);
        $this->components->info("Vue page [{$destination}] created successfully.");
    }

    protected function resolveStubPath(string $stub): string
    {
        return file_exists($customPath = base_path("stubs/{$stub}"))
            ? $customPath
            : __DIR__.'/../../stubs/'.$stub;
    }

    protected function printRouteSnippet(): void
    {
        $fqcn = $this->qualifyClass($this->getNameInput());
        $routePrefix = Str::kebab(Str::plural($this->resourceName()));

        $this->newLine();
        $this->components->warn('Add to routes/web.php:');
        $this->line("    Route::resource('{$routePrefix}', \\{$fqcn}::class);");
        $this->newLine();
    }

    protected function getStub(): string
    {
        return $this->resolveStubPath('crud-controller.stub');
    }

    protected function getDefaultNamespace($rootNamespace): string
    {
        return $rootNamespace.'\\Http\\Controllers';
    }

    protected function getOptions(): array
    {
        return [
            ['force', 'f', InputOption::VALUE_NONE, 'Overwrite existing files'],
            ['model', 'm', InputOption::VALUE_OPTIONAL, 'The model FQCN (skips the model prompt)'],
            ['shared', null, InputOption::VALUE_NONE, 'Use shared Crud/ Vue pages'],
            ['pages', null, InputOption::VALUE_NONE, 'Generate per-resource Vue pages'],
            ['destroy', null, InputOption::VALUE_NONE, 'Include a delete button on the edit form (skips the prompt)'],
            ['editable', null, InputOption::VALUE_OPTIONAL, 'Make table columns editable inline: every suitable column, or a comma-separated list', false],
        ];
    }
}
