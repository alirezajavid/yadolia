<?php

declare(strict_types=1);

namespace App\Shared\Database;

use Illuminate\Database\Query\Processors\SQLiteProcessor;

final class NumericSqliteProcessor extends SQLiteProcessor
{
    use StringEntityIds;
}
