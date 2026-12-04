<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Response;
use TranquilTools\CrudBuilder\Tests\Support\ProbeArticle;

beforeEach(function () {
    config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));

    Schema::create('probe_articles', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->timestamps();
    });

    $this->resource = 'ProbeGadget'.Str::lower(Str::random(6));
    $this->routePrefix = Str::kebab(Str::plural($this->resource));

    $this->generatedPaths = [
        app_path("Forms/{$this->resource}Form.php"),
        app_path("Tables/{$this->resource}Table.php"),
        app_path("Http/Requests/{$this->resource}Request.php"),
        app_path("Http/Controllers/{$this->resource}Controller.php"),
    ];

    $this->artisan('make:crud', [
        'name' => $this->resource,
        '--model' => ProbeArticle::class,
        '--shared' => true,
        '--destroy' => true,
    ])->assertSuccessful();

    foreach ($this->generatedPaths as $path) {
        require $path;
    }

    $this->controllerClass = "App\\Http\\Controllers\\{$this->resource}Controller";

    Route::middleware('web')->resource($this->routePrefix, $this->controllerClass);
    Route::getRoutes()->refreshNameLookups();
});

afterEach(function () {
    Schema::dropIfExists('probe_articles');

    foreach ($this->generatedPaths ?? [] as $path) {
        File::delete($path);
    }
});

function inertiaTitle(Response $response): string
{
    return (fn (): array => $this->props)->call($response)['title'];
}

it('translates the create and edit titles of the generated controller', function (string $locale, string $createTitle, string $editTitle) {
    app()->setLocale($locale);

    $article = ProbeArticle::query()->create([
        'title' => 'First',
    ]);

    $controller = app($this->controllerClass);
    $name = Str::headline($this->resource);

    expect(inertiaTitle($controller->create()))->toBe(sprintf($createTitle, $name))
        ->and(inertiaTitle($controller->edit($article)))->toBe(sprintf($editTitle, $name));
})->with([
    'english' => ['en', 'Create %s', 'Edit %s'],
    'dutch' => ['nl', '%s aanmaken', '%s bewerken'],
]);

it('flashes translated messages when the generated controller stores, updates and deletes', function (string $locale, array $messages) {
    app()->setLocale($locale);

    $name = Str::headline($this->resource);
    $index = route("{$this->routePrefix}.index");

    $this->post(route("{$this->routePrefix}.store"), [
        'title' => 'First',
    ])
        ->assertRedirect($index)
        ->assertSessionHas('success', sprintf($messages['created'], $name));

    $article = ProbeArticle::query()->firstOrFail();

    $this->patch(route("{$this->routePrefix}.update", $article), [
        'title' => 'Second',
    ])
        ->assertRedirect($index)
        ->assertSessionHas('success', sprintf($messages['updated'], $name));

    $this->delete(route("{$this->routePrefix}.destroy", $article))
        ->assertRedirect($index)
        ->assertSessionHas('success', sprintf($messages['deleted'], $name));
})->with([
    'english' => [
        'en',
        [
            'created' => '%s created.',
            'updated' => '%s updated.',
            'deleted' => '%s deleted.',
        ],
    ],
    'dutch' => [
        'nl',
        [
            'created' => '%s aangemaakt.',
            'updated' => '%s bijgewerkt.',
            'deleted' => '%s verwijderd.',
        ],
    ],
]);
