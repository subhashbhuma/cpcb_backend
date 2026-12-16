<?php

namespace App\Services;

use App\Models\Page;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;

/**
 * Enriches public page HTML links and attached PageFile titles with file type and size metadata.
 */
class PageFileMetaEnricher
{
    private const SUPPORTED_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'rtf', 'odt', 'ods', 'odp',
        'zip', 'rar', '7z', 'tar', 'gz',
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg',
        'mp4', 'mp3', 'wav', 'webm',
    ];

    /** @var array<string, string|null> */
    private array $badgeCache = [];

    private ?string $storageRoot = null;

    public function __construct(?string $storageRoot = null)
    {
        $root = $storageRoot ?? public_path('storage');
        $resolved = $root ? realpath($root) : false;
        $this->storageRoot = $resolved !== false ? $resolved : null;
    }

    /**
     * Enrich a collection of public Page models in memory (without persisting to DB).
     */
    public function enrichPages(Collection $pages): Collection
    {
        return $pages->map(fn (Page $page) => $this->enrichPage($page));
    }

    /**
     * Enrich a single Page's HTML content and attached files in memory.
     */
    public function enrichPage(Page $page): Page
    {
        if (!empty($page->content)) {
            $page->content = $this->enrichHtml($page->content);
        }

        if (!empty($page->content_hi)) {
            $page->content_hi = $this->enrichHtml($page->content_hi);
        }

        if ($page->relationLoaded('files') && $page->files) {
            $enBase = trim((string) (Config::get('file_paths')['PAGE_FILE_EN_PATH'] ?? 'pages/files/en'), '/');
            $hiBase = trim((string) (Config::get('file_paths')['PAGE_FILE_HI_PATH'] ?? 'pages/files/hi'), '/');

            foreach ($page->files as $file) {
                if (!empty($file->title) && !empty($file->file_name)) {
                    $badge = $this->formatBadgeForRelativePath($enBase . '/' . ltrim($file->file_name, '/'));
                    if ($badge !== null) {
                        $file->title = $this->appendBadgeToText($file->title, $badge);
                    }
                }

                if (!empty($file->title_hi) && !empty($file->file_name_hi)) {
                    $badgeHi = $this->formatBadgeForRelativePath($hiBase . '/' . ltrim($file->file_name_hi, '/'));
                    if ($badgeHi !== null) {
                        $file->title_hi = $this->appendBadgeToText($file->title_hi, $badgeHi);
                    }
                }
            }
        }

        return $page;
    }

    /**
     * Parse HTML content and append "(TYPE, SIZE)" to file/image anchor titles (and image title attributes).
     */
    public function enrichHtml(string $html): string
    {
        if (trim($html) === '' || (stripos($html, '<a') === false && stripos($html, '<img') === false)) {
            return $html;
        }

        $rootId = '__cpcb_meta_root__';
        $encoded = mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, ~0], 'UTF-8');

        $dom = new DOMDocument('1.0', 'UTF-8');
        $prevUseErrors = libxml_use_internal_errors(true);

        try {
            $loaded = $dom->loadHTML(
                '<div id="' . $rootId . '">' . $encoded . '</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
            );

            if (!$loaded) {
                return $html;
            }

            $root = $dom->getElementById($rootId);
            if (!$root) {
                return $html;
            }

            $modified = false;

            foreach ($dom->getElementsByTagName('a') as $anchor) {
                if (!$anchor instanceof DOMElement) {
                    continue;
                }

                $href = trim($anchor->getAttribute('href'));
                $badge = $this->formatBadgeForUrl($href);
                if ($badge === null) {
                    continue;
                }

                $text = $this->normalizeWhitespace($anchor->textContent ?? '');
                if ($text !== '') {
                    if (!$this->alreadyHasFileMetaBadge($text)) {
                        $anchor->appendChild($dom->createTextNode(' '));
                        $span = $dom->createElement('span', $badge);
                        $span->setAttribute('class', 'file-meta-badge');
                        $span->setAttribute('style', 'color: #8b0000; font-weight: 500;');
                        $anchor->appendChild($span);
                        $modified = true;
                    }
                } elseif ($anchor->hasAttribute('title')) {
                    $attrTitle = trim($anchor->getAttribute('title'));
                    if ($attrTitle !== '' && !$this->alreadyHasFileMetaBadge($attrTitle)) {
                        $anchor->setAttribute('title', $this->appendBadgeToText($attrTitle, $badge));
                        $modified = true;
                    }
                }
            }

            foreach ($dom->getElementsByTagName('img') as $img) {
                if (!$img instanceof DOMElement) {
                    continue;
                }

                $src = trim($img->getAttribute('src'));
                $badge = $this->formatBadgeForUrl($src);
                if ($badge === null) {
                    continue;
                }

                $existingTitle = trim($img->getAttribute('title'));
                $altText = trim($img->getAttribute('alt'));
                $baseTitle = $existingTitle !== '' ? $existingTitle : $altText;

                if (!$this->alreadyHasFileMetaBadge($baseTitle)) {
                    $newTitle = $baseTitle !== '' ? $this->appendBadgeToText($baseTitle, $badge) : $badge;
                    $img->setAttribute('title', $newTitle);
                    $modified = true;
                }
            }

            if (!$modified) {
                return $html;
            }

            $output = '';
            foreach ($root->childNodes as $child) {
                $output .= $dom->saveHTML($child);
            }

            return $output;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
        }
    }

    /**
     * Convenience static helper to append "(Type: ..., Size: ...)" to a title for any file identifier
     * (base64-encoded path, relative storage path, or full URL).
     */
    public static function appendFileMeta(?string $title, ?string $fileIdentifier): ?string
    {
        if ($title === null || trim($title) === '' || $fileIdentifier === null || trim($fileIdentifier) === '') {
            return $title;
        }

        return app(self::class)->enrichTitle($title, $fileIdentifier);
    }

    /**
     * Append "(Type: ..., Size: ...)" to a title if the given file identifier resolves to a supported file/image.
     */
    public function enrichTitle(?string $title, ?string $fileIdentifier): ?string
    {
        if ($title === null || trim($title) === '' || $fileIdentifier === null || trim($fileIdentifier) === '') {
            return $title;
        }

        $badge = $this->formatBadgeForIdentifier($fileIdentifier);
        if ($badge === null) {
            return $title;
        }

        return $this->appendBadgeToText($title, $badge);
    }

    /**
     * Resolve a file identifier (base64-encoded storage path, relative path, or URL) to "(Type: ..., Size: ...)".
     */
    public function formatBadgeForIdentifier(?string $fileIdentifier): ?string
    {
        $raw = trim((string) $fileIdentifier);
        if ($raw === '' || $this->isNonFileScheme($raw)) {
            return null;
        }

        if (array_key_exists($raw, $this->badgeCache)) {
            return $this->badgeCache[$raw];
        }

        $resolved = null;

        // 1. Check base64-encoded path/URL (standard format across CPCB models' file_path_en/hi; note base64 may contain '/')
        if (!str_contains($raw, '.') && !str_contains($raw, '\\') && preg_match('/^[A-Za-z0-9+\/_-]+={0,2}$/', $raw)) {
            $decoded = base64_decode(str_replace([' ', '-', '_'], ['+', '+', '/'], $raw), true);
            if ($decoded !== false && $decoded !== '' && !preg_match('/[^\x20-\x7E]/', $decoded)) {
                $candidate = preg_match('/^https?:\/\//i', $decoded)
                    ? $this->resolveUrlBadge($decoded)
                    : $this->formatBadgeForRelativePath($decoded);
                if ($candidate !== null) {
                    $resolved = $candidate;
                }
            }
        }

        // 2. Fall back to URL or relative storage path
        if ($resolved === null) {
            if (preg_match('/^(?:https?:)?\/\//i', $raw) || str_contains($raw, '?') || str_starts_with($raw, '/')) {
                $resolved = $this->resolveUrlBadge($raw);
            } else {
                $resolved = $this->formatBadgeForRelativePath($raw);
            }
        }

        $this->badgeCache[$raw] = $resolved;

        return $resolved;
    }

    /**
     * Resolve a URL (direct storage URL, external file URL, or /public-files?code=...) to "(Type: ..., Size: ...)" or "(Type: ...)".
     */
    public function formatBadgeForUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || $this->isNonFileScheme($url)) {
            return null;
        }

        if (array_key_exists($url, $this->badgeCache)) {
            return $this->badgeCache[$url];
        }

        $resolved = $this->resolveUrlBadge($url);
        $this->badgeCache[$url] = $resolved;

        return $resolved;
    }

    /**
     * Resolve a storage-relative path (e.g. "pages/files/en/doc.pdf") to "(Type: ..., Size: ...)" or "(Type: ...)".
     */
    public function formatBadgeForRelativePath(string $relativePath): ?string
    {
        $cleanPath = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        $cleanPath = preg_replace('/^storage\//i', '', $cleanPath);

        $ext = strtolower(pathinfo($cleanPath, PATHINFO_EXTENSION));
        if ($ext === '' || !in_array($ext, self::SUPPORTED_EXTENSIONS, true)) {
            return null;
        }

        $realFile = $this->resolveLocalStorageFile($cleanPath);
        if ($realFile !== null) {
            return $this->formatBadgeFromFile($realFile, $ext);
        }

        return $this->formatTypeOnlyBadge($ext);
    }

    private function resolveUrlBadge(string $url): ?string
    {
        $parts = parse_url($url);
        if ($parts === false) {
            return null;
        }

        $path = $parts['path'] ?? '';
        $query = $parts['query'] ?? '';

        // Handle /public-files?code=<base64> URLs
        if ($query !== '' && preg_match('/(?:^|\/)public-files\/?$/i', $path)) {
            parse_str($query, $queryParams);
            if (!empty($queryParams['code']) && is_string($queryParams['code'])) {
                $decoded = base64_decode(str_replace(' ', '+', $queryParams['code']), true);
                if ($decoded !== false && $decoded !== '') {
                    $decodedParts = parse_url($decoded);
                    $decodedPath = is_array($decodedParts) && isset($decodedParts['path'])
                        ? $decodedParts['path']
                        : $decoded;
                    $decodedPath = rawurldecode($decodedPath);
                    $relative = preg_replace('/^.*?\/?storage\//i', '', ltrim($decodedPath, '/'), 1);

                    return $this->formatBadgeForRelativePath($relative);
                }
            }
        }

        $decodedPath = rawurldecode($path);
        $ext = strtolower(pathinfo($decodedPath, PATHINFO_EXTENSION));
        if ($ext === '' || !in_array($ext, self::SUPPORTED_EXTENSIONS, true)) {
            return null;
        }

        if (preg_match('/(?:^|\/)storage\/(.+)$/i', $decodedPath, $matches)) {
            $realFile = $this->resolveLocalStorageFile($matches[1]);
            if ($realFile !== null) {
                return $this->formatBadgeFromFile($realFile, $ext);
            }
        }

        // Try URL-decoding '+' as space as a fallback for legacy filenames
        $altDecoded = urldecode($path);
        if ($altDecoded !== $decodedPath && preg_match('/(?:^|\/)storage\/(.+)$/i', $altDecoded, $matches)) {
            $realFile = $this->resolveLocalStorageFile($matches[1]);
            if ($realFile !== null) {
                return $this->formatBadgeFromFile($realFile, $ext);
            }
        }

        return $this->formatTypeOnlyBadge($ext);
    }

    private function resolveLocalStorageFile(string $relativePath): ?string
    {
        if ($this->storageRoot === null) {
            return null;
        }

        $relativePath = str_replace(['../', '..\\'], '', ltrim($relativePath, '/\\'));
        if ($relativePath === '') {
            return null;
        }

        $candidate = $this->storageRoot . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);
        $realPath = realpath($candidate);

        if ($realPath === false || !is_file($realPath)) {
            return null;
        }

        $rootPrefix = rtrim($this->storageRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($realPath, $rootPrefix)) {
            return null;
        }

        return $realPath;
    }

    private function formatBadgeFromFile(string $realFilePath, string $fallbackExt): string
    {
        $meta = getFileMeta($realFilePath);
        $ext = !empty($meta['extension']) ? strtoupper((string) $meta['extension']) : strtoupper($fallbackExt);

        if (!empty($meta['exists']) && !empty($meta['formatted_size'])) {
            return sprintf('(Type: %s, Size: %s)', $ext, $meta['formatted_size']);
        }

        return $this->formatTypeOnlyBadge($ext);
    }

    private function formatTypeOnlyBadge(string $ext): string
    {
        return sprintf('(Type: %s)', strtoupper($ext));
    }

    private function appendBadgeToText(string $title, string $badge): string
    {
        $trimmed = trim($title);
        if ($trimmed === '') {
            return $badge;
        }

        if ($this->alreadyHasFileMetaBadge($trimmed)) {
            return $trimmed;
        }

        return $trimmed . ' ' . $badge;
    }

    private function alreadyHasFileMetaBadge(string $text): bool
    {
        if ($text === '') {
            return false;
        }

        $trimmed = trim($text);

        return (bool) preg_match(
            '/[\(\[]\s*(?:Type:\s*)?[A-Z0-9]{2,5}(?:\s*,\s*(?:Size:\s*)?[\d.]+\s*(?:Bytes|B|KB|MB|GB|TB))?\s*[\)\]]\s*$/i',
            $trimmed
        ) && (
            stripos($trimmed, 'Type:') !== false
            || (bool) preg_match('/[\d.]+\s*(?:Bytes|B|KB|MB|GB|TB)\s*[\)\]]\s*$/i', $trimmed)
        );
    }

    private function isNonFileScheme(string $url): bool
    {
        $lower = strtolower($url);
        return str_starts_with($lower, '#')
            || str_starts_with($lower, 'javascript:')
            || str_starts_with($lower, 'mailto:')
            || str_starts_with($lower, 'tel:')
            || str_starts_with($lower, 'data:');
    }

    private function normalizeWhitespace(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
