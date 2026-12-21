<?php

declare(strict_types=1);

use App\Tables\ProbeEditableTable;
use Illuminate\Console\OutputStyle;
use Illuminate\Console\View\Components\Factory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use TranquilTools\CrudBuilder\Commands\CrudMakeCommand;
use TranquilTools\CrudBuilder\Tests\Support\ProbeArticle;
use TranquilTools\CrudBuilder\Tests\Support\ProbeArticlePolicy;
use TranquilTools\TableBuilder\Components\Column;
use TranquilTools\TableBuilder\Components\Editable;

beforeEach(function (): void {
    Schema::create('probe_articles', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->string('subtitle')->nullable();
        $table->text('body')->nullable();
        $table->integer('views');
        $table->decimal('price', 8, 2);
        $table->boolean('is_published')->default(false);
        $table->date('published_on')->nullable();
        $table->foreignId('author_id');
        $table->timestamps();
    });
});

afterEach(function (): void {
    Schema::dropIfExists('probe_articles');

    File::delete(app_path('Tables/ProbeEditableTable.php'));
    File::delete(app_path('Http/Controllers/ProbeEditableController.php'));
    File::delete(app_path('Forms/ProbeEditableForm.php'));
    File::delete(app_path('Http/Requests/ProbeEditableRequest.php'));
});

it('generates editable columns, imports and edit authorization for the chosen columns', function (): void {
    $content = generateEditableTable([
        'title',
        'is_published',
    ]);

    expect($content)
        ->toContain("->column('title', 'Title', sortable: true, editable: Editable::text()->rules([\n                'required',\n")
        ->toContain("->column('is_published', 'Is Published', sortable: true, boolean: true, editable: Editable::toggle()->can(\$this->canUpdate(...)))")
        ->toContain("->column('views', 'Views', sortable: true)\n")
        ->toContain("use Illuminate\\Http\\Request;\nuse TranquilTools\\CrudBuilder\\Tests\\Support\\ProbeArticle;\nuse TranquilTools\\TableBuilder\\AbstractTable;\nuse TranquilTools\\TableBuilder\\Components\\Editable;")
        ->toContain('public function authorizeEdit(Request $request, string $column): bool')
        ->toContain("private function canUpdate(ProbeArticle \$probeArticle): bool\n    {\n        return (bool) auth()->user()?->can('update', \$probeArticle);\n    }\n}\n");

    token_get_all($content, TOKEN_PARSE);
});

it('adds the edit authorization to a published table stub without its placeholder', function (): void {
    $stubPath = base_path('stubs/crud-table.stub');
    File::ensureDirectoryExists(dirname($stubPath));
    File::put($stubPath, str_replace('{{ authorization }}', '', File::get(__DIR__.'/../stubs/crud-table.stub')));

    try {
        $content = generateEditableTable([
            'title',
        ]);
    } finally {
        File::delete($stubPath);
    }

    expect($content)->toContain("    }\n\n    public function authorizeEdit(Request \$request, string \$column): bool")
        ->toContain("return (bool) auth()->user()?->can('update', \$probeArticle);\n    }\n}\n");

    token_get_all($content, TOKEN_PARSE);
});

it('leaves the primary key, timestamps, relations and unsupported types read only', function (): void {
    $content = generateEditableTable([
        'id',
        'body',
        'published_on',
        'author_id',
        'created_at',
    ]);

    expect($content)
        ->not->toContain('editable:')
        ->not->toContain('Components\\Editable')
        ->not->toContain('authorizeEdit')
        ->not->toContain('use Illuminate\\Http\\Request;');
});

