<?php

declare(strict_types=1);

namespace flipbox\keychain\tests;

use CraftCms\Cms\Edition;
use CraftCms\Cms\Plugin\Plugins;
use CraftCms\Cms\Plugin\Testing\PluginTestCase;
use CraftCms\Cms\User\Models\User;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Override;

abstract class TestCase extends PluginTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // Use Craft's model factories, as core's tests do
        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'CraftCms\\Cms\\Database\\Factories\\'.class_basename($modelName).'Factory',
        );
    }

    /**
     * Runs SQLite tests against a database file rather than `:memory:`.
     *
     * Testbench resets the refreshed-database state after every test on an in-memory database, so each test rebuilt it
     * (migrate:fresh plus Craft's install). With a file it's built once and each test runs in a rolled-back transaction.
     */
    #[Override]
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $config = $app->make(Repository::class);
        $connection = 'database.connections.'.$config->get('database.default');

        if ($config->get("$connection.driver") === 'sqlite' && $config->get("$connection.database") === ':memory:') {
            $path = sys_get_temp_dir().'/keychain-tests-'.md5(__DIR__).'.sqlite';
            touch($path);
            $config->set("$connection.database", $path);
        }
    }

    /**
     * Installs the plugin once, with Craft, instead of in every test (InstallsPlugin's default).
     *
     * Install migrations create tables, and on MySQL DDL implicitly commits the transaction each test runs in.
     * LazilyRefreshDatabase then finds no transaction to roll back and rebuilds the whole database before the next
     * test, which made the MySQL suite several times slower than Postgres or SQLite.
     */
    #[Override]
    protected function migrateDatabases(): void
    {
        parent::migrateDatabases();

        $this->composerInstallPlugin();
        $this->installAndEnablePlugin();
    }

    #[Override]
    public function setupInstallsPlugin(): void
    {
        $this->composerInstallPlugin();

        // Runs the (lazy) migration above on the first test, then starts the test's transaction
        if (! $this->app->get(Plugins::class)->isPluginInstalled('keychain')) {
            $this->installAndEnablePlugin();
        }

        $this->app->get(Plugins::class)->loadPlugins();

        $routes = $this->app->get('router')->getRoutes();
        $routes->refreshNameLookups();
        $routes->refreshActionLookups();
    }

    protected function admin(): User
    {
        return User::query()->where('admin', true)->firstOrFail();
    }

    /**
     * A user who can access the control panel but isn't an admin.
     */
    protected function cpUser(): User
    {
        // Solo only allows one user
        Edition::set(Edition::Pro);

        return User::factory()->withPermissions(['accessCp'])->create(['admin' => false]);
    }

    /**
     * Laravel skips CSRF checks in unit tests; this keeps them on.
     */
    protected function enforceCsrf(): void
    {
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }
}
