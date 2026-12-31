<?php

namespace Tests;

use App\Models\MediaGroup;
use Database\Seeders\PublicContentSeeder;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function mediaGroupId(string $kind, ?int $owner = null): string
    {
        $workspace = $owner ?? auth()->user()->workspaceId();

        return MediaGroup::firstOrCreate(['user_id' => $workspace, 'kind' => $kind], ['name' => ucfirst($kind)])->id;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $connection = $this->app['db']->connection();
        if ($connection->getDriverName() !== 'mysql') {
            return;
        }
        $schema = $connection->getSchemaBuilder();
        $schema->withoutForeignKeyConstraints(function () use ($schema, $connection): void {
            foreach ($schema->getTables($connection->getDatabaseName()) as $table) {
                if ($table['name'] !== 'migrations') {
                    $connection->table($table['name'])->truncate();
                }
            }
        });
        if ($schema->hasTable('content_entries')) {
            $this->seed(PublicContentSeeder::class);
        }
    }

    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.$connection.database");
        if ($connection === 'mysql' && ! str_ends_with($database, '_test')) {
            throw new \RuntimeException('MySQL tests require a separate database ending in _test.');
        }

        return $app;
    }
}
