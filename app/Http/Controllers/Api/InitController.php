<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdditionalLogo;
use App\Models\Menu;
use App\Services\SiteSettingService;
use App\Services\VisitorService;
use App\Http\Resources\SiteSettingResource;
use Illuminate\Support\Facades\Log;

class InitController extends Controller
{
    protected $siteSettingService;
    protected $visitorService;

    public function __construct()
    {
        $this->siteSettingService = new SiteSettingService();
        $this->visitorService = new VisitorService();
    }

    /**
     * GET /api/layout-init
     * Consolidates site settings, visitor stats, and common menus.
     */
    public function index()
    {
        try {
            $data = \Illuminate\Support\Facades\Cache::remember('layout_init_consolidated', 3600, function () {
                // 1. Fetch Site Settings
                $siteSetting = $this->siteSettingService->findFirst();
                $settingsData = $siteSetting ? SiteSettingResource::make($siteSetting) : null;

                // 2. Fetch Menus (Top Header and Main Header)
                $topHeaderMenus = Menu::with('children')
                    ->where('location', 'top-header')
                    ->orderBy('order', 'asc')
                    ->where('parent_id', null)
                    ->get();

                $headerMenus = Menu::with('children')
                    ->where('location', 'header')
                    ->orderBy('order', 'asc')
                    ->where('parent_id', null)
                    ->get();

                $footerQuickLinks = Menu::with('children')
                    ->where('location', 'footer-quickLink')
                    ->orderBy('order', 'asc')
                    ->where('parent_id', null)
                    ->get();

                $sidebarDefaultMenus = Menu::with('children')
                    ->where('location', 'default')
                    ->orderBy('order', 'asc')
                    ->where('parent_id', null)
                    ->get();

                // 3. Fetch Published Additional Logos ordered by id asc
                $additionalLogos = AdditionalLogo::where('is_published', 1)
                    ->orderBy('id', 'asc')
                    ->get()
                    ->map(function ($logo) {
                        return [
                            'id' => $logo->id,
                            'title' => $logo->title,
                            'title_hi' => $logo->title_hi,
                            'link' => $logo->link,
                            'file_name' => $logo->file_name,
                            'file_path' => $logo->file_path,
                            'file_url' => $logo->file_url,
                        ];
                    })
                    ->values();

                return [
                    'settings' => $settingsData,
                    'additional_logos' => $additionalLogos,
                    'menus' => [
                        'top_header' => $topHeaderMenus,
                        'header' => $headerMenus,
                        'footer_quick_links' => $footerQuickLinks,
                        'sidebar_default' => $sidebarDefaultMenus,
                    ],
                ];
            });

            // Always serve live/short-cached visitor stats instead of caching for 1 hour
            $data['visitor_stats'] = $this->visitorService->getStats();

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (\Exception $e) {
            Log::error('Layout initialization failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to initialize layout data.',
            ], 500);
        }
    }
}
