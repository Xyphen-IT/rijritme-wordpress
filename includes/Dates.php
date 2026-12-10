<?php

namespace Rijritme;

/** Dutch day and month names, independent of the site language (all visitor text is Dutch). */
final class Dates
{
    private const DAYS = ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'];

    private const MONTHS = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];

    /** "2026-12-15" → "dinsdag 15 december"; '' for anything else. */
    public static function day(string $date): string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return '';
        }

        $weekday = (int) gmdate('w', gmmktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]));

        return self::DAYS[$weekday].' '.(int) $m[3].' '.self::MONTHS[(int) $m[2] - 1];
    }

    /** "dinsdag 15 december om 10:00". */
    public static function moment(string $date, string $time): string
    {
        $day = self::day($date);

        return $day === '' ? '' : sprintf(__('%1$s om %2$s', 'rijritme'), $day, $time);
    }
}
