<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Repositories\AssetRepository;
use App\Repositories\LimitRepository;
use RuntimeException;

/**
 * Two-stage analysis pipeline.
 *
 * Stage 1 - EXTRACTION. The model reads the lab PDF text and returns only
 *           the measured values it can actually see, as strict JSON. It is
 *           explicitly forbidden from judging, inferring or filling gaps.
 *
 * Stage 2 - EVALUATION in PHP. We compare every extracted value against the
 *           limits table. All pass/caution/critical flags and the overall
 *           severity are computed in code, never by the model. This is what
 *           makes reports reproducible and defensible.
 *
 * Stage 3 - NARRATION. The model writes the interpretation and recommendations
 *           given the flags we already calculated. It cannot change a flag.
 */
final class AnalysisService
{
    public const PROMPT_VERSION = 'v1.0';

    private string          $provider;
    private LimitRepository $limits;
    private AssetRepository $assets;

    public function __construct()
    {
        // Which AI reads the PDF. The client for the chosen provider is created
        // lazily, so an Anthropic-only install never needs an OpenAI key (and
        // vice versa).
        $this->provider = strtolower((string) Config::get('ai.provider', 'openai'));
        if (!in_array($this->provider, ['openai', 'anthropic'], true)) {
            $this->provider = 'openai';
        }
        $this->limits = new LimitRepository();
        $this->assets = new AssetRepository();
    }

    /** The configured model id, per provider. */
    private function modelId(): string
    {
        return $this->provider === 'anthropic'
            ? (string) Config::get('anthropic.model', 'claude-opus-5')
            : (string) Config::get('openai.model', 'gpt-4o');
    }

