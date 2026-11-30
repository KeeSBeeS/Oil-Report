<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\Database;
use App\Services\AnalysisService;
use App\Services\Ai\AiSettings;
use App\Services\Ai\ClaudeJsonModel;

/*
 * Reading lab reports with Claude (Settings → AI for reading lab reports),
 * against a fake Anthropic API that records what the SDK sends.
 */

require_once dirname(__DIR__).'/Support/servers.php';

/**
 * A fake Anthropic API. $mode picks the answer: "ok", "refusal" or "bad-key".
 * Every request is appended to requests.jsonl in $dir.
 */
function fake_anthropic(string $dir, string $mode): string
{
    file_put_contents("$dir/mode", $mode);
    $router = "$dir/anthropic-router.php";
    file_put_contents($router, <<<'PHP'
<?php
$dir = getenv('FAKE_ANTHROPIC_DIR');
$mode = trim((string) file_get_contents("$dir/mode"));
$headers = array_change_key_case(getallheaders(), CASE_LOWER);
$body = (string) file_get_contents('php://input');
file_put_contents("$dir/requests.jsonl", json_encode(['method' => $_SERVER['REQUEST_METHOD'], 'path' => parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH),
    'headers' => $headers, 'body' => json_decode($body, true)]) . "\n", FILE_APPEND);
header('Content-Type: application/json');
if ($mode === 'bad-key') {
    http_response_code(401);
    echo json_encode(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']]);
    return;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/v1/models/')) {
    echo json_encode(['type' => 'model', 'id' => basename($path), 'display_name' => 'Claude', 'created_at' => '2026-01-01T00:00:00Z']);
    return;
}
$request = json_decode($body, true);
$extraction = str_contains((string) $request['system'], 'data extraction engine');
$answer = $extraction
    ? ['lab_name' => 'Example Lab', 'sample_no' => 'L-1', 'sample_date' => '2026-11-01', 'machine_hours' => 12000, 'oil_hours' => 400,
       'oil_type' => '15W-40', 'oil_changed' => false, 'elements' => [['symbol' => 'Fe', 'value' => 150, 'unit' => 'ppm'], ['symbol' => 'Si', 'value' => 4, 'unit' => 'ppm']],
       'fluid_properties' => [], 'particle_count' => null, 'notes_from_lab' => null]
    : ['summary' => 'Iron is high.', 'findings' => [['heading' => 'Wear', 'detail' => 'Iron at 150 ppm.']],
       'recommendations' => [['action' => 'Resample.', 'priority' => 'high']], 'next_sample' => 'In 250 hours.'];
echo json_encode([
    'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => $request['model'],
    'content' => $mode === 'refusal' ? [] : [['type' => 'text', 'text' => json_encode($answer)]],
    'stop_reason' => $mode === 'refusal' ? 'refusal' : 'end_turn', 'stop_sequence' => null,
    'stop_details' => $mode === 'refusal' ? ['type' => 'refusal', 'category' => null, 'explanation' => 'Test refusal.'] : null,
    'usage' => ['input_tokens' => 1200, 'output_tokens' => 300],
]);
PHP);

    return start_server($dir, $router, "$dir/anthropic.log", ['FAKE_ANTHROPIC_DIR' => $dir]);
}

/** @return list<array{method: string, path: string, headers: array, body: ?array}> */
function anthropic_requests(string $dir): array
{
    return array_map(static fn (string $line) => json_decode($line, true),
        array_values(array_filter(explode("\n", (string) @file_get_contents("$dir/requests.jsonl")))));
}

test('schemas are written the way Claude\'s structured outputs take them', function () {
    $schema = ClaudeJsonModel::schema([
        'type' => 'object', 'additionalProperties' => false, 'required' => ['a', 'b', 'c'],
        'properties' => [
            'a' => ['type' => ['string', 'null'], 'description' => 'A name'],
            'b' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['n'],
                'properties' => ['n' => ['type' => ['number', 'null']]]]],
            'c' => ['type' => ['object', 'null'], 'additionalProperties' => false, 'required' => ['x'], 'properties' => ['x' => ['type' => 'string']]],
        ],
    ]);
    assert_same(['anyOf' => [['type' => 'string'], ['type' => 'null']], 'description' => 'A name'], $schema['properties']['a']);
    assert_same(['anyOf' => [['type' => 'number'], ['type' => 'null']]], $schema['properties']['b']['items']['properties']['n']);
    assert_same(['anyOf' => [['type' => 'object', 'additionalProperties' => false, 'required' => ['x'], 'properties' => ['x' => ['type' => 'string']]], ['type' => 'null']]],
        $schema['properties']['c']);
    assert_same(false, str_contains(json_encode($schema), '"type":["'), 'no lists of types are left');
});

