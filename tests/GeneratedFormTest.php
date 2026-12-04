<?php

declare(strict_types=1);

use Illuminate\Console\OutputStyle;
use Illuminate\Console\View\Components\Factory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use TranquilTools\CrudBuilder\Commands\CrudMakeCommand;
use TranquilTools\CrudBuilder\Tests\Support\ProbeArticle;
use TranquilTools\CrudBuilder\Tests\Support\ProbeEditor;
use TranquilTools\FormBuilder\FormConfig;

beforeEach(function () {
    config()->set('vue-crud-builder.namespaces.models', 'TranquilTools\\CrudBuilder\\Tests\\Support');

    Schema::create('probe_editors', function (Blueprint $table) {
        $table->id();
        $table->string('name');
    });

    Schema::create('probe_articles', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->foreignId('probe_editor_id')->nullable();
        $table->foreignId('probe_writer_id');
        $table->foreignId('probe_reviewer_id')->nullable();
    });

    ProbeEditor::query()->create([
        'name' => 'Ada',
    ]);
});

afterEach(function () {
    Schema::dropIfExists('probe_articles');
    Schema::dropIfExists('probe_editors');
});

it('generates a form whose relation selects build with and without a related model', function () {
    $resource = 'ProbeNullable'.bin2hex(random_bytes(4));
    $path = generateFormClassFor($resource, ProbeArticle::class);

    require $path;

    File::delete($path);

    $form = ('App\\Forms\\'.$resource.'Form')::make();

    expect($form)->toBeInstanceOf(FormConfig::class)
        ->and($form->getRules()['probe_editor_id'] ?? [])->not->toContain('required')
        ->and($form->getRules()['probe_reviewer_id'] ?? [])->not->toContain('required')
        ->and($form->getRules()['probe_writer_id'])->toContain('required')
        ->and($form->getRules()['title'])->toContain('required');
});

function generateFormClassFor(string $resource, string $modelFqn): string
{
    $command = new CrudMakeCommand(app('files'));
    $command->setLaravel(app());

    $reflection = new ReflectionObject($command);

    $components = $reflection->getProperty('components');
    $components->setValue($command, new Factory(
        new OutputStyle(
            new ArrayInput([]),
            new BufferedOutput,
        ),
    ));

    $input = $reflection->getProperty('input');
    $input->setValue($command, new ArrayInput(['name' => $resource], $command->getDefinition()));

    $reflection->getProperty('modelFqn')->setValue($command, $modelFqn);

    Closure::bind(fn () => $this->generateFormClass(), $command, CrudMakeCommand::class)();

    return app_path('Forms/'.$resource.'Form.php');
}
