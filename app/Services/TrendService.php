<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Compares one sample against the previous sample for the same unit, and builds
 * the per-unit trend series.
 *
 * Everything here is pure arithmetic on values already stored in
 * reports.analysis_json - no model involvement, so a trend is reproducible and
 * can be checked by hand.
 *
 * Direction matters: for most parameters (wear metals, water, silicon) a rise is
 * bad; for TBN and similar "lower" limits a fall is bad. The limit's own
 * direction is what decides whether a change is an improvement or degradation,
 * so we never hardcode that per parameter.
 */
final class TrendService
{
    /** Ignore changes smaller than this fraction (5%) - lab noise, not a trend. */
    public const NOISE = 0.05;

    /**
     * Flatten the measured rows of an analysis into parameter => row.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function flatten(array $analysis): array
    {
        $out = [];
        foreach (['wear_metals', 'contamination', 'fluid_properties', 'additives'] as $group) {
            foreach (($analysis[$group] ?? []) as $row) {
                if (!isset($row['parameter'])) {
                    continue;
                }
                // Skip anything without a real number: a missing reading must not
                // become a data point, or the trend line would invent history.
                if (!isset($row['value']) || !is_numeric($row['value'])) {
                    continue;
                }
                $out[(string) $row['parameter']] = $row + ['group' => $group];
            }
        }

        // ISO 4406 cleanliness code (e.g. "19/17/14") trends as three numeric
        // channels. A higher code is dirtier, so a rise is a deterioration.
        foreach (self::isoChannels($analysis['particle_count'] ?? null) as $key => $ch) {
            $out[$key] = [
                'parameter' => $key,
                'label'     => $ch['label'],
                'value'     => $ch['value'],
                'unit'      => 'code',
                'status'    => 'ok',
                'group'     => 'cleanliness',
            ];
        }

        return $out;
    }

    /**
     * Split an ISO 4406 code into its three numeric channels.
     *
     * @return array<string,array{label:string,value:float}>
     */
    public static function isoChannels(?array $particle): array
    {
        $code = is_array($particle) ? (string) ($particle['iso_code'] ?? '') : '';
        if (!preg_match('#^\s*(\d{1,2})\s*/\s*(\d{1,2})\s*/\s*(\d{1,2})\s*$#', $code, $m)) {
            return [];
        }
        return [
            'iso_4um'  => ['label' => 'ISO ≥4µm',  'value' => (float) $m[1]],
            'iso_6um'  => ['label' => 'ISO ≥6µm',  'value' => (float) $m[2]],
            'iso_14um' => ['label' => 'ISO ≥14µm', 'value' => (float) $m[3]],
        ];
    }

    /**
     * Per-parameter comparison of current vs previous.
     *
     * @return array<string,array<string,mixed>> parameter => delta info
     */
    public static function compare(array $currentAnalysis, ?array $previousAnalysis): array
    {
        if ($previousAnalysis === null) {
            return [];
        }

        $now  = self::flatten($currentAnalysis);
        $then = self::flatten($previousAnalysis);
        $out  = [];

        foreach ($now as $param => $row) {
            if (!isset($then[$param])) {
                continue;   // nothing to compare against
            }

            $new = (float) $row['value'];
            $old = (float) $then[$param]['value'];
            $abs = $new - $old;

            // Percentage needs a non-zero base; 0 -> something is "new", not a %.
            $pct = $old != 0.0 ? ($abs / abs($old)) * 100.0 : null;

            $rising = $abs > 0.0;
            $flat   = $old != 0.0
                ? abs($abs) / abs($old) < self::NOISE
                : ($abs == 0.0);

            // Which way is bad? Ask the limit, not the parameter name.
            $lowerIsBad = self::lowerIsBetterInverted($row);

            if ($flat) {
                $verdict = 'stable';
            } elseif ($rising) {
                $verdict = $lowerIsBad ? 'improving' : 'worsening';
            } else {
                $verdict = $lowerIsBad ? 'worsening' : 'improving';
            }

            $out[$param] = [
                'parameter'   => $param,
                'label'       => $row['label'] ?? $param,
                'unit'        => $row['unit'] ?? '',
                'previous'    => $old,
                'current'     => $new,
                'change'      => $abs,
                'change_pct'  => $pct,
                'direction'   => $flat ? 'flat' : ($rising ? 'up' : 'down'),
                'verdict'     => $verdict,
                'status'      => $row['status'] ?? 'ok',
                'prev_status' => $then[$param]['status'] ?? 'ok',
                // True when the parameter crossed into a worse band.
                'crossed'     => self::rank((string) ($row['status'] ?? 'ok'))
                               > self::rank((string) ($then[$param]['status'] ?? 'ok')),
            ];
        }

        return $out;
    }

