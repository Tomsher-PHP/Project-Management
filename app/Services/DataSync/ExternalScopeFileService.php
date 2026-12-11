<?php

namespace App\Services\DataSync;

use App\Models\Attachment;
use App\Models\Project;
use App\Services\AttachmentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Symfony\Component\Mime\MimeTypes;
use Throwable;

class ExternalScopeFileService
{
    public const CONNECT_TIMEOUT_SECONDS = 10;
    public const DOWNLOAD_TIMEOUT_SECONDS = 30;
    public const MAX_REDIRECTS = 3;
    public const MAX_FILE_SIZE_KB = 1048576; // 1 GB (matches ProjectFileRequest)
    public const MAX_FILE_SIZE_BYTES = self::MAX_FILE_SIZE_KB * 1024;
    public const ALLOWED_MIMES_RULE = 'pdf,xls,xlsx,doc,docx,ppt,pptx,jpg,jpeg,png,webp';

    protected string $filesystemDisk;

    public function __construct(
        protected AttachmentService $attachmentService
    ) {
        $this->filesystemDisk = env('FILESYSTEM_DISK', 'public');
    }

    /**
     * Download and store external scope files for a project.
     *
     * @param  Project  $project
     * @param  array<int, string>  $urls
     * @return array{stored: array<int, Attachment>, skipped: array<int, string>, warnings: array<int, string>}
     */
    public function syncForProject(Project $project, array $urls): array
    {
        $stored = [];
        $skipped = [];
        $warnings = [];

        if (empty($urls)) {
            return [
                'stored' => $stored,
                'skipped' => $skipped,
                'warnings' => $warnings,
            ];
        }

        $seenNormalized = [];

        foreach ($urls as $rawUrl) {
            if (! is_string($rawUrl)) {
                continue;
            }

            $normalizedUrl = self::normalizeUrl($rawUrl);
            if ($normalizedUrl === '' || isset($seenNormalized[$normalizedUrl])) {
                continue;
            }
            $seenNormalized[$normalizedUrl] = true;

            // Duplicate prevention for repeated API requests
            if ($this->attachmentExistsForUrl($project, $normalizedUrl)) {
                $skipped[] = $normalizedUrl;
                continue;
            }

            $tempPath = null;

            try {
                $download = $this->downloadSafely($normalizedUrl);
                $tempPath = $download['temp_path'];

                $mimeType = $this->detectMimeType($tempPath);
                $originalName = $this->resolveOriginalFilename(
                    $download['final_url'],
                    $download['content_disposition'],
                    $mimeType
                );

                $uploadedFile = new UploadedFile(
                    $tempPath,
                    $originalName,
                    $mimeType,
                    null,
                    true
                );

                $fileValidator = Validator::make(
                    ['file' => $uploadedFile],
                    ['file' => ['file', 'mimes:' . self::ALLOWED_MIMES_RULE, 'max:' . self::MAX_FILE_SIZE_KB]]
                );

                if ($fileValidator->fails()) {
                    throw new RuntimeException($fileValidator->errors()->first('file'));
                }

                $directory = 'project_files/' . $project->project_code;
                $attachment = $this->attachmentService->upload(
                    $uploadedFile,
                    $directory,
                    $project,
                    $this->filesystemDisk,
                    'public',
                    false,
                    Project::CAT_EXTERNAL_SCOPEFILES,
                    false,
                    null,
                    $normalizedUrl
                );

                if (! $attachment) {
                    throw new RuntimeException('Failed to store downloaded file in configured storage.');
                }

                $stored[] = $attachment;
            } catch (Throwable $e) {
                Log::warning('Failed to process external scope file URL.', [
                    'project_id' => $project->id,
                    'project_code' => $project->project_code,
                    'url' => $normalizedUrl,
                    'error' => $e->getMessage(),
                ]);

                $warnings[] = "Failed to download external scope file '{$normalizedUrl}': {$e->getMessage()}";
            } finally {
                if ($tempPath !== null && is_file($tempPath)) {
                    @unlink($tempPath);
                }
            }
        }

        return [
            'stored' => $stored,
            'skipped' => $skipped,
            'warnings' => $warnings,
        ];
    }

