<?php

declare(strict_types=1);

namespace App\Shared\Database;

use Illuminate\Database\Query\Builder;

trait StringEntityIds
{
    public function processSelect(Builder $query, $results)
    {
        foreach ($results as $row) {
            foreach ($row as $key => $value) {
                if (is_int($value) && ($key === 'id' || str_ends_with($key, '_id') || $key === 'activated_by')) {
                    $row->$key = (string) $value;
                }
            }
        }

        return $results;
    }
}
