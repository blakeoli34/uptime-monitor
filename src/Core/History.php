<?php
namespace Core;

/** Daily uptime series for the bar charts. */
class History {
    /**
     * @param array $monitors Rows with id, created_at, todays_uptime, stats_date.
     * @return array monitor id => ['series' => [...], 'average' => ?float, 'tracked' => int]
     */
    public static function daily(array $monitors, int $days): array {
        if (!$monitors) {
            return [];
        }
        $today = Time::today();
        $todayDt = new \DateTimeImmutable($today);
        $dates = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $dates[] = $todayDt->modify("-{$i} days")->format('Y-m-d');
        }

        $ids = array_map(fn($m) => (int)$m['id'], $monitors);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $history = [];
        $rows = Database::getInstance()->query(
            "SELECT monitor_id, date, uptime_percentage FROM daily_uptime
             WHERE monitor_id IN ($placeholders) AND date >= ? AND date < ?",
            array_merge($ids, [$dates[0], $today])
        );
        foreach ($rows as $row) {
            $history[$row['monitor_id']][$row['date']] = (float)$row['uptime_percentage'];
        }

        $out = [];
        foreach ($monitors as $m) {
            $created = Time::localDate($m['created_at']);
            $todayValid = $m['todays_uptime'] !== null
                && ($m['stats_date'] === null || $m['stats_date'] === $today);
            $series = [];
            $sum = 0.0;
            $n = 0;
            foreach ($dates as $date) {
                if ($created && $date < $created) {
                    $series[] = ['date' => $date, 'uptime' => null, 'state' => 'before'];
                    continue;
                }
                $pct = $date === $today
                    ? ($todayValid ? (float)$m['todays_uptime'] : null)
                    : ($history[$m['id']][$date] ?? null);
                $series[] = ['date' => $date, 'uptime' => $pct, 'state' => $pct === null ? 'nodata' : 'ok'];
                if ($pct !== null) {
                    $sum += $pct;
                    $n++;
                }
            }
            $out[(int)$m['id']] = [
                'series' => $series,
                'average' => $n ? $sum / $n : null,
                'tracked' => count(array_filter($series, fn($d) => $d['state'] !== 'before')),
            ];
        }
        return $out;
    }

    /** IDs of monitors inside an active maintenance window right now. */
    /**
     * Hourly response-time points for the last 30 days, plus uptime and
     * average response for 24h / 7d / 30d.
     * @return array ['points' => [...], 'stats' => ['24h' => [...], '7d' => [...], '30d' => [...]]]
     */
    public static function recent(int $monitorId): array {
        $hourly = Database::getInstance()->query(
            "SELECT hour, checks, failures, response_total, response_min, response_max
             FROM monitor_hourly
             WHERE monitor_id = ? AND hour >= UTC_TIMESTAMP() - INTERVAL 30 DAY
             ORDER BY hour ASC",
            [$monitorId]
        )->fetchAll();

        $points = [];
        $now = time();
        $cuts = ['24h' => $now - 86400, '7d' => $now - 7 * 86400, '30d' => 0];
        $agg = ['24h' => [0, 0, 0], '7d' => [0, 0, 0], '30d' => [0, 0, 0]];
        foreach ($hourly as $h) {
            $ts = Time::fromDb($h['hour'])->getTimestamp();
            $checks = (int)$h['checks'];
            $points[] = [
                't' => $ts,
                'avg' => $checks ? (int)round($h['response_total'] / $checks) : null,
                'min' => $h['response_min'] !== null ? (int)$h['response_min'] : null,
                'max' => $h['response_max'] !== null ? (int)$h['response_max'] : null,
                'checks' => $checks,
                'fail' => (int)$h['failures'],
            ];
            foreach ($cuts as $key => $cut) {
                // An hour bucket counts if any part of it falls inside the range.
                if ($ts + 3600 > $cut) {
                    $agg[$key][0] += $checks;
                    $agg[$key][1] += (int)$h['failures'];
                    $agg[$key][2] += (int)$h['response_total'];
                }
            }
        }
        $stats = [];
        foreach ($agg as $key => [$checks, $fails, $total]) {
            $stats[$key] = [
                'uptime' => $checks ? 100 * ($checks - $fails) / $checks : null,
                'response' => $checks ? (int)round($total / $checks) : null,
                'checks' => $checks,
            ];
        }
        return ['points' => $points, 'stats' => $stats];
    }

    public static function inMaintenance(): array {
        return array_map('intval', Database::getInstance()->query(
            "SELECT DISTINCT monitor_id FROM maintenance_windows
             WHERE starts_at <= UTC_TIMESTAMP() AND ends_at > UTC_TIMESTAMP()"
        )->fetchAll(\PDO::FETCH_COLUMN));
    }
}