    /**
     * Normalize URL for consistent comparison and duplicate detection.
     */
    public static function normalizeUrl(string $url): string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return '';
        }

        $parts = parse_url($trimmed);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return $trimmed;
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $userInfo = '';
        if (isset($parts['user'])) {
            $userInfo = $parts['user'] . (isset($parts['pass']) ? ':' . $parts['pass'] : '') . '@';
        }
        $path = $parts['path'] ?? '';
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';
        $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';

        return "{$scheme}://{$userInfo}{$host}{$port}{$path}{$query}{$fragment}";
    }

    /**
     * Perform static validation of URL format, HTTPS scheme, and obvious unsafe hosts/IPs.
     */
    public static function validateStaticUrlSafety(string $url): ?string
    {
        $trimmed = trim($url);
        if ($trimmed === '' || preg_match('/[\x00-\x1F\x7F\s]/', $trimmed)) {
            return 'The external scope file URL must be a valid HTTPS URL.';
        }

        if (filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return 'The external scope file URL must be a valid HTTPS URL.';
        }

        $parts = parse_url($trimmed);
        if ($parts === false) {
            return 'The external scope file URL must be a valid HTTPS URL.';
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https') {
            return 'The external scope file URL must use the HTTPS scheme.';
        }

        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        if ($host === '') {
            return 'The external scope file URL must contain a valid host.';
        }

        if (self::isDisallowedHostName($host)) {
            return 'The external scope file URL points to a disallowed host.';
        }

        $bareHost = trim($host, '[]');
        if (filter_var($bareHost, FILTER_VALIDATE_IP) !== false && ! self::isPublicIp($bareHost)) {
            return 'The external scope file URL points to a disallowed IP address.';
        }

        return null;
    }

    /**
     * Check if a host name is an internal/local/metadata hostname.
     */
    public static function isDisallowedHostName(string $host): bool
    {
        $normalized = strtolower(rtrim(trim($host), '.'));

        $blockedExact = [
            'localhost',
            'localhost.localdomain',
            'ip6-localhost',
            'ip6-loopback',
            'metadata',
            'metadata.google.internal',
            'metadata.azure.internal',
        ];

        if (in_array($normalized, $blockedExact, true)) {
            return true;
        }

        foreach (['.localhost', '.local', '.internal', '.localdomain'] as $suffix) {
            if (str_ends_with($normalized, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check whether an IP address is a public routable IP (blocks private, loopback, link-local, CGNAT, reserved).
     */
    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        // Check IPv4-mapped IPv6 (e.g. ::ffff:127.0.0.1)
        if (str_starts_with(strtolower($ip), '::ffff:')) {
            $mappedV4 = substr($ip, 7);
            if (filter_var($mappedV4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                return self::isPublicIp($mappedV4);
            }
        }

        // Additional explicit IPv4 CIDR blocks (CGNAT 100.64.0.0/10, 0.0.0.0/8, multicast 224.0.0.0/4)
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);
            if ($long === false) {
                return false;
            }

            $blockedRanges = [
                ['0.0.0.0', '0.255.255.255'],
                ['100.64.0.0', '100.127.255.255'],
                ['169.254.0.0', '169.254.255.255'],
                ['224.0.0.0', '255.255.255.255'],
            ];

            foreach ($blockedRanges as [$start, $end]) {
                $startLong = ip2long($start);
                $endLong = ip2long($end);
                if ($long >= $startLong && $long <= $endLong) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Check whether an active external scope attachment already exists for this project and URL.
     */
    protected function attachmentExistsForUrl(Project $project, string $normalizedUrl): bool
    {
        return Attachment::query()
            ->where('link_id', $project->id)
            ->where('link_type', Project::class)
            ->where('category', Project::CAT_EXTERNAL_SCOPEFILES)
            ->where('source_url_hash', hash('sha256', $normalizedUrl))
            ->whereNull('deleted_at')
            ->exists();
    }

    /**
     * Resolve DNS records for a hostname.
     *
     * @return array<int, string>
     */
    protected function resolveHostIps(string $host): array
    {
        $bareHost = trim($host, '[]');
        if (filter_var($bareHost, FILTER_VALIDATE_IP) !== false) {
            return [$bareHost];
        }

        $ips = [];

        $records = @dns_get_record($bareHost, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (! empty($record['ip'])) {
                    $ips[] = $record['ip'];
                }
                if (! empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        if (empty($ips)) {
            $v4List = @gethostbynamel($bareHost);
            if (is_array($v4List)) {
                $ips = array_merge($ips, $v4List);
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * Validate URL safety including DNS resolution against SSRF.
     */
    protected function assertSafeRemoteUrl(string $url): void
    {
        $staticError = self::validateStaticUrlSafety($url);
        if ($staticError !== null) {
            throw new RuntimeException($staticError);
        }

        $host = (string) parse_url($url, PHP_URL_HOST);
        $ips = $this->resolveHostIps($host);

        if (empty($ips)) {
            throw new RuntimeException('Unable to resolve remote host.');
        }

        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                throw new RuntimeException('Remote host resolved to a disallowed IP address.');
            }
        }
    }

    /**
     * Download remote file to a temporary path with SSRF-safe redirect handling and timeouts.
     *
     * @return array{temp_path: string, final_url: string, content_disposition: ?string}
     */
    protected function downloadSafely(string $url): array
    {
        $currentUrl = $url;

        for ($redirectCount = 0; $redirectCount <= self::MAX_REDIRECTS; $redirectCount++) {
            $this->assertSafeRemoteUrl($currentUrl);

            $tempPath = tempnam(sys_get_temp_dir(), 'pms_ext_scope_');
            if ($tempPath === false) {
                throw new RuntimeException('Unable to allocate temporary file for download.');
            }

            try {
                $response = Http::withOptions([
                    'allow_redirects' => false,
                    'connect_timeout' => self::CONNECT_TIMEOUT_SECONDS,
                    'timeout' => self::DOWNLOAD_TIMEOUT_SECONDS,
                    'sink' => $tempPath,
                ])->get($currentUrl);

                $status = $response->status();

                if ($status >= 300 && $status < 400) {
                    @unlink($tempPath);

                    if ($redirectCount >= self::MAX_REDIRECTS) {
                        throw new RuntimeException('Too many redirects while downloading external scope file.');
                    }

                    $location = trim((string) $response->header('Location'));
                    if ($location === '') {
                        throw new RuntimeException('Redirect response missing Location header.');
                    }

                    $currentUrl = $this->resolveRedirectUrl($currentUrl, $location);
                    continue;
                }

                if (! $response->successful()) {
                    throw new RuntimeException("Remote server returned HTTP {$status}.");
                }

                $contentLength = $response->header('Content-Length');
                if ($contentLength !== null && is_numeric($contentLength) && (int) $contentLength > self::MAX_FILE_SIZE_BYTES) {
                    throw new RuntimeException('Remote file exceeds maximum allowed size of 1GB.');
                }

                // Fallback in case mocked/streamed response did not write directly to sink
                if (! is_file($tempPath) || filesize($tempPath) === 0) {
                    $body = $response->body();
                    if ($body !== '') {
                        file_put_contents($tempPath, $body);
                    }
                }

                if (! is_file($tempPath) || filesize($tempPath) === 0) {
                    throw new RuntimeException('Downloaded file is empty.');
                }

                if (filesize($tempPath) > self::MAX_FILE_SIZE_BYTES) {
                    throw new RuntimeException('Downloaded file exceeds maximum allowed size of 1GB.');
                }

                return [
                    'temp_path' => $tempPath,
                    'final_url' => $currentUrl,
                    'content_disposition' => $response->header('Content-Disposition') ?: null,
                ];
            } catch (Throwable $e) {
                if (is_file($tempPath)) {
                    @unlink($tempPath);
                }
                throw $e;
            }
        }

        throw new RuntimeException('Failed to download external scope file.');
    }

    /**
     * Resolve relative or absolute redirect Location against the current URL.
     */
    protected function resolveRedirectUrl(string $baseUrl, string $location): string
    {
        if (preg_match('/^https?:\/\//i', $location)) {
            return $location;
        }

        $base = parse_url($baseUrl);
        if ($base === false || empty($base['scheme']) || empty($base['host'])) {
            return $location;
        }

        $origin = $base['scheme'] . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '');

        if (str_starts_with($location, '//')) {
            return $base['scheme'] . ':' . $location;
        }

        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }

        $basePath = $base['path'] ?? '/';
        $dir = rtrim(substr($basePath, 0, (int) strrpos($basePath, '/') + 1), '/');

        return $origin . $dir . '/' . ltrim($location, '/');
    }

    /**
     * Detect actual MIME type from downloaded file contents.
     */
    protected function detectMimeType(string $filePath): string
    {
        $mimeType = MimeTypes::getDefault()->guessMimeType($filePath);

        return $mimeType ?: 'application/octet-stream';
    }

    /**
     * Resolve and sanitize original filename from Content-Disposition or URL path.
     */
    protected function resolveOriginalFilename(string $url, ?string $contentDisposition, string $mimeType): string
    {
        $filename = null;

        if ($contentDisposition !== null && $contentDisposition !== '') {
            if (preg_match("/filename\\*=UTF-8''([^;\\r\\n]+)/i", $contentDisposition, $matches)) {
                $filename = urldecode(trim($matches[1], "\"' "));
            } elseif (preg_match('/filename="([^"]+)"/i', $contentDisposition, $matches)) {
                $filename = trim($matches[1]);
            } elseif (preg_match('/filename=([^;\\r\\n]+)/i', $contentDisposition, $matches)) {
                $filename = trim($matches[1], "\"' ");
            }
        }

        if ($filename === null || $filename === '') {
            $path = (string) parse_url($url, PHP_URL_PATH);
            $filename = $path !== '' ? urldecode(basename($path)) : '';
        }

        // Strip directory traversal and control characters
        $filename = str_replace(['/', '\\', "\0"], '_', $filename);
        $filename = preg_replace('/[\x00-\x1F\x7F]/', '', $filename) ?? '';
        $filename = ltrim(trim($filename), '.');

        $base = pathinfo($filename, PATHINFO_FILENAME);
        $ext = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));

        if ($base === '') {
            $base = 'external_scope_file';
        }

        if ($ext === '') {
            $guessedExtensions = MimeTypes::getDefault()->getExtensions($mimeType);
            $ext = $guessedExtensions[0] ?? '';
        }

        $base = mb_substr($base, 0, 180);

        return $ext !== '' ? "{$base}.{$ext}" : $base;
    }
}
