<?php
declare(strict_types=1);

/*
 * Helpers for the end-to-end tests: PHP's built-in web server standing in
 * for the hosting, a fake GitHub API, a small browser and stand-in releases.
 */

function free_port(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $name = (string) stream_socket_get_name($socket, false);
    fclose($socket);

    return (int) substr((string) strrchr($name, ':'), 1);
}

/**
 * Start `php -S` serving $docroot through $router. Returns its base URL.
 *
 * @param  array<string, string>  $env
 */
function start_server(string $docroot, string $router, string $log, array $env = []): string
{
    $port = free_port();
    $process = proc_open(
        [PHP_BINARY, '-d', 'opcache.enable_cli=0', '-S', "127.0.0.1:$port", '-t', $docroot, $router],
        [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
        $pipes,
        $docroot,
        array_merge(getenv(), ['no_proxy' => '127.0.0.1,localhost', 'NO_PROXY' => '127.0.0.1,localhost'], $env),
    );
    if (! is_resource($process)) {
        throw new RuntimeException('Could not start the PHP web server.');
    }
    $GLOBALS['cleanups'][] = static function () use ($process): void {
        proc_terminate($process);
        proc_close($process);
    };

    for ($i = 0; $i < 100; $i++) {
        $connection = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);
        if ($connection) {
            fclose($connection);

            return "http://127.0.0.1:$port";
        }
        usleep(50000);
    }
    throw new RuntimeException("The PHP web server on port $port did not start:\n".file_get_contents($log));
}

/**
 * The web folder's router: real files are served as they are (recovery.php,
 * the setup file, assets), everything else goes to index.php, as the
 * .htaccess rewrite rules do on the hosting.
 */
function web_router(string $dir): string
{
    $router = "$dir/web-router.php";
    file_put_contents($router, <<<'PHP'
<?php
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/' && is_file($_SERVER['DOCUMENT_ROOT'].$path)) {
    return false;
}
require $_SERVER['DOCUMENT_ROOT'].'/index.php';
PHP);

    return $router;
}

/**
 * A fake GitHub API serving the release zips in $releasesDir. It accepts
 * only the token "good-token", redirects asset downloads to a storage path
 * like GitHub does, and logs whether a token was sent there.
 */
function fake_github(string $dir, string $releasesDir): string
{
    $router = "$dir/github-router.php";
    file_put_contents($router, <<<'PHP'
<?php
$releases = getenv('FAKE_GITHUB_RELEASES');
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$headers = array_change_key_case(getallheaders(), CASE_LOWER);
$auth = $headers['authorization'] ?? null;
$base = 'http://'.$_SERVER['HTTP_HOST'];
$json = function (int $status, $body): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body);
};
if ($auth !== null && $auth !== 'Bearer good-token') {
    $json(401, ['message' => 'Bad credentials']);
    return;
}
if ($path === '/repos/KeeSBeeS/Oil-Report') {
    $auth === null ? $json(401, ['message' => 'Requires authentication']) : $json(200, ['full_name' => 'KeeSBeeS/Oil-Report']);
    return;
}
if ($path === '/repos/KeeSBeeS/Oil-Report/releases') {
    $list = [];
    foreach (glob("$releases/oil-report-v*.zip") as $zip) {
        $tag = substr(basename($zip, '.zip'), strlen('oil-report-'));
        $list[] = ['tag_name' => $tag, 'draft' => false, 'prerelease' => false, 'body' => "Notes for $tag",
            'published_at' => '2026-11-30T00:00:00Z', 'assets' => [
                ['name' => basename($zip), 'url' => "$base/assets/".basename($zip)],
                ['name' => basename($zip).'.sha256', 'url' => "$base/assets/".basename($zip).'.sha256'],
            ]];
    }
    $json(200, $list);
    return;
}
if (str_starts_with($path, '/assets/')) {
    if (($headers['accept'] ?? '') !== 'application/octet-stream') {
        $json(200, ['name' => basename($path)]);
        return;
    }
    header('Location: '.$base.'/storage/'.basename($path), true, 302);
    return;
}
if (str_starts_with($path, '/storage/') && is_file("$releases/".basename($path))) {
    file_put_contents("$releases/downloads.log", basename($path).' '.($auth === null ? 'no-token' : 'TOKEN-SENT')."\n", FILE_APPEND);
    header('Content-Type: application/octet-stream');
    readfile("$releases/".basename($path));
    return;
}
$json(404, ['message' => 'Not Found']);
PHP);

    return start_server($releasesDir, $router, "$dir/github.log", ['FAKE_GITHUB_RELEASES' => $releasesDir]);
}

