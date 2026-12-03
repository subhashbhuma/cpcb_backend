<?php

namespace App\Http\Controllers\Api;

use App\DTO\VisitorDto;
use App\Http\Controllers\Controller;
use App\Services\VisitorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class VisitorController extends Controller
{
    protected $visitorService;

    public function __construct()
    {
        $this->visitorService = new VisitorService();
    }

    /**
     * POST /api/visitor/add
     * Tracks a unique daily visitor IP without storing extra page/session fields.
     */
    public function add(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ip_address' => 'nullable|ip',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid IP address.',
            ], 422);
        }

        try {
            $ipAddress = $this->resolveClientIp($request);
            $dto = new VisitorDto($ipAddress);

            $result = $this->visitorService->trackVisit($dto);
            $stats = $this->visitorService->getStats();

            return response()->json([
                'success' => true,
                'recorded' => $result['recorded'],
                'message' => $result['message'],
                'data' => $stats,
            ], $result['recorded'] ? 201 : 200);
        } catch (\Exception $e) {
            Log::error('Visitor tracking failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to track visit.',
            ], 500);
        }
    }

    /**
     * Resolve the real client IP address behind reverse proxies/CDNs.
     */
    protected function resolveClientIp(Request $request): string
    {
        $explicitIp = $request->input('ip_address');
        if (is_string($explicitIp) && $explicitIp !== '' && filter_var($explicitIp, FILTER_VALIDATE_IP)) {
            return $explicitIp;
        }

        $headerKeys = [
            'HTTP_CF_CONNECTING_IP',
            'HTTP_TRUE_CLIENT_IP',
            'HTTP_X_REAL_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_CLIENT_IP',
        ];

        foreach ($headerKeys as $header) {
            $raw = $request->server($header);
            if (!is_string($raw) || $raw === '' || strtolower($raw) === 'unknown') {
                continue;
            }

            $candidates = array_map('trim', explode(',', $raw));

            // Prefer the first valid public IP when multiple hops exist
            foreach ($candidates as $candidate) {
                if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $candidate;
                }
            }

            foreach ($candidates as $candidate) {
                if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                    return $candidate;
                }
            }
        }

        return $request->ip() ?: '127.0.0.1';
    }

    /**
     * GET /api/visitor/stats
     * Returns total visitors, today's count, and last updated date for the Footer.
     */
    public function stats()
    {
        try {
            $stats = $this->visitorService->getStats();

            return response()->json([
                'success' => true,
                'data' => $stats,
            ]);
        } catch (\Exception $e) {
            Log::error('Visitor stats fetch failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch visitor stats.',
            ], 500);
        }
    }
}
