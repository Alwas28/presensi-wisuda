<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Refuse to run against a real database.
     *
     * A cached config (`php artisan optimize` / `config:cache`) makes tests ignore phpunit.xml,
     * and RefreshDatabase would then drop every table of the application's MySQL database.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$connection}.database");

        if (! $app->environment('testing') || $connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                "Tes dihentikan: koneksi database bukan SQLite memori ({$connection}: {$database}). "
                .'Jalankan `php artisan config:clear` terlebih dahulu.'
            );
        }

        return $app;
    }
}
