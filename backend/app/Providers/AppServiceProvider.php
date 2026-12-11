<?php

declare(strict_types=1);

namespace App\Providers;

use App\Shared\Database\NumericMysqlProcessor;
use App\Shared\Database\NumericSqliteProcessor;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event): void {
            $connection = $event->connection;
            match ($connection->getDriverName()) {
                'mysql' => $connection->setPostProcessor(new NumericMysqlProcessor),
                'sqlite' => $connection->setPostProcessor(new NumericSqliteProcessor),
                default => null,
            };
        });
    }
}
