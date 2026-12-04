<?php

namespace TranquilTools\CrudBuilder\Tests;

use Illuminate\Database\Eloquent\Factories\Factory;
use Orchestra\Testbench\TestCase as Orchestra;
use TranquilTools\CrudBuilder\CrudBuilderServiceProvider;
use TranquilTools\FormBuilder\FormBuilderServiceProvider;
use TranquilTools\TableBuilder\TableBuilderServiceProvider;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'TranquilTools\\CrudBuilder\\Database\\Factories\\'.class_basename($modelName).'Factory'
        );
    }

    protected function getPackageProviders($app)
    {
        return [
            FormBuilderServiceProvider::class,
            TableBuilderServiceProvider::class,
            CrudBuilderServiceProvider::class,
        ];
    }

    public function getEnvironmentSetUp($app)
    {
        config()->set('database.default', 'testing');

        $databaseUrl = (string) env('CRUD_BUILDER_TEST_DATABASE_URL', '');

        if ($databaseUrl === '') {
            return;
        }

        config()->set('database.connections.testing', [
            'driver' => strtok($databaseUrl, ':'),
            'url' => $databaseUrl,
            'prefix' => '',
        ]);

        /*
         foreach (\Illuminate\Support\Facades\File::allFiles(__DIR__ . '/../database/migrations') as $migration) {
            (include $migration->getRealPath())->up();
         }
         */
    }
}