/**
 * A stand-in release zip of this checkout (without vendor/), as
 * scripts/build-release.sh would build it. $change may alter the files.
 */
function build_release_zip(string $version, string $outDir, ?callable $change = null): string
{
    $stage = "$outDir/stage-$version/oil-report-$version";
    foreach (['app', 'cron', 'database', 'installer', 'public_html'] as $folder) {
        oar_setup_copy_tree(OAR_TEST_ROOT."/$folder", "$stage/$folder");
    }
    @unlink("$stage/app/config.php");
    file_put_contents("$stage/VERSION", ltrim($version, 'v')."\n");
    if ($change) {
        $change($stage);
    }

    $zipPath = "$outDir/oil-report-$version.zip";
    $zip = new ZipArchive();
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $root = dirname($stage);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS)) as $file) {
        $zip->addFile($file->getPathname(), substr($file->getPathname(), strlen($root) + 1));
    }
    $zip->close();
    file_put_contents("$zipPath.sha256", hash_file('sha256', $zipPath).'  '.basename($zipPath)."\n");
    remove_tree(dirname($stage));

    return $zipPath;
}

/**
 * A browser with cookies that follows redirects on request.
 */
final class Browser
{
    /** @var array<string, string> */
    private array $cookies = [];

    public string $csrf = '';

    public function __construct(private readonly string $base)
    {
    }

    /**
     * @return array{status: int, headers: array<string, string>, body: string, url: string}
     */
    public function get(string $path, bool $follow = true): array
    {
        return $this->request('GET', $path, [], $follow);
    }

    /**
     * Post a form, with the form token from the last page.
     *
     * @param  array<string, string>  $data
     * @return array{status: int, headers: array<string, string>, body: string, url: string}
     */
    public function post(string $path, array $data = [], bool $follow = true): array
    {
        return $this->request('POST', $path, $data + ['_csrf' => $this->csrf], $follow);
    }

    /**
     * @param  array<string, string>  $data
     * @return array{status: int, headers: array<string, string>, body: string, url: string}
     */
    private function request(string $method, string $path, array $data, bool $follow): array
    {
        for ($hops = 0; $hops < 10; $hops++) {
            $headers = [];
            $handle = curl_init($this->base.$path);
            curl_setopt_array($handle, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 120,
                CURLOPT_USERAGENT => 'oar-e2e-browser',
                CURLOPT_PROXY => '',
                CURLOPT_HTTPHEADER => $this->cookies ? ['Cookie: '.http_build_query($this->cookies, '', '; ')] : [],
                CURLOPT_HEADERFUNCTION => function ($handle, string $line) use (&$headers): int {
                    if (str_contains($line, ':')) {
                        [$name, $value] = explode(':', $line, 2);
                        $name = strtolower(trim($name));
                        $value = trim($value);
                        if ($name === 'set-cookie') {
                            [$pair] = explode(';', $value, 2);
                            [$cookie, $cookieValue] = array_pad(explode('=', $pair, 2), 2, '');
                            $cookieValue === '' || str_contains($value, 'expires=Thu, 01 Jan 1970') || str_contains($value, 'Max-Age=0')
                                ? $this->forget($cookie) : $this->cookies[$cookie] = urldecode($cookieValue);
                        }
                        $headers[$name] = $value;
                    }

                    return strlen($line);
                },
            ]);
            if ($method === 'POST') {
                curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($data));
            }
            $body = curl_exec($handle);
            if ($body === false) {
                throw new RuntimeException("$method $path failed: ".curl_error($handle));
            }
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            curl_close($handle);

            if (preg_match('/name="_csrf" value="([^"]+)"/', (string) $body, $match)) {
                $this->csrf = html_entity_decode($match[1]);
            }
            if (! $follow || $status < 300 || $status >= 400 || empty($headers['location'])) {
                return ['status' => $status, 'headers' => $headers, 'body' => (string) $body, 'url' => $path];
            }
            $location = $headers['location'];
            $path = str_starts_with($location, $this->base) ? substr($location, strlen($this->base)) : $location;
            $method = 'GET';
            $data = [];
        }
        throw new RuntimeException("Too many redirects from $path.");
    }

    private function forget(string $cookie): void
    {
        unset($this->cookies[$cookie]);
    }
}
