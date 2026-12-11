<?php

declare(strict_types=1);

namespace App\Shared\Database;

use Illuminate\Database\Query\Processors\MySqlProcessor;

final class NumericMysqlProcessor extends MySqlProcessor
{
    use StringEntityIds;
}
