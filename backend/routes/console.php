<?php

declare(strict_types=1);

use App\Modules\Library\Application\TextbookImporter;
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
    $password = $this->secret('Password', false);
    $confirmation = $this->secret('Confirm password', false);
    if (! is_string($password) || trim($password) === '' || mb_strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0") || $password !== $confirmation) {
        $this->error('Password must be non-blank, match the confirmation and contain at least 12 characters within 72 bytes.');

        return 1;
    }
    DB::table('users')->insert(['username' => $username, 'name' => $name, 'password' => Hash::make($password), 'super_admin' => true, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $this->info('Administrator created.');

    return 0;
})->purpose('Create a super administrator interactively without storing plaintext credentials');

Artisan::command('yadolia:reset-admin-password {username}', function (): int {
    $username = Str::lower((string) $this->argument('username'));
    $password = $this->secret('New password', false);
    $confirmation = $this->secret('Confirm password', false);
    if (! is_string($password) || trim($password) === '' || mb_strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0") || $password !== $confirmation) {
        $this->error('Password must be non-blank, match the confirmation and contain at least 12 characters within 72 bytes.');

        return 1;
    }

    $updated = DB::transaction(function () use ($username, $password): bool {
        $admin = DB::table('users')->where('username', $username)->where('super_admin', true)->where('active', true)->lockForUpdate()->first();
        if (! $admin) {
            return false;
        }

        DB::table('users')->where('id', $admin->id)->update(['password' => Hash::make($password), 'updated_at' => now()]);
        DB::table('audit_logs')->insert(['entity_id' => $admin->id, 'action' => 'admin.password.reset', 'created_at' => now()]);

        return true;
    });

    if (! $updated) {
        $this->error('Active administrator not found.');

        return 1;
    }
    $this->info('Administrator password reset. Sign in again.');

    return 0;
})->purpose('Reset an active administrator password from a trusted server console');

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

Artisan::command('yadolia:import-textbooks {manifest} {--inventory}', function (): int {
    try {
        $manifest = json_decode((string) file_get_contents((string) $this->argument('manifest')), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($manifest) || ! array_is_list($manifest)) {
            throw new InvalidArgumentException('Expected a JSON array.');
        }
        $importer = app(TextbookImporter::class);
        $count = $this->option('inventory') ? $importer->inventory($manifest) : $importer->import($manifest);
        $this->info("Imported {$count} textbook records.");

        return 0;
    } catch (Throwable $error) {
        $this->error('Textbook import failed: '.$error->getMessage());

        return 1;
    }
})->purpose('Import explicitly classified textbook metadata from a reviewed local manifest');
