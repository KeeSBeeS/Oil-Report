<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\Database;
use App\Repositories\ReportRepository;
use App\Services\ReportLetterhead;
use App\Services\ReportRenderer;
use App\Updates\Migrator;

/*
 * The oil analysis report on the letterhead, laid out like the RapidX
 * ViscoPen reports. Needs MySQL (settings and reports live there); the PDF
 * checks also need mPDF (composer install).
 */

/**
 * Point the application at a fresh, migrated database and temporary storage.
 * Returns the connection.
 */
function use_app(string $suffix): PDO
{
    [$db, $pdo] = fresh_database($suffix);
    $storage = temp_dir("storage-$suffix");
    $paths = ['storage' => $storage];
    foreach (['uploads', 'reports', 'letterhead', 'logs', 'sessions'] as $folder) {
        mkdir($paths[$folder] = "$storage/$folder");
    }
    Config::load(['app' => ['name' => 'Oil Analysis Reports', 'key' => 'test'], 'db' => $db, 'paths' => $paths]);
    (new ReflectionProperty(Database::class, 'pdo'))->setValue(null, null);
    (new Migrator(Database::pdo(), OAR_TEST_ROOT.'/database'))->run();

    return $pdo;
}

function set_setting(string $key, string $value): void
{
    Database::execute('INSERT INTO settings (key_name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$key, $value]);
}

/**
 * A released report in the database for the seeded demo client, made from the sample analysis.
 */
function stored_report(): array
{
    $sample = ReportRenderer::sampleReport();
    $assetId = Database::insert("INSERT INTO assets (client_id, tag, manufacturer, model, application) VALUES (1, 'HT-012', 'Caterpillar', '777G', 'diesel_engine')");
    $sampleId = Database::insert("INSERT INTO samples (client_id, asset_id, original_name, stored_name, lab_name, status) VALUES (1, ?, 'lab.pdf', 'x.pdf', 'Example Laboratory', 'analysed')", [$assetId]);
    $reportId = Database::insert("INSERT INTO reports (sample_id, client_id, report_no, severity, analysis_json, status, reviewed_by, reviewed_at, released_at)
        VALUES (?, 1, 'OA-1001', 'critical', ?, 'released', 1, NOW(), NOW())", [$sampleId, $sample['analysis_json']]);

    return (new ReportRepository())->find($reportId, null);
}

test('the letterhead migration carries over company details a site entered, not the placeholders', function () {
    $pdo = use_app('letterhead_seed');
    assert_same([], ReportLetterhead::values() === ReportLetterhead::DEFAULTS ? [] : ['not defaults'], 'a fresh install uses the standard details');

    [, $pdo] = fresh_database('letterhead_custom');
    $migrator = new Migrator($pdo, OAR_TEST_ROOT.'/database');
    $migrator->runSqlFile(OAR_TEST_ROOT.'/database/schema.sql');
    $migrator->runSqlFile(OAR_TEST_ROOT.'/database/seed.sql');
    $pdo->exec("UPDATE settings SET value = 'Acme Lubrication' WHERE key_name = 'company_name'");
    $pdo->exec("INSERT INTO settings (key_name, value) VALUES ('report_phone', '011 000 0000')");
    $migrator->run();

    $settings = $pdo->query('SELECT key_name, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    assert_same('Acme Lubrication', $settings['report_company'], 'the company name carries over');
    assert_same('011 000 0000', $settings['report_phone'], 'a value already set is never overwritten');
    assert_true(!isset($settings['report_email']), 'the seed\'s placeholder email does not carry over');
    assert_same(['0001_initial_schema', '0002_report_letterhead'], $migrator->ran());
});

test('the report is laid out like the ViscoPen report, on the letterhead from Settings', function () {
    use_app('report_html');
    $report = stored_report();
    $html = (new ReportRenderer())->html($report);

    $standard = ReportLetterhead::dataUri(ReportLetterhead::STANDARD_IMAGE);
    assert_contains('<img src="'.$standard.'"', $html, 'the standard letterhead across the top');
    foreach (['Oil analysis report', 'Report no. OA-1001', 'Critical', 'Immediate action required.', '1 critical · 1 caution',
        'Reviewed by System Administrator', 'Demo Client (Pty) Ltd', 'Caterpillar 777G', 'Within limits', 'What to do next',
        'ISO-Reliability Partners', 'Unit C7 & C8 MotorCity Germiston', 'Tel 010 449 6414', 'info@iiso.co.za'] as $text) {
        assert_contains(htmlspecialchars($text, ENT_QUOTES), $html);
    }
    assert_same(0, substr_count($html, 'Soot <span class="sym">'), 'a name is not repeated as its symbol');
    assert_same(0, substr_count($html, 'yateks'), 'no Yateks Africa details: the letterhead is ISO-Reliability Partners\'');
    assert_contains('info@iiso.co.za</td>', $html, 'no website is shown while none is set');

    // Settings change the footer; empty fields fall back to the standard details.
    set_setting('report_company', 'Acme Lubrication');
    set_setting('report_phone', '');
    set_setting('report_website', 'www.example.co.za');
    $html = (new ReportRenderer())->html($report);
    assert_contains('Acme Lubrication', $html);
    assert_contains('Tel 010 449 6414', $html);
    assert_contains('info@iiso.co.za&nbsp;&nbsp;·&nbsp;&nbsp;www.example.co.za', $html, 'a website set in Settings is shown');

    // The standard letterhead (2200 x 300 px) spans the page width.
    assert_contains('style="width:182mm;height:24.82mm;"', $html);

    // A company letterhead uploaded in Settings replaces the standard one; any shape is fitted inside 182 x 32 mm.
    $dir = (string) Config::get('paths.letterhead');
    imagejpeg(imagecreatetruecolor(600, 600), "$dir/company-letterhead-test.jpg");
    ReportLetterhead::useUploaded('company-letterhead-test.jpg');
    $html = (new ReportRenderer())->html($report);
    assert_contains('<img src="'.ReportLetterhead::dataUri("$dir/company-letterhead-test.jpg").'" alt="" style="width:32mm;height:32mm;">', $html,
        'a square letterhead is 32 mm high, not the width of the page');
    ReportLetterhead::removeUploaded();
    assert_same(false, is_file("$dir/company-letterhead-test.jpg"), 'removing it deletes the file');

    // A client's own images never replace the letterhead (a square logo once filled most of page 1). Their
    // letterhead image is shown next to the title when they have no logo, fitted inside 45 x 14 mm.
    imagepng(imagecreatetruecolor(800, 800), "$dir/client-1-letterhead-test.png");
    Database::execute("UPDATE clients SET letterhead_path = 'client-1-letterhead-test.png' WHERE id = 1");
    $html = (new ReportRenderer())->html((new ReportRepository())->find((int) $report['id'], null));
    assert_contains('<img src="'.$standard.'" alt="" style="width:182mm;height:24.82mm;">', $html, 'the letterhead is still the standard one');
    assert_contains('<img src="'.ReportLetterhead::dataUri("$dir/client-1-letterhead-test.png").'" alt="" style="width:14mm;height:14mm;">', $html,
        'the client\'s square image is small, next to the title');
    imagepng(imagecreatetruecolor(900, 300), "$dir/client-1-logo-test.png");
    Database::execute("UPDATE clients SET logo_path = 'client-1-logo-test.png' WHERE id = 1");
    $html = (new ReportRenderer())->html((new ReportRepository())->find((int) $report['id'], null));
    assert_contains('<img src="'.ReportLetterhead::dataUri("$dir/client-1-logo-test.png").'" alt="" style="width:42mm;height:14mm;">', $html,
        'the client\'s logo is used when they have one');
    assert_same(0, substr_count($html, ReportLetterhead::dataUri("$dir/client-1-letterhead-test.png")), 'and their letterhead image is not');
});

test('the result band never says "within limits" for results without limits', function () {
    use_app('report_band');
    $report = stored_report();
    $analysis = json_decode((string) $report['analysis_json'], true);
    $render = static function (array $statuses) use ($report, $analysis): string {
        foreach (['wear_metals', 'contamination', 'fluid_properties', 'additives'] as $group) {
            $analysis[$group] = [];
        }
        foreach ($statuses as $i => $status) {
            $analysis['wear_metals'][] = ['parameter' => "X$i", 'label' => "Metal $i", 'value' => 1, 'unit' => 'ppm', 'status' => $status];
        }

        $html = (new ReportRenderer())->html(['analysis_json' => json_encode($analysis)] + $report);
        // Only the band's note, not the summary or findings text.
        preg_match('#<td class="chips"[^>]*>(.*?)</td>#s', $html, $match);

        return trim(preg_replace('/\s+/', ' ', strip_tags(explode('<br>', $match[1] ?? '')[0])));
    };

    assert_same('No limits set', $render(['no_limit', 'no_limit', 'no_limit']));
    assert_same('All within limits', $render(['ok', 'ok']));
    assert_same('2 within limits · 1 without limits', $render(['ok', 'ok', 'no_limit']));
    assert_same('1 critical · 1 caution · 2 without limits', $render(['critical', 'caution', 'no_limit', 'no_limit']));
    assert_same(0, substr_count($render(['no_limit']), 'within limits'), 'never "within limits" without limits');
});

test('a cached PDF is made again when the letterhead or the report changes', function () {
    use_app('report_cache');
    $report = stored_report();
    $name = (new ReportRenderer())->fileName($report);
    assert_true((bool) preg_match('/^OA-1001-\d+-[0-9a-f]{10}\.pdf$/', $name), $name);
    assert_same($name, (new ReportRenderer())->fileName($report), 'stable while nothing changes');

    set_setting('report_company', 'Acme Lubrication');
    $afterLetterhead = (new ReportRenderer())->fileName($report);
    assert_true($afterLetterhead !== $name, 'the letterhead changed');
    assert_true((new ReportRenderer())->fileName(['updated_at' => '2030-01-01 00:00:00'] + $report) !== $afterLetterhead, 'the report changed');
});

test('the PDF has the footer on every page and a continued header after the first', function () {
    use_app('report_pdf');
    if (!class_exists(\Mpdf\Mpdf::class)) {
        skip('mPDF is not installed (composer install).');
    }
    $renderer = new ReportRenderer();
    $pages = static fn (string $pdf): int => preg_match_all('#/Type\s*/Page[^s]#', $pdf);

    $sample = ReportRenderer::sampleReport();
    assert_same(2, $pages($renderer->pdfBytes($sample)), 'the sample report fits on two pages');

    // Three times as many values: the tables continue on further pages instead of being cut.
    $analysis = json_decode($sample['analysis_json'], true);
    foreach (['wear_metals', 'contamination', 'fluid_properties', 'additives'] as $group) {
        $analysis[$group] = array_merge($analysis[$group], $analysis[$group], $analysis[$group]);
    }
    assert_same(3, $pages($renderer->pdfBytes(['analysis_json' => json_encode($analysis)] + $sample)));

    $html = $renderer->html($sample, true, true);
    assert_contains('<htmlpagefooter name="footer">', $html);
    assert_contains('Page {PAGENO} of {nbpg}', $html);
    assert_contains('Oil analysis report (continued)', $html);
    assert_contains('@page :first { margin-top: 9mm; header: _blank; footer: html_footer; }', $html);
    assert_same(0, substr_count($html, '@media'), 'no @media rules: mPDF turns them into blank pages');

    $path = $renderer->toPdf(stored_report());
    assert_same("%PDF", (string) file_get_contents($path, false, null, 0, 4));
});