test('a lab report is read by Claude with the PDF attached, and rated by the limits', function () {
    if (!class_exists(\Anthropic\Client::class)) {
        skip('The Anthropic SDK is not installed (composer install).');
    }
    use_app('ai_claude');
    $dir = temp_dir('anthropic');
    $api = fake_anthropic($dir, 'ok');
    Config::load(['anthropic' => ['base_url' => $api]] + Config::all());
    file_put_contents(Config::get('paths.uploads') . '/lab-report.pdf', '%PDF-1.4 a lab report');

    $sample = ['id' => 1, 'client_id' => 1, 'application' => 'diesel_engine', 'tag' => 'HT-012', 'component_type' => 'Engine',
        'oil_type' => '15W-40', 'oil_grade' => null, 'extracted_text' => 'Fe 150 ppm, Si 4 ppm', 'stored_name' => 'lab-report.pdf'];
    $out = (new AnalysisService(new ClaudeJsonModel('sk-ant-test', 'claude-opus-5-5')))->analyse($sample);

    assert_same('claude-opus-5-5', $out['model']);
    assert_same(['prompt' => 2400, 'output' => 600], $out['usage'], 'both steps are counted');
    assert_same('Iron is high.', $out['analysis']['summary']);
    $iron = array_values(array_filter($out['analysis']['wear_metals'], static fn ($r) => $r['parameter'] === 'Fe'))[0];
    assert_true(in_array($iron['status'], ['caution', 'critical'], true), 'iron at 150 ppm is rated by the limits, not by the AI');

    [$extraction, $narration] = anthropic_requests($dir);
    assert_same('/v1/messages', $extraction['path']);
    assert_same('Bearer sk-ant-test', $extraction['headers']['authorization'], 'the key from Settings is sent');
    assert_contains('server-side-fallback-2026-07-01', (string) $extraction['headers']['anthropic-beta']);
    assert_same('default', $extraction['body']['fallbacks'], 'a refusal is retried on a substitute model');
    assert_same('claude-opus-5-5', $extraction['body']['model']);
    assert_same(false, array_key_exists('temperature', $extraction['body']), 'no temperature: current Claude models refuse it');
    assert_same('json_schema', $extraction['body']['output_config']['format']['type']);
    assert_same(false, str_contains(json_encode($extraction['body']['output_config']['format']['schema']), '"type":["'));
    $document = $extraction['body']['messages'][0]['content'][0];
    assert_same(['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode('%PDF-1.4 a lab report')], $document['source'],
        'the PDF itself is sent');
    assert_contains('Fe 150 ppm', $extraction['body']['messages'][0]['content'][1]['text'], 'and its text');
    assert_same(1, count($narration['body']['messages'][0]['content']), 'the summary step gets no PDF');
});

test('a scanned report without text is still read by Claude; a refusal and a bad key say what happened', function () {
    if (!class_exists(\Anthropic\Client::class)) {
        skip('The Anthropic SDK is not installed (composer install).');
    }
    use_app('ai_claude_more');
    $dir = temp_dir('anthropic2');
    $api = fake_anthropic($dir, 'ok');
    Config::load(['anthropic' => ['base_url' => $api]] + Config::all());
    file_put_contents(Config::get('paths.uploads') . '/scan.pdf', '%PDF-1.4 a scan');
    $sample = ['id' => 1, 'client_id' => 1, 'application' => 'diesel_engine', 'extracted_text' => '', 'stored_name' => 'scan.pdf'];
    $claude = new ClaudeJsonModel('sk-ant-test', 'claude-opus-5-5');

    $out = (new AnalysisService($claude))->analyse($sample);
    assert_same('Iron is high.', $out['analysis']['summary']);
    assert_contains('no text layer', anthropic_requests($dir)[0]['body']['messages'][0]['content'][1]['text']);

    file_put_contents("$dir/mode", 'refusal');
    assert_throws(fn () => (new AnalysisService($claude))->analyse($sample), 'Claude declined to read this report: Test refusal.');

    file_put_contents("$dir/mode", 'bad-key');
    assert_same('Claude did not accept the API key. Check you copied all of it.', $claude->check());
    file_put_contents("$dir/mode", 'ok');
    assert_same(null, $claude->check(), 'the connection test passes with a good key');
});

test('Settings choose the provider, keep keys out of sight, and default sensibly', function () {
    use_app('ai_settings');
    assert_same('openai', AiSettings::provider(), 'sites from before this setting keep OpenAI');
    assert_same('claude-opus-5-5', AiSettings::claudeModel());
    assert_throws(fn () => AiSettings::make(['ai_provider' => 'anthropic']), 'No Claude API key is saved');
    assert_throws(fn () => AiSettings::make(['ai_provider' => 'openai']), 'No OpenAI API key is saved');
    if (class_exists(\Anthropic\Client::class)) {
        assert_true(AiSettings::make(['ai_provider' => 'anthropic', 'anthropic_api_key' => 'sk-ant-x'])->readsPdfs());
    }
    assert_same('claude-opus-5-5', AiSettings::claudeModel(['anthropic_model' => 'made-up-model']), 'unknown models fall back to the default');
    assert_same('sk-from-settings', AiSettings::openAiKey(['openai_api_key' => 'sk-from-settings']));
});
