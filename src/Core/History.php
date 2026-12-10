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
    public static function inMaintenance(): array {
        return array_map('intval', Database::getInstance()->query(
            "SELECT DISTINCT monitor_id FROM maintenance_windows
             WHERE starts_at <= UTC_TIMESTAMP() AND ends_at > UTC_TIMESTAMP()"
        )->fetchAll(\PDO::FETCH_COLUMN));
    }
}
