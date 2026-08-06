<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\LimitRepository;

/**
 * Re-applies the limit set to values that were already extracted.
 *
 * Used when an analyst corrects the application on the review screen: the
 * measured numbers do not change, only which limits they are judged against, so
 * there is no reason to call the model again (and no reason to pay for it). The
 * recomputed flags are produced by the same rules as the original analysis.
 */
final class ReEvaluator
{
    /** @var callable(string,int):array resolves application+client to a limit set */
    private $limitResolver;

    /**
     * @param null|callable(string,int):array $limitResolver injectable so the
     *        evaluation rules can be tested without a database.
     */
    public function __construct(?callable $limitResolver = null)
    {
        $this->limitResolver = $limitResolver ?? static function (string $app, int $clientId): array {
            return (new LimitRepository())->effective($app, $clientId);
        };
    }

    /**
     * @param array $analysis stored analysis_json, decoded
     * @return array{analysis:array, severity:string} recomputed
     */
    public function forApplication(array $analysis, string $application, int $clientId): array
    {
        $limitSet = ($this->limitResolver)($application, $clientId);

        $worst   = 'normal';
        $flagged = [];
        $counted = 0;

        foreach (['wear_metals', 'contamination', 'fluid_properties', 'additives'] as $group) {
            foreach (($analysis[$group] ?? []) as $i => $row) {
                $param = (string) ($row['parameter'] ?? '');
                if ($param === '') {
                    continue;
                }

                // A row with no numeric value was "not tested" and must stay that
                // way - re-evaluating must never turn a blank into a 0.
                if (!isset($row['value']) || !is_numeric($row['value'])) {
                    continue;
                }

                $value = (float) $row['value'];
                $limit = $limitSet[$param] ?? null;
                $counted++;

                if ($limit === null) {
                    $analysis[$group][$i]['status']      = 'no_limit';
                    $analysis[$group][$i]['caution_at']  = null;
                    $analysis[$group][$i]['critical_at'] = null;
                    continue;
                }

                $status = self::statusFor($value, $limit);

                $analysis[$group][$i]['status']       = $status;
                $analysis[$group][$i]['caution_at']   = $limit['caution_max']  ?? ($limit['caution_min']  ?? null);
                $analysis[$group][$i]['critical_at']  = $limit['critical_max'] ?? ($limit['critical_min'] ?? null);
                $analysis[$group][$i]['limit_source'] = $limit['source'] ?? null;
                $analysis[$group][$i]['unit']         = $row['unit'] ?? ($limit['unit'] ?? '');

                if (in_array($status, ['caution', 'critical'], true)) {
                    $flagged[] = sprintf(
                        '%s (%s %s)',
                        $row['label'] ?? $param,
                        $value,
                        $analysis[$group][$i]['unit']
                    );
                }

                $rank = ['normal' => 0, 'monitor' => 1, 'caution' => 2, 'critical' => 3];
                $cand = ['ok' => 'normal', 'no_limit' => 'normal', 'caution' => 'caution', 'critical' => 'critical'][$status] ?? 'normal';
                if ($rank[$cand] > $rank[$worst]) {
                    $worst = $cand;
                }
            }
        }

        // Same guard as the original analysis: no measurable data is not a clean bill.
        if ($counted === 0 && $worst === 'normal') {
            $worst = 'monitor';
            $analysis['severity_reason'] = 'No measurable results are stored for this sample, '
                . 'so its condition could not be assessed against the ' . $application . ' limits.';
        } elseif ($flagged === []) {
            $analysis['severity_reason'] = 'All measured parameters are within the configured limits '
                . 'for this application. This covers only the parameters the laboratory reported.';
        } else {
            $analysis['severity_reason'] = sprintf(
                'Severity is %s because %d parameter(s) exceeded the limits configured for this '
                . 'application: %s.',
                strtoupper($worst),
                count($flagged),
                implode(', ', array_slice($flagged, 0, 8))
            );
        }

        $analysis['application'] = $application;
        $analysis['severity']    = $worst;
        $analysis['reevaluated'] = date('c');

        return ['analysis' => $analysis, 'severity' => $worst];
    }

    /** Identical rules to AnalysisService::statusFor - kept in step deliberately. */
    private static function statusFor(float $value, array $limit): string
    {
        $direction = (string) ($limit['direction'] ?? 'upper');

        $cMax  = $limit['caution_max']  !== null ? (float) $limit['caution_max']  : null;
        $crMax = $limit['critical_max'] !== null ? (float) $limit['critical_max'] : null;
        $cMin  = $limit['caution_min']  !== null ? (float) $limit['caution_min']  : null;
        $crMin = $limit['critical_min'] !== null ? (float) $limit['critical_min'] : null;

        if ($direction === 'upper') {
            if ($crMax !== null && $value >= $crMax) {
                return 'critical';
            }
            if ($cMax !== null && $value >= $cMax) {
                return 'caution';
            }
            return 'ok';
        }

        if ($direction === 'lower') {
            if ($crMin !== null && $value <= $crMin) {
                return 'critical';
            }
            if ($cMin !== null && $value <= $cMin) {
                return 'caution';
            }
            return 'ok';
        }

        if ($crMin !== null && $value <= $crMin) {
            return 'critical';
        }
        if ($crMax !== null && $value >= $crMax) {
            return 'critical';
        }
        if ($cMin !== null && $value <= $cMin) {
            return 'caution';
        }
        if ($cMax !== null && $value >= $cMax) {
            return 'caution';
        }
        return 'ok';
    }
}
