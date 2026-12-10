<?php
namespace Core;

/**
 * Single place for timezone handling.
 *
 * Rules:
 *  - The database connection runs with time_zone = '+00:00', so every TIMESTAMP value
 *    read from MySQL is a UTC string ("Y-m-d H:i:s").
 *  - Day boundaries ("today", the 90-day bars) use the app timezone (TIMEZONE in .env).
 *  - Views call these helpers instead of `new DateTime(...)` so nothing depends on
 *    php.ini's date.timezone.
 */
class Time {
    private static ?\DateTimeZone $tz = null;
    private static ?\DateTimeZone $utc = null;

    public static function tz(): \DateTimeZone {
        if (self::$tz === null) {
            $name = Config::get('app.timezone') ?: 'America/Detroit';
            try {
                self::$tz = new \DateTimeZone($name);
            } catch (\Exception $e) {
                self::$tz = new \DateTimeZone('America/Detroit');
            }
        }
        return self::$tz;
    }

    public static function utc(): \DateTimeZone {
        return self::$utc ??= new \DateTimeZone('UTC');
    }

    /** Parse a UTC timestamp string from the database. */
    public static function fromDb(?string $value): ?\DateTimeImmutable {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($value, self::utc());
        } catch (\Exception $e) {
            return null;
        }
    }

    /** Format a UTC DB timestamp in the app timezone. */
    public static function format(?string $utcValue, string $format = 'n/j/Y g:ia'): string {
        $dt = self::fromDb($utcValue);
        return $dt ? $dt->setTimezone(self::tz())->format($format) : '';
    }

    /** ISO-8601 with the app timezone's offset, for API output. */
    public static function iso(?string $utcValue): ?string {
        $dt = self::fromDb($utcValue);
        return $dt ? $dt->setTimezone(self::tz())->format(\DateTimeInterface::ATOM) : null;
    }

    /** Local calendar date (Y-m-d) of a UTC DB timestamp. */
    public static function localDate(?string $utcValue): ?string {
        $dt = self::fromDb($utcValue);
        return $dt ? $dt->setTimezone(self::tz())->format('Y-m-d') : null;
    }

    /** Today's date (Y-m-d) in the app timezone. */
    public static function today(): string {
        return (new \DateTimeImmutable('now', self::tz()))->format('Y-m-d');
    }

    /** Fraction of the local day that has elapsed (0..1), DST-aware. */
    public static function dayElapsedFraction(): float {
        $now = new \DateTimeImmutable('now', self::tz());
        $start = $now->setTime(0, 0);
        $end = $start->modify('+1 day');
        $len = $end->getTimestamp() - $start->getTimestamp();
        return $len > 0 ? ($now->getTimestamp() - $start->getTimestamp()) / $len : 0.0;
    }

    /** Seconds elapsed since a UTC DB timestamp. */
    public static function secondsSince(?string $utcValue): ?int {
        $dt = self::fromDb($utcValue);
        return $dt ? max(0, time() - $dt->getTimestamp()) : null;
    }

    /** Human duration, e.g. "3 days, 1 hour". */
    public static function duration(?int $seconds, bool $allowJustNow = true): string {
        if ($seconds === null) {
            return 'unknown';
        }
        $seconds = max(0, $seconds);
        if ($seconds < 30 && $allowJustNow) {
            return 'just now';
        }

        $plural = fn(int $n, string $unit) => $n . ' ' . $unit . ($n === 1 ? '' : 's');

        $minutes = intdiv($seconds, 60);
        $hours = intdiv($minutes, 60);
        $days = intdiv($hours, 24);
        $months = intdiv($days, 30);
        $years = intdiv($months, 12);

        if ($years > 0) {
            return $plural($years, 'year') . ', ' . $plural($months % 12, 'month');
        }
        if ($months > 0) {
            return $plural($months, 'month') . ', ' . $plural($days % 30, 'day');
        }
        if ($days > 0) {
            return $plural($days, 'day') . ', ' . $plural($hours % 24, 'hour');
        }
        if ($hours > 0) {
            return $plural($hours, 'hour') . ', ' . $plural($minutes % 60, 'minute');
        }
        if ($minutes > 0) {
            return $plural($minutes, 'minute');
        }
        return $plural($seconds, 'second');
    }

    /** Human duration since a UTC DB timestamp. */
    public static function since(?string $utcValue, bool $allowJustNow = true): string {
        return self::duration(self::secondsSince($utcValue), $allowJustNow);
    }

    /** Parse a datetime-local form value (app timezone) into a UTC DB string. */
    public static function parseLocal(?string $value): ?string {
        $value = trim((string)$value);
        if ($value === '') {
            return null;
        }
        foreach (['Y-m-d\\TH:i', 'Y-m-d\\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $format) {
            $dt = \DateTimeImmutable::createFromFormat('!' . $format, $value, self::tz());
            if ($dt !== false) {
                return $dt->setTimezone(self::utc())->format('Y-m-d H:i:s');
            }
        }
        return null;
    }

    /** A UTC DB timestamp as a datetime-local input value in the app timezone. */
    public static function toLocalInput(?string $utcValue): string {
        return self::format($utcValue, 'Y-m-d\\TH:i');
    }

    /** Short timezone label, e.g. "EST". */
    public static function tzLabel(): string {
        return (new \DateTimeImmutable('now', self::tz()))->format('T');
    }
}
