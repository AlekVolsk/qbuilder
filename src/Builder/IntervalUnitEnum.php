<?php

declare(strict_types=1);

namespace QBuilder\Builder;

use QBuilder\Exceptions\InvalidQueryException;
use QBuilder\QbConsts;

/**
 * @internal
 */
enum IntervalUnitEnum: string
{
    case Year = QbConsts::INTERVAL_YEAR;
    case Month = QbConsts::INTERVAL_MONTH;
    case Week = QbConsts::INTERVAL_WEEK;
    case Day = QbConsts::INTERVAL_DAY;
    case Hour = QbConsts::INTERVAL_HOUR;
    case Minute = QbConsts::INTERVAL_MINUTE;
    case Second = QbConsts::INTERVAL_SECOND;

    public static function weeksToDays(int $weeks): int
    {
        if ($weeks > intdiv(PHP_INT_MAX, 7) || $weeks < intdiv(PHP_INT_MIN, 7)) {
            throw new InvalidQueryException('Week interval exceeds the integer range in days');
        }

        return $weeks * 7;
    }
}
