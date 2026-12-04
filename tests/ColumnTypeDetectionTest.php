<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use TranquilTools\CrudBuilder\Commands\CrudMakeCommand;
use TranquilTools\CrudBuilder\Schema\ColumnTypeMapper;
use TranquilTools\CrudBuilder\Tests\Support\ProbeArticle;

beforeEach(function () {
    Schema::create('probe_articles', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->char('code', 8);
        $table->text('body');
        $table->integer('views');
        $table->bigInteger('likes');
        $table->smallInteger('rank')->nullable();
        $table->unsignedInteger('reads');
        $table->decimal('price', 8, 2);
        $table->float('rating');
        $table->boolean('published');
        $table->boolean('pinned')->nullable();
        $table->tinyInteger('priority');
        $table->date('published_on');
        $table->dateTime('published_at')->nullable();
        $table->timestampTz('archived_at')->nullable();
        $table->time('starts_at');
        $table->year('edition')->nullable();
        $table->json('metadata')->nullable();
        $table->jsonb('settings')->nullable();
        $table->uuid('reference');
        $table->enum('status', ['draft', 'published']);
        $table->foreignId('author_id');
        $table->foreignId('editor_id')->nullable();
        $table->unsignedInteger('category_id');
        $table->integer('team_id');
        $table->smallInteger('tag_id');
        $table->tinyInteger('flag_id');
    });
});

afterEach(function () {
    Schema::dropIfExists('probe_articles');
});

it('detects the field and sortability of a column the same way on every database', function (string $column, string $kind, bool $required, bool $sortable) {
    $fields = generatedFields();

    expect($fields)->toHaveKey($column)
        ->and($fields[$column])->toBe([
            'kind' => $kind,
            'required' => $required,
        ])
        ->and(generatedSortable()[$column])->toBe($sortable);
})->with([
    'string' => ['title', 'Text', true, true],
    'char' => ['code', 'Text', true, true],
    'text' => ['body', 'Textarea', true, false],
    'integer' => ['views', 'Number', true, true],
    'big integer' => ['likes', 'Number', true, true],
    'nullable small integer' => ['rank', 'Number', false, true],
    'unsigned integer' => ['reads', 'Number', true, true],
    'decimal' => ['price', 'Number', true, true],
    'float' => ['rating', 'Number', true, true],
    'boolean' => ['published', 'Toggle', true, true],
    'nullable boolean' => ['pinned', 'Toggle', false, true],
    'tiny integer' => ['priority', 'Number', true, true],
    'date' => ['published_on', 'Date', true, true],
    'date time' => ['published_at', 'DateTime', false, true],
    'timestamp with time zone' => ['archived_at', 'DateTime', false, true],
    'time' => ['starts_at', 'Time', true, false],
    'year' => ['edition', 'Number', false, true],
    'json' => ['metadata', 'Textarea', false, false],
    'jsonb' => ['settings', 'Textarea', false, false],
    'uuid' => ['reference', 'Text', true, true],
    'enum' => ['status', 'Text', true, true],
    'foreign id' => ['author_id', 'Select', true, true],
    'nullable foreign id' => ['editor_id', 'Select', false, true],
    'unsigned integer relation' => ['category_id', 'Select', true, true],
    'integer relation' => ['team_id', 'Select', true, true],
    'small integer relation' => ['tag_id', 'Select', true, true],
    'tiny integer relation' => ['flag_id', 'Select', true, true],
]);

it('gives the field kinds and sortability of make:crud through ColumnTypeMapper, without relations or a required Toggle', function () {
    $mapperFields = collect(ColumnTypeMapper::formFields(ProbeArticle::class, ['id']))
        ->mapWithKeys(fn ($field) => [
            $field->getName() => [
                'kind' => class_basename($field),
                'required' => in_array('required', $field->getRules(), true),
            ],
        ])
        ->all();

    $mapperSortable = collect(ColumnTypeMapper::tableColumns(ProbeArticle::class))
        ->mapWithKeys(fn (array $column) => [$column['key'] => $column['sortable']])
        ->all();

    $expectedFields = collect(generatedFields())
        ->map(fn (array $field) => match ($field['kind']) {
            'Select' => [
                'kind' => 'Number',
                'required' => $field['required'],
            ],
            'Toggle' => [
                'kind' => 'Toggle',
                'required' => false,
            ],
            default => $field,
        })
        ->all();

    expect($mapperFields)->toBe($expectedFields)
        ->and($mapperSortable)->toBe(generatedSortable());
});

function generatedFields(): array
{
    $command = new CrudMakeCommand(app('files'));
    $command->setLaravel(app());

    [, $fields] = Closure::bind(
        fn () => $this->schemaToFormContent(ProbeArticle::class, []),
        $command,
        CrudMakeCommand::class,
    )();

    preg_match_all("/(\w+)::make\('(\w+)'\)(.*?),(?: \/\/[^\n]*)?\n/s", $fields, $matches, PREG_SET_ORDER);

    return collect($matches)
        ->mapWithKeys(fn (array $match) => [
            $match[2] => [
                'kind' => $match[1],
                'required' => str_contains($match[3], '->required()'),
            ],
        ])
        ->all();
}

function generatedSortable(): array
{
    $command = new CrudMakeCommand(app('files'));
    $command->setLaravel(app());

    [, , , $columns] = Closure::bind(
        fn () => $this->schemaToTableContent(ProbeArticle::class, []),
        $command,
        CrudMakeCommand::class,
    )();

    preg_match_all("/->column\('(\w+)', '[^']*'(, sortable: true)?\)/", $columns, $matches, PREG_SET_ORDER);

    return collect($matches)
        ->mapWithKeys(fn (array $match) => [$match[1] => ($match[2] ?? '') !== ''])
        ->all();
}
