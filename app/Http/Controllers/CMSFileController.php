<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class CMSFileController extends Controller
{
    public function getfileurl(Request $request)
    {
        $encoded = $request->query('code');
        
        if (!$encoded) {
            return response()->json(['error' => 'Missing code'], 400);
        }

        // --- FIX 1: Handle Base64 "+" Issue ---
        // Browsers often convert "+" to space in URLs. We must revert it.
        $encoded = str_replace(' ', '+', $encoded);

        // --- FIX 2: Decode Base64 ---
        $decodedUrl = base64_decode($encoded);
        if ($decodedUrl === false) {
             return response()->json(['error' => 'Invalid encoding'], 400);
        }

        // --- FIX 3: Parse URL & Clean Path ---
        // We parse the URL first to isolate the path, then clean it.
        $parsedUrlPath = parse_url($decodedUrl, PHP_URL_PATH);
        
        // Remove '/storage/' or '/cpcb/storage/' prefix safely
        $relativePath = preg_replace('/^.*?\/?storage\//', '', $parsedUrlPath, 1);
        
        // Decode spaces/special chars in the filename (e.g. "My%20File.pdf" -> "My File.pdf")
        $relativePath = urldecode($relativePath);

        // --- FIX 4: Cross-Platform Path Building (Windows & Linux) ---
        // Build the absolute path
        $fullPath = public_path('storage/' . $relativePath);
        
        // Standardize slashes for the current OS (converts / to \ on Windows)
        $filePath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $fullPath);

        // IDOR/Path Traversal Protection: Ensure resolved path stays strictly inside storage directory and is a regular file
        $realPath = realpath($filePath);
        $storageRoot = realpath(public_path('storage'));
        $rootPrefix = $storageRoot ? rtrim($storageRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR : null;
        if (!$realPath || !$rootPrefix || !str_starts_with($realPath, $rootPrefix)) {
            return response()->json(['error' => 'Access denied'], 403);
        }
        $filePath = $realPath;

        if (!is_file($filePath)) {
            return response()->json(['error' => 'File not found'], 404);
        }

        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if (in_array($extension, ['php', 'phtml', 'phar', 'sh', 'exe', 'bat', 'cmd', 'env'], true)) {
            return response()->json(['error' => 'Access denied'], 403);
        }

        // 1. Disable script timeout, output compression, and stray output buffers for large file streaming
        @set_time_limit(0);
        if (function_exists('ini_set')) {
            @ini_set('zlib.output_compression', 'Off');
        }
        if (!app()->runningUnitTests()) {
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
        } else {
            while (ob_get_level() > 0 && ob_get_length() > 0) {
                ob_end_clean();
            }
        }

        // 2. Robust MIME type detection
        $mimeType = $this->getSafeMimeType($filePath);
        $resolvedMime = ($mimeType === 'application/pdf' || ($mimeType === 'application/octet-stream' && $extension === 'pdf'))
            ? 'application/pdf'
            : $mimeType;
        $fileName = basename($filePath);
        $disposition = ResponseHeaderBag::DISPOSITION_INLINE;
        $fileSizeBytes = (string) (filesize($filePath) ?: 0);
        $fileMeta = getFileMeta($filePath);
        $formattedSize = (string) ($fileMeta['formatted_size'] ?? '0 Bytes');
        $upperExt = strtoupper($extension);
        $exposedHeaders = 'Content-Length, Content-Disposition, Content-Type, Accept-Ranges, Content-Range, X-File-Size, X-File-Formatted-Size, X-File-Extension';

        // 3. Optional Nginx X-Accel-Redirect offload for high-throughput static file & range streaming
        $accelPrefix = trim((string) env('NGINX_ACCEL_REDIRECT_PREFIX', ''));
        if ($accelPrefix !== '') {
            $storageRelative = ltrim(str_replace('\\', '/', substr($filePath, strlen($storageRoot))), '/');
            $encodedAccelPath = implode('/', array_map('rawurlencode', explode('/', $storageRelative)));
            $accelResponse = response('', 200, [
                'X-Accel-Redirect' => rtrim($accelPrefix, '/') . '/' . $encodedAccelPath,
                'Content-Type' => $resolvedMime,
                'Content-Disposition' => $disposition . '; filename="' . str_replace(['"', "\r", "\n"], '', $fileName) . '"',
                'X-Content-Type-Options' => 'nosniff',
                'Accept-Ranges' => 'bytes',
                'Cache-Control' => 'public, max-age=300, must-revalidate',
                'X-File-Size' => $fileSizeBytes,
                'X-File-Formatted-Size' => $formattedSize,
                'X-File-Extension' => $upperExt,
                'Access-Control-Expose-Headers' => $exposedHeaders,
            ]);
            $accelResponse->headers->remove('X-Frame-Options');

            return $accelResponse;
        }

        // 4. BinaryFileResponse supports HTTP Byte-Range (206 Partial Content) & lightweight ETag caching natively
        $response = new BinaryFileResponse($filePath);
        $mtime = @filemtime($filePath) ?: 0;
        $response->setEtag(md5($fileSizeBytes . '_' . $mtime));
        $response->setAutoLastModified();
        $response->setPublic();
        $response->setMaxAge(300);
        $response->headers->addCacheControlDirective('must-revalidate', true);

        $response->headers->set('Content-Type', $resolvedMime);
        $response->headers->set('Accept-Ranges', 'bytes');
        $response->headers->set('X-Accel-Buffering', 'no');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-File-Size', $fileSizeBytes);
        $response->headers->set('X-File-Formatted-Size', $formattedSize);
        $response->headers->set('X-File-Extension', $upperExt);
        $response->headers->set('Access-Control-Expose-Headers', $exposedHeaders);
        $response->headers->remove('X-Frame-Options');
        $response->setContentDisposition($disposition, $fileName);

        return $response;
    }

    /**
     * Safely detect MIME type using multiple methods
     */
    private function getSafeMimeType($path)
    {
        $mime = false;
        
        // Method A: FileInfo (Best)
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $path);
            finfo_close($finfo);
        }

        // Method B: Mime Content Type (Backup)
        if (!$mime && function_exists('mime_content_type')) {
            $mime = mime_content_type($path);
        }

        // Default fallback
        return $mime ?: 'application/octet-stream';
    }


    /**
     * Resolve a file from the old CPCB site's openpdffile.php URL format.
     * Decodes base64 id, extracts filename, searches across module directories.
     */
    public function resolveOldSiteFile(Request $request)
    {
        $encoded = $request->query('id') ?: $request->query('name') ?: $request->query('file') ?: $request->query('path');

        if (!$encoded) {
            return response()->json(['status' => false, 'error' => 'Missing id or file parameter'], 400);
        }

        // Handle Base64 "+" issue (browsers convert "+" to space)
        $cleanEncoded = str_replace(' ', '+', $encoded);

        $decoded = base64_decode($cleanEncoded, true);
        if ($decoded === false || !mb_check_encoding($decoded, 'UTF-8') || preg_match('/[^\x20-\x7E\t\r\n]/', $decoded)) {
            // Fallback: If not valid base64 or contains non-printable binary chars, treat as raw path/filename
            $decoded = $encoded;
        }

        // Extract just the filename from the decoded path (e.g. "employee/ama/Revised_MoU_2026-27.pdf" -> "Revised_MoU_2026-27.pdf")
        $fileName = basename(urldecode($decoded));

        if (empty($fileName)) {
            return response()->json(['status' => false, 'error' => 'Invalid file path'], 400);
        }

        // All module directories to search (from config/file_paths.php)
        $searchPaths = [
            'directions/en',
            'directions/hi',
            'latest_cpcb/en',
            'latest_cpcb/hi',
            'announcements/en',
            'announcements/hi',
            'comment_report/en',
            'comment_report/hi',
            'annual_report/en',
            'annual_report/hi',
            'tenders/en',
            'tenders/hi',
            'circulars/en',
            'circulars/hi',
            'job_file/en',
            'job_file/hi',
            'directories/profile_images',
            'recruitment_announcements/en',
            'recruitment_announcements/hi',
        ];

        $storageRoot = public_path('storage');
        $lowerFileName = strtolower($fileName);

        // 1. Instant check across common searchPaths
        foreach ($searchPaths as $dir) {
            $fullPath = $storageRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $dir) . DIRECTORY_SEPARATOR . $fileName;

            if (file_exists($fullPath)) {
                $relativePath = 'storage/' . $dir . '/' . $fileName;
                $code = base64_encode($relativePath);

                return response()->json([
                    'status' => true,
                    'code'   => $code,
                    'name'   => $fileName,
                    'path'   => $dir,
                ]);
            }
        }

        // 2. Instant O(1) lookup via Cached Index across all 12,000+ files
        $index = $this->getStorageFileIndex();
        if (isset($index[$lowerFileName])) {
            $relSubPath = $index[$lowerFileName];
            $fullPath = $storageRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relSubPath);
            if (file_exists($fullPath)) {
                $relativePath = 'storage/' . $relSubPath;
                $code = base64_encode($relativePath);

                return response()->json([
                    'status' => true,
                    'code'   => $code,
                    'name'   => $fileName,
                    'path'   => dirname($relSubPath),
                ]);
            }
        }

        return response()->json([
            'status' => false,
            'error'  => 'File not found',
        ], 404);
    }

    /**
     * Get or build a cached in-memory index of all files in public/storage for instantaneous lookup.
     */
    private function getStorageFileIndex()
    {
        return \Illuminate\Support\Facades\Cache::remember('storage_file_index', 3600, function () {
            $map = [];
            $storageRoot = public_path('storage');
            if (is_dir($storageRoot)) {
                $rdi = new \RecursiveDirectoryIterator($storageRoot, \RecursiveDirectoryIterator::SKIP_DOTS);
                $rii = new \RecursiveIteratorIterator($rdi, \RecursiveIteratorIterator::SELF_FIRST);

                foreach ($rii as $file) {
                    if ($file->isFile()) {
                        $fn = strtolower($file->getFilename());
                        $rel = ltrim(str_replace(['\\', '/'], '/', substr($file->getPathname(), strlen($storageRoot))), '/');
                        $map[$fn] = $rel;
                    }
                }
            }
            return $map;
        });
    }

    public function getFileDetail(Request $request){
        $encoded = $request->query('code');
        
        if (!$encoded) {
            return response()->json(['error' => 'Missing code'], 400);
        }
        $encoded = str_replace(' ', '+', $encoded);
        $decodedUrl = base64_decode($encoded);
        if ($decodedUrl === false) {
             return response()->json(['error' => 'Invalid encoding'], 400);
        }
        $parsedUrlPath = parse_url($decodedUrl, PHP_URL_PATH);
        
        // Remove '/storage/' or '/cpcb/storage/' prefix safely
        $relativePath = preg_replace('/^.*?\/?storage\//', '', $parsedUrlPath, 1);
        
        // Decode spaces/special chars in the filename (e.g. "My%20File.pdf" -> "My File.pdf")
        $relativePath = urldecode($relativePath);

        // --- FIX 4: Cross-Platform Path Building (Windows & Linux) ---
        // Build the absolute path
        $fullPath = public_path('storage/' . $relativePath);
        
        // Standardize slashes for the current OS (converts / to \ on Windows)
        $filePath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $fullPath);

        // IDOR/Path Traversal Protection: Ensure resolved path stays within storage directory
        $realPath = realpath($filePath);
        $storageRoot = realpath(public_path('storage'));
        if (!$realPath || !$storageRoot || !str_starts_with($realPath, $storageRoot)) {
            return response()->json(['error' => 'Access denied'], 403);
        }
        $filePath = $realPath;

        return response()->json([
            'status'=>true,
            'data'=>getFileMeta($filePath),
        ]);
                                         
    }
}