    /**
     * One extraction/narration round-trip against whichever provider is
     * configured. Returns the raw JSON text plus token usage, so the two stages
     * don't need to know which service answered.
     *
     * @param string      $system      system prompt
     * @param string      $instruction user text
     * @param ?string     $pdfBytes    raw PDF to attach natively (extraction only)
     * @param array       $schema      JSON schema the reply must satisfy
     * @param string      $schemaName  schema name (OpenAI json_schema)
     * @param float       $temperature sampling temperature
     * @return array{text:string, usage:array{prompt:int,output:int}, model:string}
     */
    private function complete(
        string $system,
        string $instruction,
        ?string $pdfBytes,
        array $schema,
        string $schemaName,
        float $temperature
    ): array {
        $model = $this->modelId();

        if ($this->provider === 'anthropic') {
            $ai = new AnthropicClient();

            // Claude is steered to JSON by instruction rather than a strict
            // schema wire-format, which keeps this working across Claude models
            // without depending on a beta output contract.
            $sys = $system . "\n\nReturn ONLY a single minified JSON object that "
                 . "conforms to this JSON schema. No markdown, no code fences, no "
                 . "commentary:\n" . json_encode($schema, JSON_UNESCAPED_SLASHES);

            $content = [];
            if ($pdfBytes !== null && $pdfBytes !== '') {
                $content[] = AnthropicClient::pdfBlock($pdfBytes);
            }
            $content[] = ['type' => 'text', 'text' => $instruction];

            $response = $ai->messages([
                'model'      => $model,
                'max_tokens' => (int) Config::get('anthropic.max_tokens', 8000),
                'system'     => $sys,
                'messages'   => [['role' => 'user', 'content' => $content]],
            ]);

            return [
                'text'  => self::stripJsonFence(AnthropicClient::textFrom($response)),
                'usage' => AnthropicClient::usageFrom($response),
                'model' => $model,
            ];
        }

        // --- OpenAI (default) ---
        $ai = new OpenAiClient();

        $userContent = $instruction;
        if ($pdfBytes !== null && $pdfBytes !== '') {
            $userContent = [
                ['type' => 'text', 'text' => $instruction],
                [
                    'type' => 'file',
                    'file' => [
                        'filename'  => 'report.pdf',
                        'file_data' => 'data:application/pdf;base64,' . base64_encode($pdfBytes),
                    ],
                ],
            ];
        }

        $response = $ai->chat([
            'model'       => $model,
            'temperature' => $temperature,
            'max_tokens'  => (int) Config::get('openai.max_tokens', 4000),
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => [
                    'name'   => $schemaName,
                    'strict' => true,
                    'schema' => $schema,
                ],
            ],
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user',   'content' => $userContent],
            ],
        ]);

        return [
            'text'  => OpenAiClient::textFrom($response),
            'usage' => OpenAiClient::usageFrom($response),
            'model' => $model,
        ];
    }

    /** Strip a ```json ... ``` fence if a model wrapped its JSON in one. */
    private static function stripJsonFence(string $s): string
    {
        $s = trim($s);
        if (str_starts_with($s, '```')) {
            $s = (string) preg_replace('/^```[a-zA-Z]*\s*/', '', $s);
            $s = (string) preg_replace('/\s*```$/', '', $s);
        }
        // If there is leading/trailing prose, keep only the outermost JSON object.
        $first = strpos($s, '{');
        $last  = strrpos($s, '}');
        if ($first !== false && $last !== false && $last > $first) {
            $s = substr($s, $first, $last - $first + 1);
        }
        return trim($s);
    }

    /**
     * Run the full pipeline for one sample.
     *
     * @param array   $sample  joined sample+asset+client row
     * @param ?string $pdfPath absolute path to the original PDF. When present and
     *                         native-PDF extraction is enabled, the PDF itself is
     *                         sent to the model, which reads graphical lab reports
     *                         (charts, tables rendered as vectors, embedded fonts)
     *                         that plain text extraction cannot recover. The
     *                         pre-extracted text is used as a fallback.
     * @return array{analysis:array, severity:string, raw:string, usage:array, model:string}
     */
    public function analyse(array $sample, ?string $pdfPath = null): array
    {
        $text = (string) ($sample['extracted_text'] ?? '');

        $native = $pdfPath !== null
            && is_file($pdfPath)
            && is_readable($pdfPath)
            && (bool) Config::get('openai.extract_pdf_native', true);

        // We can proceed if we can send the model *something* to read: either the
        // PDF itself, or a usable text layer.
        if (!$native && trim($text) === '') {
            throw new RuntimeException(
                'No text could be read from this PDF and native-PDF extraction is '
                . 'unavailable, so it cannot be analysed. Upload a text-based PDF or '
                . 'enable openai.extract_pdf_native in config.'
            );
        }

        $application = (string) ($sample['application'] ?? 'other');
        $clientId    = (int) $sample['client_id'];
        $model       = $this->modelId();

        // ---------- Stage 1: extraction ----------
        $extraction = $this->extractValues($text, $sample, $model, $native ? $pdfPath : null);

        // ---------- Stage 2: deterministic evaluation ----------
        $limitSet = $this->limits->effective($application, $clientId);
        $evaluated = $this->evaluate($extraction, $limitSet, $sample);

        // ---------- Stage 3: narration ----------
        $narrative = $this->narrate($evaluated, $sample, $model);

        $analysis = [
            'schema_version'  => self::PROMPT_VERSION,
            'generated_at'    => date('c'),
            'application'     => $application,
            'sample'          => $evaluated['sample_meta'],
            'wear_metals'     => $evaluated['wear_metals'],
            'contamination'   => $evaluated['contamination'],
            'fluid_properties'=> $evaluated['fluid_properties'],
            'additives'       => $evaluated['additives'],
            'particle_count'  => $evaluated['particle_count'],
            'severity'        => $evaluated['severity'],
            'severity_reason' => $evaluated['severity_reason'],
            'summary'         => $narrative['summary'] ?? '',
            'findings'        => $narrative['findings'] ?? [],
            'recommendations' => $narrative['recommendations'] ?? [],
            'next_sample'     => $narrative['next_sample'] ?? '',
            'data_gaps'       => $evaluated['data_gaps'],
            'not_tested'      => $evaluated['not_tested'] ?? [],
            // Older columns read out of the same lab PDF. Used for comparison when
            // this is the first sample we hold for the unit.
            'pdf_history'     => $this->normaliseHistory($extraction['previous_samples'] ?? []),
        ];

        return [
            'analysis' => $analysis,
            'severity' => $evaluated['severity'],
            'raw'      => $extraction['_raw'] . "\n\n---NARRATIVE---\n\n" . ($narrative['_raw'] ?? ''),
            'usage'    => [
                'prompt' => ($extraction['_usage']['prompt'] ?? 0) + ($narrative['_usage']['prompt'] ?? 0),
                'output' => ($extraction['_usage']['output'] ?? 0) + ($narrative['_usage']['output'] ?? 0),
            ],
            'model'    => $model,
        ];
    }

    // =================================================================
    // STAGE 1 - EXTRACTION
    // =================================================================

    private function extractValues(string $text, array $sample, string $model, ?string $pdfPath = null): array
    {
        $system = <<<SYS
        You are a data extraction engine for used-oil analysis laboratory reports.

        Your ONLY job is to transcribe measured values that appear in the report.

        Absolute rules:
        - Report a value ONLY if it appears explicitly in the report. Never infer,
          estimate, calculate or remember a value.
        - Many lab reports present results as tables or trend charts with several
          sample dates side by side. Transcribe the MOST RECENT sample (the newest
          date) into the main fields. Put each older column into previous_samples,
          one entry per date, newest first. If the report shows only one sample,
          return previous_samples as an empty array.
        - Capture as MUCH as the report shows for every column, current and
          previous alike: all wear-metal and additive elements, all fluid
          properties, the ISO 4406 cleanliness code, and machine/oil hours (often
          labelled SMR). More retained history means better trending, so never
          drop a column's data just because it is an older sample - fill each
          previous_samples entry as completely as the current one.
        - COLUMN ALIGNMENT IS CRITICAL. These reports are dense grids: each row is
          a parameter and each column is one sample date, so a value's meaning
          depends entirely on which column it sits in. Work column by column, not
          row by row. For the sample you are transcribing, read straight DOWN its
          single column and take only the numbers in that column. Before writing a
          value, re-check that it is horizontally aligned with its parameter's row
          AND vertically under the correct date/sample-number header. Values in a
          row are usually printed oldest-to-newest left-to-right (or the reverse) -
          determine the direction from the date header row first, then keep it
          consistent for every parameter.
        - Anchor each column by BOTH its sample number and its sample date from the
          header. If a column's number or date is unclear, or a value could belong
          to an adjacent column, leave that value out rather than risk placing it
          under the wrong date. A misaligned value is worse than a missing one.
        - Numbers only. Never carry a value sideways from a neighbouring column to
          fill a gap, and never shift a whole row left or right.
        - NEVER output 0 for a parameter that was not measured. Zero is a real
          measured result and means "none detected". If a cell is blank, dashed,
          "n/a", "-", "not tested" or otherwise absent, either omit that parameter
          entirely or set its value to null. Confusing "not tested" with 0 would
          make a badly worn oil look perfect, so this rule is absolute.
        - If a parameter is not present, omit it entirely. Do not guess.
        - Do NOT judge whether a value is good or bad. Do NOT add commentary.
        - Preserve the units exactly as printed. If a unit is absent, set unit to null.
        - Element symbols must use standard notation: Fe, Cu, Pb, Cr, Al, Sn, Ni, Ag,
          Si, Na, K, B, Ca, Mg, Zn, P, Mo, Ba, Ti, V, Mn, Cd, Sb, W.
        - ISO 4406 cleanliness codes must be transcribed in full, e.g. "19/17/14".
        - Dates must be ISO format YYYY-MM-DD. If ambiguous, leave null.

        Return JSON only. No prose, no markdown fences.
        SYS;

        $schema = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['lab_name','sample_no','sample_date','machine_hours','oil_hours',
                           'oil_type','oil_changed','elements','fluid_properties','particle_count',
                           'notes_from_lab','previous_samples'],
            'properties' => [
                'lab_name'      => ['type' => ['string','null']],
                'sample_no'     => ['type' => ['string','null']],
                'sample_date'   => ['type' => ['string','null']],
                'machine_hours' => ['type' => ['number','null']],
                'oil_hours'     => ['type' => ['number','null']],
                'oil_type'      => ['type' => ['string','null']],
                'oil_changed'   => ['type' => ['boolean','null']],
                'elements' => [
                    'type'  => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['symbol','value','unit'],
                        'properties' => [
                            'symbol' => ['type' => 'string'],
                            // Nullable on purpose: a blank/dashed cell must come back as
                            // null, never as 0. Zero is a real measurement.
                            'value'  => ['type' => ['number','null']],
                            'unit'   => ['type' => ['string','null']],
                        ],
                    ],
                ],
                'fluid_properties' => [
                    'type'  => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['parameter','value','unit'],
                        'properties' => [
                            'parameter' => [
                                'type' => 'string',
                                'description' => 'One of: visc40, visc100, vi, tbn, an, water_ppm, water_pct, '
                                    . 'soot_pct, fuel_dilution_pct, oxidation, nitration, sulphation, '
                                    . 'flash_point, bdv_kv, ift_mn_m, rpvot_pct, glycol_pct',
                            ],
                            // Nullable: a parameter the lab did not test must be null,
                            // never 0 (0 would read as a perfect result).
                            'value' => ['type' => ['number','null']],
                            'unit'  => ['type' => ['string','null']],
                        ],
                    ],
                ],
                'particle_count' => [
                    'type' => ['object','null'],
                    'additionalProperties' => false,
                    'required' => ['iso_code','c4','c6','c14'],
                    'properties' => [
                        'iso_code' => ['type' => ['string','null']],
                        'c4'  => ['type' => ['number','null']],
                        'c6'  => ['type' => ['number','null']],
                        'c14' => ['type' => ['number','null']],
                    ],
                ],
                'notes_from_lab' => ['type' => ['string','null']],

                // Lab reports routinely show several sample dates side by side.
                // The newest is transcribed above; the older columns are captured
                // here so a first upload can still be trended and compared.
                'previous_samples' => [
                    'type'  => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['sample_date','machine_hours','oil_hours',
                                       'elements','fluid_properties','particle_count'],
                        'properties' => [
                            'sample_date'   => ['type' => ['string','null']],
                            'machine_hours' => ['type' => ['number','null']],
                            'oil_hours'     => ['type' => ['number','null']],
                            'elements' => [
                                'type'  => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'additionalProperties' => false,
                                    'required' => ['symbol','value'],
                                    'properties' => [
                                        'symbol' => ['type' => 'string'],
                                        'value'  => ['type' => ['number','null']],
                                    ],
                                ],
                            ],
                            'fluid_properties' => [
                                'type'  => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'additionalProperties' => false,
                                    'required' => ['parameter','value'],
                                    'properties' => [
                                        'parameter' => ['type' => 'string'],
                                        'value'     => ['type' => ['number','null']],
                                    ],
                                ],
                            ],
                            'particle_count' => [
                                'type' => ['object','null'],
                                'additionalProperties' => false,
                                'required' => ['iso_code','c4','c6','c14'],
                                'properties' => [
                                    'iso_code' => ['type' => ['string','null']],
                                    'c4'  => ['type' => ['number','null']],
                                    'c6'  => ['type' => ['number','null']],
                                    'c14' => ['type' => ['number','null']],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $context = sprintf(
            "Equipment context (for reference only, do not treat as measured data):\n"
            . "- Unit tag: %s\n- Application: %s\n- Component: %s\n- Oil in service: %s %s\n",
            $sample['tag'] ?? 'unknown',
            $sample['application'] ?? 'unknown',
            $sample['component_type'] ?? 'unknown',
            $sample['oil_type'] ?? '',
            $sample['oil_grade'] ?? ''
        );

        // When the original PDF is available we send it to the model directly -
        // it reads the rendered page (tables and trend charts), which is far more
        // reliable than a text layer garbled by embedded/subset fonts.
        $pdfBytes = null;
        if ($pdfPath !== null && is_file($pdfPath) && is_readable($pdfPath)) {
            $b = (string) file_get_contents($pdfPath);
            if ($b !== '') {
                $pdfBytes = $b;
            }
        }

        if ($pdfBytes !== null) {
            $instruction = $context
                . "\n\nThe laboratory report is attached as a PDF. Read the attached "
                . "document and transcribe the measured values into the required JSON, "
                . "following every rule in the system message.";
            $trimmed = trim($text);
            if ($trimmed !== '' && mb_strlen($trimmed) < 8000) {
                $instruction .= "\n\nFor reference, an automatic text extraction of the "
                    . "same file follows (it may be incomplete or garbled - the attached "
                    . "PDF is authoritative):\n\n" . $trimmed;
            }
        } else {
            $instruction = $context . "\n\nLABORATORY REPORT TEXT:\n\n" . $text;
        }

        $out = $this->complete($system, $instruction, $pdfBytes, $schema, 'lab_extraction', 0.0);

        $raw    = $out['text'];
        $parsed = json_decode($raw, true);

        if (!is_array($parsed)) {
            throw new RuntimeException('The extraction step returned data that could not be read.');
        }

        $parsed['_raw']   = $raw;
        $parsed['_usage'] = $out['usage'];
        return $parsed;
    }

    // =================================================================
    // STAGE 2 - DETERMINISTIC EVALUATION (no model involvement)
    // =================================================================

    /**
     * Compare every extracted value to the limits table.
     * This is the authoritative source of every status flag in the report.
     */
    private function evaluate(array $extraction, array $limitSet, array $sample): array
    {
        $wearMetals    = [];
        $contamination = [];
        $additives     = [];
        $fluidProps    = [];
        $dataGaps      = [];
        $notTested     = [];   // reported blank by the lab - never treated as 0

        $worst = 'normal';

        // ---- elements ----
        foreach (($extraction['elements'] ?? []) as $el) {
            if (!isset($el['symbol']) || trim((string) $el['symbol']) === '') {
                continue;
            }
            $symbol = trim((string) $el['symbol']);

            // A missing value is NOT zero. Record it as not tested and move on,
            // so an incomplete report can never present as a healthy oil.
            if (!array_key_exists('value', $el) || $el['value'] === null || $el['value'] === '') {
                $notTested[] = ElementInfo::name($symbol) . ' (' . $symbol . ')';
                continue;
            }
            if (!is_numeric($el['value'])) {
                $notTested[] = ElementInfo::name($symbol) . ' (' . $symbol . ')';
                continue;
            }

            $value  = (float) $el['value'];
            $limit  = $limitSet[$symbol] ?? null;

            $row = [
                'parameter'      => $symbol,
                'label'          => ElementInfo::name($symbol),
                'value'          => $value,
                'unit'           => $el['unit'] ?? ($limit['unit'] ?? 'ppm'),
                'caution_at'     => $limit['caution_max']  ?? null,
                'critical_at'    => $limit['critical_max'] ?? null,
                'status'         => 'ok',
                'limit_source'   => $limit['source'] ?? null,
                'probable_source'=> ElementInfo::source($symbol, (string) ($sample['application'] ?? 'other')),
            ];

            if ($limit !== null) {
                $row['status'] = $this->statusFor($value, $limit);
            } else {
                $row['status'] = 'no_limit';
                $dataGaps[] = "No limit is configured for {$symbol} on this application.";
            }

            $worst = $this->escalate($worst, $row['status']);

            $category = $limit['category'] ?? ElementInfo::category($symbol);
            if ($category === 'contaminant') {
                $contamination[] = $row;
            } elseif ($category === 'additive') {
                $additives[] = $row;
            } else {
                $wearMetals[] = $row;
            }
        }

        // ---- fluid properties ----
        foreach (($extraction['fluid_properties'] ?? []) as $fp) {
            if (!isset($fp['parameter']) || trim((string) $fp['parameter']) === '') {
                continue;
            }
            $param = trim((string) $fp['parameter']);

            // Same rule as elements: absent means not tested, not zero.
            if (!array_key_exists('value', $fp) || $fp['value'] === null || $fp['value'] === ''
                || !is_numeric($fp['value'])) {
                $notTested[] = ElementInfo::propertyName($param);
                continue;
            }

            $value = (float) $fp['value'];
            $limit = $limitSet[$param] ?? null;

            $row = [
                'parameter'   => $param,
                'label'       => ElementInfo::propertyName($param),
                'value'       => $value,
                'unit'        => $fp['unit'] ?? ($limit['unit'] ?? ''),
                'caution_at'  => $limit['caution_max']  ?? ($limit['caution_min']  ?? null),
                'critical_at' => $limit['critical_max'] ?? ($limit['critical_min'] ?? null),
                'status'      => 'ok',
                'limit_source'=> $limit['source'] ?? null,
            ];

            if ($limit !== null) {
                $row['status'] = $this->statusFor($value, $limit);
            } else {
                $row['status'] = 'no_limit';
            }

            $worst = $this->escalate($worst, $row['status']);

            // Water and fuel dilution read as contamination, not fluid condition.
            if (in_array($param, ['water_ppm','water_pct','fuel_dilution_pct','soot_pct','glycol_pct'], true)) {
                $contamination[] = $row;
            } else {
                $fluidProps[] = $row;
            }
        }

        // ---- particle count / ISO 4406 ----
        $particle = null;
        $pc = $extraction['particle_count'] ?? null;
        if (is_array($pc) && !empty($pc['iso_code'])) {
            $particle = [
                'iso_code' => (string) $pc['iso_code'],
                'c4'       => $pc['c4']  ?? null,
                'c6'       => $pc['c6']  ?? null,
                'c14'      => $pc['c14'] ?? null,
                'standard' => 'ISO 4406:2021',
            ];
        }

        // ---- data gaps ----
        if (empty($extraction['elements'])) {
            $dataGaps[] = 'No elemental (spectrometric) results were found in this report.';
        }
        if (empty($extraction['fluid_properties'])) {
            $dataGaps[] = 'No fluid property results (viscosity, TBN/AN, water) were found.';
        }
        if (($sample['application'] ?? 'other') === 'other') {
            $dataGaps[] = 'The asset application is not set, so generic limits were used. '
                        . 'Assign the correct application for accurate limits.';
        }
        if ($notTested !== []) {
            $notTested = array_values(array_unique($notTested));
            $dataGaps[] = 'The laboratory reported no result for: '
                . implode(', ', array_slice($notTested, 0, 25))
                . (count($notTested) > 25 ? ', and others' : '')
                . '. These were left out of the assessment - they are NOT zero, and the '
                . 'condition rating below cannot account for them.';
        }

        // If nothing measurable came back, the oil must NOT be rated clean. An
        // absence of results is not evidence of good condition, so refuse to
        // report 'normal' and force a review instead.
        $evaluatedCount = count($wearMetals) + count($contamination)
                        + count($fluidProps) + count($additives);
        $insufficient   = ($evaluatedCount === 0);

        if ($insufficient && $worst === 'normal') {
            $worst = 'monitor';
        }

        $reason = $this->severityReason(
            $worst,
            array_merge($wearMetals, $contamination, $fluidProps),
            $insufficient
        );

        return [
            'sample_meta' => [
                'lab_name'      => $extraction['lab_name']      ?? $sample['lab_name'] ?? null,
                'sample_no'     => $extraction['sample_no']     ?? $sample['lab_sample_no'] ?? null,
                'sample_date'   => $extraction['sample_date']   ?? $sample['sample_date'] ?? null,
                'machine_hours' => $extraction['machine_hours'] ?? $sample['machine_hours'] ?? null,
                'oil_hours'     => $extraction['oil_hours']     ?? $sample['oil_hours'] ?? null,
                'oil_type'      => $extraction['oil_type']      ?? $sample['oil_type'] ?? null,
                'oil_changed'   => $extraction['oil_changed']   ?? (bool) ($sample['oil_changed'] ?? false),
                'lab_notes'     => $extraction['notes_from_lab'] ?? null,
            ],
            'wear_metals'      => $wearMetals,
            'contamination'    => $contamination,
            'additives'        => $additives,
            'fluid_properties' => $fluidProps,
            'particle_count'   => $particle,
            'severity'         => $worst,
            'severity_reason'  => $reason,
            'data_gaps'        => array_values(array_unique($dataGaps)),
            'not_tested'       => array_values(array_unique($notTested)),
        ];
    }

    /** Compare one value against one limit row. */
    private function statusFor(float $value, array $limit): string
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

        // band: needs a reference (new oil) value which we do not reliably have,
        // so we only flag when explicit bounds are configured.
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

    /** Roll a per-parameter status into the overall report severity. */
    private function escalate(string $current, string $status): string
    {
        $rank = ['normal' => 0, 'monitor' => 1, 'caution' => 2, 'critical' => 3];
        $map  = ['ok' => 'normal', 'no_limit' => 'normal', 'caution' => 'caution', 'critical' => 'critical'];
        $candidate = $map[$status] ?? 'normal';

        return $rank[$candidate] > $rank[$current] ? $candidate : $current;
    }

    /**
     * Shape the older columns from the lab PDF like an analysis, so TrendService
     * can compare against them. These are historical readings used only to show
     * movement - they are not re-judged against limits.
     *
     * @param array $raw previous_samples from the extraction
     * @return array<int,array<string,mixed>>
     */
    private function normaliseHistory(array $raw): array
    {
        $out = [];

        foreach ($raw as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $wear = [];
            foreach (($entry['elements'] ?? []) as $el) {
                if (!isset($el['symbol']) || !isset($el['value']) || !is_numeric($el['value'])) {
                    continue;   // blank stays blank, never 0
                }
                $sym    = trim((string) $el['symbol']);
                $wear[] = [
                    'parameter' => $sym,
                    'label'     => ElementInfo::name($sym),
                    'value'     => (float) $el['value'],
                    'unit'      => 'ppm',
                    'status'    => 'ok',
                ];
            }

            $fluid = [];
            foreach (($entry['fluid_properties'] ?? []) as $fp) {
                if (!isset($fp['parameter']) || !isset($fp['value']) || !is_numeric($fp['value'])) {
                    continue;
                }
                $p       = trim((string) $fp['parameter']);
                $fluid[] = [
                    'parameter' => $p,
                    'label'     => ElementInfo::propertyName($p),
                    'value'     => (float) $fp['value'],
                    'unit'      => '',
                    'status'    => 'ok',
                ];
            }

            // Particle count / ISO 4406 cleanliness for this older column.
            $particle = null;
            $pc = $entry['particle_count'] ?? null;
            if (is_array($pc) && !empty($pc['iso_code'])) {
                $particle = [
                    'iso_code' => (string) $pc['iso_code'],
                    'c4'       => $pc['c4']  ?? null,
                    'c6'       => $pc['c6']  ?? null,
                    'c14'      => $pc['c14'] ?? null,
                    'standard' => 'ISO 4406:2021',
                ];
            }

            if ($wear === [] && $fluid === [] && $particle === null) {
                continue;
            }

            $out[] = [
                'sample_date'      => $entry['sample_date'] ?? null,
                'machine_hours'    => (isset($entry['machine_hours']) && is_numeric($entry['machine_hours'])) ? (float) $entry['machine_hours'] : null,
                'oil_hours'        => (isset($entry['oil_hours']) && is_numeric($entry['oil_hours'])) ? (float) $entry['oil_hours'] : null,
                'wear_metals'      => $wear,
                'fluid_properties' => $fluid,
                'contamination'    => [],
                'additives'        => [],
                'particle_count'   => $particle,
            ];
        }

        return $out;
    }

    private function severityReason(string $severity, array $rows, bool $insufficient = false): string
    {
        if ($insufficient) {
            return 'No measurable results could be read from this report, so the oil\'s '
                 . 'condition could NOT be assessed. This is not a clean result: it means '
                 . 'there is no data. Check the source PDF and re-run the analysis, or '
                 . 'capture the results manually before releasing this report.';
        }

        $flagged = array_filter($rows, static fn(array $r): bool => in_array($r['status'], ['caution','critical'], true));

        if ($severity === 'normal' || $flagged === []) {
            return 'All measured parameters are within the configured limits for this application. '
                 . 'This covers only the parameters the laboratory actually reported.';
        }

        $names = array_map(
            static fn(array $r): string => sprintf('%s (%s %s)', $r['label'], $r['value'], $r['unit']),
            $flagged
        );

        return sprintf(
            'Severity is %s because %d parameter(s) exceeded configured limits: %s.',
            strtoupper($severity),
            count($flagged),
            implode(', ', array_slice($names, 0, 8))
        );
    }

    // =================================================================
    // STAGE 3 - NARRATION
    // =================================================================

    private function narrate(array $evaluated, array $sample, string $model): array
    {
        $system = <<<SYS
        You are a certified lubrication analyst (MLA II / OMA I level) writing the
        interpretation section of a used-oil analysis report for a maintenance team.

        You are given results that have ALREADY been evaluated against the client's
        configured limits. The status flags and the overall severity are final.

        Absolute rules:
        - NEVER contradict, re-rate or second-guess a status flag or the severity.
          If a value is flagged 'ok', do not call it elevated. If the severity is
          'normal', do not write an alarming summary.
        - Only discuss parameters that appear in the data given to you.
        - Do not invent values, limits, trends or history that are not provided.
        - Anything listed under not_tested was NOT measured. Never describe it as
          zero, normal, low or acceptable. If not_tested is non-empty, say plainly
          that the assessment is limited to the parameters actually reported.
        - Where a wear metal is flagged, explain the likely component source for
          this application, and state it as a possibility, not a diagnosis.
        - Recommendations must be specific and actionable for a maintenance planner
          (e.g. "resample at 250 hours", "inspect the air intake for leaks",
          "check the oil cooler for internal leakage"). Avoid vague advice.
        - Write in clear, plain professional English. No marketing language.
        - Reference standards only where relevant: ISO 4406:2021 for cleanliness,
          ASTM D445 viscosity, ASTM D2896 TBN, ASTM D664 AN, ASTM D6304 water,
          ASTM D7720 for limit derivation.

        Return JSON only. No prose, no markdown fences.
        SYS;

        $schema = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['summary','findings','recommendations','next_sample'],
            'properties' => [
                'summary' => [
                    'type' => 'string',
                    'description' => 'Two to four sentences stating the overall condition and the single most important issue, consistent with the given severity.',
                ],
                'findings' => [
                    'type'  => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['heading','detail'],
                        'properties' => [
                            'heading' => ['type' => 'string'],
                            'detail'  => ['type' => 'string'],
                        ],
                    ],
                ],
                'recommendations' => [
                    'type'  => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['action','priority'],
                        'properties' => [
                            'action'   => ['type' => 'string'],
                            'priority' => ['type' => 'string', 'enum' => ['immediate','high','routine','monitor']],
                        ],
                    ],
                ],
                'next_sample' => [
                    'type' => 'string',
                    'description' => 'Recommended resampling interval, e.g. "Resample at the next 250-hour service."',
                ],
            ],
        ];

        $payload = [
            'equipment' => [
                'tag'          => $sample['tag'] ?? null,
                'application'  => $sample['application'] ?? 'other',
                'component'    => $sample['component_type'] ?? null,
                'manufacturer' => $sample['manufacturer'] ?? null,
                'model'        => $sample['model'] ?? null,
                'oil'          => trim(($sample['oil_type'] ?? '') . ' ' . ($sample['oil_grade'] ?? '')),
            ],
            'sample'           => $evaluated['sample_meta'],
            'severity'         => $evaluated['severity'],
            'severity_reason'  => $evaluated['severity_reason'],
            'wear_metals'      => $evaluated['wear_metals'],
            'contamination'    => $evaluated['contamination'],
            'fluid_properties' => $evaluated['fluid_properties'],
            'additives'        => $evaluated['additives'],
            'particle_count'   => $evaluated['particle_count'],
            'data_gaps'        => $evaluated['data_gaps'],
            'not_tested'       => $evaluated['not_tested'] ?? [],
        ];

        $instruction = "EVALUATED RESULTS:\n\n"
            . json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $temperature = (float) Config::get('openai.temperature', 0.2);
        $out  = $this->complete($system, $instruction, null, $schema, 'oil_narrative', $temperature);
        $raw  = $out['text'];
        $parsed = json_decode($raw, true);

        if (!is_array($parsed)) {
            // Narration is non-critical; degrade gracefully rather than failing the job.
            return [
                'summary'         => $evaluated['severity_reason'],
                'findings'        => [],
                'recommendations' => [],
                'next_sample'     => '',
                '_raw'            => $raw,
                '_usage'          => $out['usage'],
            ];
        }

        $parsed['_raw']   = $raw;
        $parsed['_usage'] = $out['usage'];
        return $parsed;
    }
}