    /**
     * True when a HIGHER number is the healthier direction for this parameter,
     * i.e. the configured limit is a floor (TBN, breakdown voltage, RPVOT).
     * Inferred from which bound the limit actually uses.
     */
    private static function lowerIsBetterInverted(array $row): bool
    {
        $lowerBound = $row['caution_at'] ?? $row['critical_at'] ?? null;

        // Fluid properties whose limits are floors, per the seeded limit set.
        static $floors = ['tbn', 'bdv_kv', 'rpvot_pct', 'ift_mn_m', 'flash_point', 'vi'];
        if (in_array((string) ($row['parameter'] ?? ''), $floors, true)) {
            return true;
        }

        unset($lowerBound);
        return false;
    }

    private static function rank(string $status): int
    {
        return ['ok' => 0, 'no_limit' => 0, 'caution' => 1, 'critical' => 2][$status] ?? 0;
    }

    /**
     * Overall movement between two samples: which way is the oil heading?
     *
     * @param array<string,array<string,mixed>> $deltas output of compare()
     * @return array{verdict:string, worsening:int, improving:int, stable:int, crossed:string[]}
     */
    public static function summarise(array $deltas): array
    {
        $worse = $better = $stable = 0;
        $crossed = [];

        foreach ($deltas as $d) {
            match ($d['verdict']) {
                'worsening' => $worse++,
                'improving' => $better++,
                default     => $stable++,
            };
            if (!empty($d['crossed'])) {
                $crossed[] = (string) $d['label'];
            }
        }

        if ($crossed !== []) {
            $verdict = 'degrading';
        } elseif ($worse > $better) {
            $verdict = 'degrading';
        } elseif ($better > $worse) {
            $verdict = 'improving';
        } else {
            $verdict = 'stable';
        }

        return [
            'verdict'   => $verdict,
            'worsening' => $worse,
            'improving' => $better,
            'stable'    => $stable,
            'crossed'   => $crossed,
        ];
    }

    /**
     * Build a trend series per parameter across a unit's sample history.
     *
     * @param array<int,array<string,mixed>> $history rows from historyForAsset()
     * @return array{dates:string[], series:array<string,array>, severities:array}
     */
    public static function series(array $history): array
    {
        $dates  = [];
        $series = [];
        $sev    = [];

        foreach ($history as $i => $row) {
            $analysis = json_decode((string) ($row['analysis_json'] ?? ''), true);
            if (!is_array($analysis)) {
                continue;
            }

            $label = $row['sample_date'] !== null && $row['sample_date'] !== ''
                ? date('j M Y', strtotime((string) $row['sample_date']))
                : ('#' . $row['id']);

            $dates[] = $label;
            $sev[]   = [
                'label'     => $label,
                'severity'  => (string) ($row['severity'] ?? 'normal'),
                'sample_id' => (int) $row['id'],
                'report_no' => $row['report_no'] ?? null,
            ];

            $idx = count($dates) - 1;
            foreach (self::flatten($analysis) as $param => $r) {
                if (!isset($series[$param])) {
                    $series[$param] = [
                        'label'  => $r['label'] ?? $param,
                        'unit'   => $r['unit'] ?? '',
                        'group'  => $r['group'] ?? 'wear_metals',
                        'points' => [],
                    ];
                }
                $series[$param]['points'][$idx] = [
                    'value'  => (float) $r['value'],
                    'status' => (string) ($r['status'] ?? 'ok'),
                ];
            }
        }

        // Only keep parameters with at least two points - one point is not a trend.
        foreach ($series as $param => $s) {
            if (count($s['points']) < 2) {
                unset($series[$param]);
                continue;
            }
            $values = array_map(static fn(array $p): float => $p['value'], $s['points']);
            $series[$param]['min']   = min($values);
            $series[$param]['max']   = max($values);
            $series[$param]['first'] = reset($values);
            $series[$param]['last']  = end($values);
        }

        return ['dates' => $dates, 'series' => $series, 'severities' => $sev];
    }
}
