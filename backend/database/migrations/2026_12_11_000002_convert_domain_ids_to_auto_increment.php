<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/support/NumericSchema.php';

return new class extends Migration
{
    public $withinTransaction = false;

    private const CORRELATION_KEYS = ['start_key', 'request_id', 'event_key'];

    public function up(): void
    {
        if (app()->environment('production') && ! app()->isDownForMaintenance()) {
            throw new RuntimeException('Numeric identifier migration requires maintenance mode and a verified database backup.');
        }

        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Unsupported database for numeric identifier migration.');
        }

        // Shadow tables permit validating every copied row under the new constraints
        // before any existing table is renamed. A failed copy leaves live data intact.
        foreach (NumericSchema::TABLES as $table) {
            if (Schema::hasTable('n_'.$table) || Schema::hasTable('old_'.$table)) {
                throw new RuntimeException('An earlier numeric migration requires operator review.');
            }
        }

        $migrate = function () use ($driver): void {
            NumericSchema::create();

            $map = [];
            $columns = [];
            foreach (NumericSchema::TABLES as $table) {
                $columns[$table] = Schema::getColumnListing($table);
                if (! in_array('id', $columns[$table], true) || $table === 'game_performance_events') {
                    continue;
                }
                $number = 0;
                foreach (DB::table($table)->orderBy('id')->cursor() as $row) {
                    if (isset($map[$row->id])) {
                        throw new RuntimeException('Duplicate legacy entity identifier.');
                    }
                    $map[$row->id] = (string) ++$number;
                }
            }

            // All FK targets precede their dependents, except curriculum node
            // parents (populated in a second pass after the nodes exist).
            foreach (NumericSchema::TABLES as $table) {
                $parents = [];
                foreach (DB::table($table)->cursor() as $source) {
                    $row = (array) $source;
                    if ($table === 'game_performance_events') {
                        $row['event_key'] = $row['id'];
                        unset($row['id']);
                    }
                    if ($table === 'audit_logs') {
                        $row['legacy_entity_id'] = $row['entity_id'];
                        if (! isset($map[$row['entity_id']])) {
                            $row['entity_id'] = null;
                        }
                    }
                    foreach ($row as $column => $value) {
                        if ($value === null || in_array($column, self::CORRELATION_KEYS, true) || $column === 'legacy_entity_id') {
                            continue;
                        }
                        if ($column === 'id' || str_ends_with($column, '_id') || $column === 'activated_by') {
                            if (! isset($map[$value])) {
                                throw new RuntimeException('Unmapped entity reference in '.$table.'.'.$column);
                            }
                            $row[$column] = $map[$value];
                        }
                        if (in_array($column, ['definition_json', 'rules_json', 'skills_json', 'response_json', 'redacted_diff'], true)) {
                            $row[$column] = json_encode($this->translate(json_decode($value, false, 512, JSON_THROW_ON_ERROR), $map), JSON_THROW_ON_ERROR);
                        }
                    }
                    if ($table === 'game_versions') {
                        $row['content_hash'] = hash('sha256', $row['definition_json']);
                    }
                    if ($table === 'curriculum_nodes' && $row['parent_id'] !== null) {
                        $parents[$row['id']] = $row['parent_id'];
                        $row['parent_id'] = null;
                    }
                    DB::table('n_'.$table)->insert($row);
                }
                foreach ($parents as $id => $parent) {
                    DB::table('n_'.$table)->where('id', $id)->update(['parent_id' => $parent]);
                }
                if (DB::table($table)->count() !== DB::table('n_'.$table)->count()) {
                    throw new RuntimeException('Row count mismatch for '.$table);
                }
            }

            if ($driver === 'mysql') {
                $renames = [];
                foreach (NumericSchema::TABLES as $table) {
                    $renames[] = "`$table` TO `old_$table`";
                    $renames[] = "`n_$table` TO `$table`";
                }
                DB::statement('RENAME TABLE '.implode(', ', $renames));
            } else {
                foreach (NumericSchema::TABLES as $table) {
                    Schema::rename($table, 'old_'.$table);
                    Schema::rename('n_'.$table, $table);
                }
            }

            // Session payloads contain the previous entity identifiers. Invalidate
            // them rather than risking a previously authenticated wrong account.
            DB::table('sessions')->delete();
            Schema::table('sessions', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->nullable()->change();
            });
        };

        if ($driver === 'sqlite') {
            DB::transaction($migrate);
        } else {
            $migrate();
        }

        Schema::disableForeignKeyConstraints();
        try {
            foreach (NumericSchema::TABLES as $table) {
                Schema::dropIfExists('old_'.$table);
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function translate(mixed $value, array $map): mixed
    {
        if (is_string($value)) {
            return $map[$value] ?? $value;
        }
        if (is_array($value)) {
            return array_map(fn ($entry) => $this->translate($entry, $map), $value);
        }
        if (is_object($value)) {
            $translated = new stdClass;
            foreach (get_object_vars($value) as $key => $entry) {
                $translated->{$map[$key] ?? $key} = $this->translate($entry, $map);
            }

            return $translated;
        }

        return $value;
    }

    public function down(): void
    {
        throw new RuntimeException('Restore the reviewed pre-migration backup instead of discarding newer numeric identifiers.');
    }
};
