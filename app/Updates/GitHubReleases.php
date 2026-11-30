<?php
declare(strict_types=1);

namespace App\Updates;

use RuntimeException;

/**
 * Reads releases from the GitHub repository and downloads them.
 *
 * A token is optional while the repository is public, but recommended:
 * without one GitHub allows 60 requests an hour per IP address, and on
 * shared hosting that address is shared with every other site on the server.
 */
final class GitHubReleases
{
    private const ZIP_PREFIX = 'oil-report-';

    public function __construct(
        private readonly string $apiUrl,
        private readonly string $repository,
        private readonly ?string $token,
    ) {
        Server::loadTools();
    }

    public function repository(): string
    {
        return $this->repository;
    }

    public function hasToken(): bool
    {
        return $this->token !== null && $this->token !== '';
    }

    /**
     * Check a token can read the repository. Returns a problem, or null if it works.
     */
    public function checkToken(string $token): ?string
    {
        try {
            $status = $this->fetch($this->api("repos/{$this->repository}"), 'application/vnd.github+json', $token)['status'];
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }

        return match (true) {
            $status >= 200 && $status < 300 => null,
            $status === 401 => 'GitHub did not accept this token. Check you copied all of it.',
            $status === 403, $status === 404 => "This token can't see {$this->repository}. Give it read access to that repository.",
            default => "GitHub answered with an error ($status). Try again in a minute.",
        };
    }

    /**
     * Published releases that have a release zip and checksum, newest first.
     *
     * @return list<Release>
     */
    public function all(): array
    {
        $response = $this->fetch($this->api("repos/{$this->repository}/releases?per_page=20"), 'application/vnd.github+json', $this->token);
        if ($response['status'] !== 200) {
            throw new RuntimeException($this->problem($response['status'], 'Could not read releases from GitHub'));
        }
        $items = json_decode($response['body'], true);
        if (! is_array($items)) {
            throw new RuntimeException('GitHub sent an answer that is not a list of releases. Try again later.');
        }

        $releases = [];
        foreach ($items as $item) {
            $tag = $item['tag_name'] ?? null;
            if (! empty($item['draft']) || ! empty($item['prerelease']) || ! oar_valid_version($tag)) {
                continue;
            }
            $assets = [];
            foreach ($item['assets'] ?? [] as $asset) {
                $assets[(string) ($asset['name'] ?? '')] = $asset;
            }
            $zip = $assets[self::ZIP_PREFIX."$tag.zip"] ?? null;
            $checksum = $assets[self::ZIP_PREFIX."$tag.zip.sha256"] ?? null;
            if ($zip && $checksum) {
                $releases[] = new Release($tag, (string) ($item['body'] ?? ''), $item['published_at'] ?? null, (string) $zip['url'], (string) $checksum['url']);
            }
        }
        usort($releases, fn (Release $a, Release $b) => version_compare(ltrim($b->version, 'v'), ltrim($a->version, 'v')));

        return $releases;
    }

    public function latest(): ?Release
    {
        return $this->all()[0] ?? null;
    }

    public function find(string $version): ?Release
    {
        foreach ($this->all() as $release) {
            if ($release->version === $version) {
                return $release;
            }
        }

        return null;
    }

    /**
     * Download a release's zip into $directory and verify it against its
     * checksum. Returns the zip's path.
     */
    public function download(Release $release, string $directory): string
    {
        is_dir($directory) || mkdir($directory, 0750, true);
        $zip = "$directory/".self::ZIP_PREFIX."{$release->version}.zip";

        $checksum = $this->asset($release->checksumUrl, null, 30);
        $this->asset($release->zipUrl, $zip, 300);
        $expected = strtok($checksum, " \t\n");

        // GitHub answers with the file's description (JSON) unless asked for the file itself.
        $isZip = file_get_contents($zip, false, null, 0, 4) === "PK\x03\x04";
        if (! $isZip || ! preg_match('/^[0-9a-f]{64}$/', (string) $expected)) {
            @unlink($zip);
            throw new RuntimeException("GitHub sent something other than the release files for {$release->version}. Try again later.");
        }

        if (! hash_equals((string) $expected, (string) hash_file('sha256', $zip))) {
            @unlink($zip);
            throw new RuntimeException("The download of {$release->version} is damaged (checksum mismatch). Try again.");
        }

        return $zip;
    }

    /**
     * Fetch a release file's bytes, into $sink if given. GitHub serves them
     * only when application/octet-stream is the sole type asked for, by
     * redirecting to a storage host; the token is never sent there.
     */
    private function asset(string $url, ?string $sink, int $timeout): string
    {
        $response = $this->fetch($url, 'application/octet-stream', $this->token, $timeout, $sink, false);
        if ($response['status'] >= 300 && $response['status'] < 400 && $response['location']) {
            $response = $this->fetch($response['location'], 'application/octet-stream', null, $timeout, $sink, true);
        }
        if ($response['status'] !== 200) {
            if ($sink !== null) {
                @unlink($sink);
            }
            throw new RuntimeException($this->problem($response['status'], 'Could not download the release from GitHub'));
        }

        return $response['body'];
    }

    private function problem(int $status, string $what): string
    {
        return match (true) {
            ($status === 403 || $status === 429) && ! $this->hasToken() => "$what: GitHub's limit for requests without a token was reached. Add a GitHub token on this page.",
            $status === 401 => "$what: GitHub did not accept the saved token. Save a new one on this page.",
            $status === 404 && ! $this->hasToken() => "$what ($status). If the repository is private, add a GitHub token on this page.",
            default => "$what ($status). Check the GitHub token on this page, or try again in a minute.",
        };
    }

    private function api(string $path): string
    {
        return rtrim($this->apiUrl, '/').'/'.$path;
    }

    /**
     * One request. The Accept header is set exactly once.
     *
     * @return array{status: int, body: string, location: ?string}
     */
    private function fetch(string $url, string $accept, ?string $token, int $timeout = 20, ?string $sink = null, bool $follow = true): array
    {
        if (! function_exists('curl_init')) {
            throw new RuntimeException('The PHP "curl" extension is not enabled. Turn it on in DirectAdmin\'s PHP settings.');
        }

        $headers = ['Accept: '.$accept, 'X-GitHub-Api-Version: 2022-11-28'];
        if ($token !== null && $token !== '') {
            $headers[] = 'Authorization: Bearer '.$token;
        }
        // Plain http only for a local test server; GitHub itself is always https.
        $protocols = str_starts_with($this->apiUrl, 'http://') ? CURLPROTO_HTTP | CURLPROTO_HTTPS : CURLPROTO_HTTPS;

        $handle = curl_init($url);
        $file = null;
        $options = [
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'Oil-Report-Updater',
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => $follow,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => $protocols,
            CURLOPT_REDIR_PROTOCOLS => $protocols,
        ];
        if ($sink !== null) {
            $file = fopen($sink, 'wb');
            if ($file === false) {
                throw new RuntimeException("Could not write $sink.");
            }
            $options[CURLOPT_FILE] = $file;
        } else {
            $options[CURLOPT_RETURNTRANSFER] = true;
        }
        curl_setopt_array($handle, $options);

        $body = curl_exec($handle);
        $error = curl_error($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $location = curl_getinfo($handle, CURLINFO_REDIRECT_URL) ?: null;
        curl_close($handle);
        if ($file !== null) {
            fclose($file);
        }

        if ($body === false) {
            throw new RuntimeException('Could not reach GitHub: '.$error);
        }

        return ['status' => $status, 'body' => $sink === null ? (string) $body : '', 'location' => $location];
    }
}