it('makes every suitable column editable with a bare --editable', function (): void {
    runEditableMakeCrud([
        '--editable' => null,
    ])->assertSuccessful();

    $content = File::get(app_path('Tables/ProbeEditableTable.php'));

    expect(substr_count($content, 'editable: Editable::'))->toBe(5)
        ->and($content)
        ->toContain("->column('subtitle', 'Subtitle', sortable: true, editable: Editable::text()")
        ->toContain("->column('views', 'Views', sortable: true, editable: Editable::number()->rules([")
        ->toContain("->column('price', 'Price', sortable: true, editable: Editable::number(decimals: 2")
        ->toContain("->column('body', 'Body')\n")
        ->toContain("->column('author_id', 'Author Id', sortable: true)\n");
});

it('warns about requested columns that cannot be edited inline', function (): void {
    runEditableMakeCrud([
        '--editable' => 'title, body,missing',
    ])
        ->expectsOutputToContain('Column [body] cannot be edited inline')
        ->expectsOutputToContain('Column [missing] cannot be edited inline')
        ->assertSuccessful();

    expect(substr_count(File::get(app_path('Tables/ProbeEditableTable.php')), 'editable: Editable::'))->toBe(1);
});

it('makes every suitable column editable when the config says so', function (): void {
    config()->set('vue-crud-builder.editable', true);

    runEditableMakeCrud()->assertSuccessful();

    expect(substr_count(File::get(app_path('Tables/ProbeEditableTable.php')), 'editable: Editable::'))->toBe(5);
});

it('generates a table whose editors follow the update policy of the row', function (): void {
    Gate::policy(ProbeArticle::class, ProbeArticlePolicy::class);

    $content = generateEditableTable([
        'title',
        'price',
        'is_published',
    ]);

    require app_path('Tables/ProbeEditableTable.php');

    $table = new ProbeEditableTable;
    $request = Request::create('/');

    expect($table->authorizeEdit($request, 'title'))->toBeFalse();

    $user = new User;
    $request->setUserResolver(fn (): User => $user);
    $this->actingAs($user);

    $columns = $table->make()->columns()->keyBy(fn (Column $column): string => $column->key);
    $open = new ProbeArticle([
        'title' => 'Open',
    ]);
    $locked = new ProbeArticle([
        'title' => 'Locked',
    ]);

    expect($table->authorizeEdit($request, 'title'))->toBeTrue()
        ->and($columns['title']->editable->type)->toBe(Editable::TEXT)
        ->and($columns['price']->editable->toArray()['decimals'])->toBe(2)
        ->and($columns['is_published']->editable->type)->toBe(Editable::TOGGLE)
        ->and($columns['is_published']->boolean)->toBeTrue()
        ->and($columns['views']->editable)->toBeNull()
        ->and($columns['title']->editable->allows($open))->toBeTrue()
        ->and($columns['title']->editable->allows($locked))->toBeFalse();
})->skip(! class_exists(Editable::class), 'Needs tranquil-tools/laravel-table-builder 1.21 with inline editing.');

/**
 * @param  array<int, string>  $editableColumns
 */
function generateEditableTable(array $editableColumns): string
{
    $command = new CrudMakeCommand(app('files'));
    $command->setLaravel(app());

    $reflection = new ReflectionObject($command);

    $reflection->getProperty('components')->setValue($command, new Factory(
        new OutputStyle(
            new ArrayInput([]),
            new BufferedOutput,
        ),
    ));
    $reflection->getProperty('input')->setValue($command, new ArrayInput([
        'name' => 'ProbeEditable',
    ], $command->getDefinition()));
    $reflection->getProperty('modelFqn')->setValue($command, ProbeArticle::class);
    $reflection->getProperty('editableColumns')->setValue($command, $editableColumns);

    Closure::bind(fn () => $this->generateTableClass(), $command, CrudMakeCommand::class)();

    return File::get(app_path('Tables/ProbeEditableTable.php'));
}

/**
 * @param  array<string, mixed>  $options
 */
function runEditableMakeCrud(array $options = []): PendingCommand
{
    return test()->artisan('make:crud', [
        'name' => 'ProbeEditable',
        '--model' => ProbeArticle::class,
        '--shared' => true,
        '--destroy' => true,
        ...$options,
    ]);
}
