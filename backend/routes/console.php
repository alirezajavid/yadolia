<?php

declare(strict_types=1);
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

Artisan::command('yadolia:create-admin {username} {name}', function (): int {
    $username = Str::lower((string) $this->argument('username'));
    $name = (string) $this->argument('name');
    if (! preg_match('/^[a-z0-9_.-]{3,80}$/', $username) || mb_strlen($name) > 120 || trim($name) === '') {
        $this->error('Invalid username/name.');

        return 1;
    }
    if (DB::table('users')->where('username', $username)->exists()) {
        $this->error('Username already exists.');

        return 1;
    }
    $password = $this->secret('Password');
    $confirmation = $this->secret('Confirm password');
    if (! is_string($password) || strlen($password) < 12 || strlen($password) > 72 || $password !== $confirmation) {
        $this->error('Password must match and be 12–72 bytes.');

        return 1;
    }
    DB::table('users')->insert(['id' => (string) Str::ulid(), 'username' => $username, 'name' => $name, 'password' => Hash::make($password), 'super_admin' => true, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $this->info('Administrator created.');

    return 0;
})->purpose('Create a super administrator interactively without storing plaintext credentials');

Artisan::command('yadolia:check-production {database}', function (): int {
    $expectedDatabase = (string) $this->argument('database');
    $key = config('app.key');
    $origins = config('yadolia.origins', []);
    $good = app()->environment('production') && config('app.debug') === false
        && is_string($key) && str_starts_with($key, 'base64:')
        && strlen((string) base64_decode(substr($key, 7), true)) === 32
        && config('database.default') === 'mysql'
        && config('database.connections.mysql.database') === $expectedDatabase
        && ! config('database.connections.mysql.url')
        && config('session.driver') === 'database'
        && config('session.secure') === true
        && config('session.same_site') === 'lax'
        && config('session.domain') === null
        && config('session.encrypt') === true
        && config('cache.default') === 'database'
        && config('queue.default') === 'database'
        && count(array_unique(array_filter($origins))) === 6
        && config('app.url') === getenv('API_URL');
    foreach ($origins as $role => $origin) {
        $good = $good && is_string($origin) && str_starts_with($origin, 'https://') && $origin === getenv(strtoupper($role).'_URL');
    }
    if (! $good) {
        $this->error('Invalid production settings. Check the persistent environment against deployment configuration.');

        return 1;
    }
    DB::select('SELECT 1');
    $this->info('Production configuration verified.');

    return 0;
})->purpose('Verify production security settings and database identity before migration');
