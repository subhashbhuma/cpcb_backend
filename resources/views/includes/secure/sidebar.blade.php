<ul class="pc-navbar">
    @php
        if (!function_exists('getSidebarMenuUrl')) {
            function getSidebarMenuUrl($menuObj)
            {
                if (!empty($menuObj->file_name)) {
                    $path = \Illuminate\Support\Facades\Config::get('file_paths.MENU_FILE_EN_PATH', 'menu_files/en') . '/' . $menuObj->file_name;
                    return generate_file_view_path_for_backend($path);
                }
                if (!empty($menuObj->url) && $menuObj->url !== '#') {
                    $urlStr = $menuObj->url;
                    if (str_starts_with($urlStr, 'secure/http://') || str_starts_with($urlStr, 'secure/https://')) {
                        $urlStr = substr($urlStr, 7);
                    }
                    return url($urlStr);
                }
                return '#';
            }
        }
        if (!function_exists('isExternalUrl')) {
            function isExternalUrl($url)
            {
                if (
                    empty($url) ||
                    $url === '#' ||
                    $url === '#!' ||
                    str_starts_with($url, 'javascript:') ||
                    str_starts_with($url, 'mailto:') ||
                    str_starts_with($url, 'tel:')
                ) {
                    return false;
                }

                if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://') || str_starts_with($url, '//')) {
                    $normalizedUrl = str_starts_with($url, '//') ? request()->getScheme() . ':' . $url : $url;
                    $parsedUrl = parse_url($normalizedUrl);
                    if (!$parsedUrl || empty($parsedUrl['host'])) {
                        return false;
                    }

                    $urlHostPort = strtolower($parsedUrl['host']) . (isset($parsedUrl['port']) ? ':' . $parsedUrl['port'] : '');
                    $urlPath = $parsedUrl['path'] ?? '/';

                    $bases = array_filter([
                        rtrim((string) config('app.url'), '/'),
                        rtrim(url('/'), '/'),
                    ]);

                    foreach ($bases as $base) {
                        $parsedBase = parse_url($base);
                        if (!$parsedBase || empty($parsedBase['host'])) {
                            continue;
                        }
                        $baseHostPort = strtolower($parsedBase['host']) . (isset($parsedBase['port']) ? ':' . $parsedBase['port'] : '');
                        $basePath = rtrim($parsedBase['path'] ?? '', '/');

                        if ($urlHostPort === $baseHostPort) {
                            if ($basePath === '' || $urlPath === $basePath || str_starts_with($urlPath, $basePath . '/')) {
                                return false;
                            }
                        }
                    }

                    return true;
                }

                return false;
            }
        }
    @endphp
    @can('view website dashboard')
        <li class="pc-item border-top" style="border-bottom: 1px solid #e0e5e8; margin-bottom: 2px;">
            <a href="{{ route('secure.dashboard') }}" class="pc-link">
                <span class="pc-micon"><i class="ti ti-dashboard"></i></span>
                <span class="pc-mtext">Dashboard</span>
            </a>
        </li>
    @endcan

    {{-- Dynamic Sidebar Menus Logic --}}
    @php
        $inVirtualGroup = false;
    @endphp

    @if(isset($sidebarDynamicMenus) && $sidebarDynamicMenus->isNotEmpty())
        @foreach($sidebarDynamicMenus as $menu)

            {{-- SEPARATOR --}}
            @if(trim($menu->title) === '---' || strtolower(trim($menu->title)) === 'separator')
                @php $inVirtualGroup = false; @endphp
                <li class="pc-item">
                    <hr style="margin: 15px 20px; border-color: rgba(0,0,0,0.1);" />
                </li>
                @continue
            @endif

            {{-- CAPTION (Original Able Pro Caption) --}}
            @if($menu->is_caption || ($menu->url === '#' && empty($menu->icon_png) && $menu->children->isEmpty()))
                @php $inVirtualGroup = false; @endphp
                <li class="pc-item pc-caption text-primary font-bold">
                    <label class="parent_menu_title">{{ $menu->title }}</label>
                    <i class="ti ti-point"></i>
                </li>
                @continue
            @endif

            {{-- VISUAL PARENT (# URL with icon) --}}
            @if($menu->url === '#' && $menu->children->isEmpty())
                @php $inVirtualGroup = true; @endphp
                <li class="pc-item" style="background: #f8fafc; margin-bottom: 2px;">
                    <a href="javascript:void(0);" class="pc-link" style="cursor: default;">
                        <span class="pc-micon text-primary">
                            @if($menu->icon_type == 'ICON')
                                <i class="{{ $menu->icon_png ?? 'ti ti-circle' }}"></i>
                            @else
                                <img src="{{ asset('storage/' . $menu->icon_png) }}" width="20" height="20" alt="">
                            @endif
                        </span>
                        <span class="pc-mtext text-primary" style="font-weight: 600;">{{ $menu->title }}</span>
                    </a>
                </li>
                @continue
            @endif

            @php
                $hasChildren = $menu->children && $menu->children->isNotEmpty();
                $isActive = $menu->url && $menu->url !== '#' && Request::is(trim($menu->url, '/') . '*');

                // If not directly active, check if any child is active
                if (!$isActive && $hasChildren) {
                    foreach ($menu->children as $child) {
                        if ($child->url && Request::is(trim($child->url, '/') . '*')) {
                            $isActive = true;
                            break;
                        }
                    }
                }

                // Child Visual Styling
                $linkStyle = $inVirtualGroup ? "padding-left: 3rem;" : "";
                $iconStyle = $inVirtualGroup ? "opacity: 0.7;" : "";
            @endphp

            @if($hasChildren)
                <li class="pc-item pc-hasmenu {{ $isActive ? 'active pc-trigger' : '' }}"
                    style="border-bottom: 1px solid #e0e5e8; margin-bottom: 2px;">
                    <a href="#!" class="pc-link" style="{{ $linkStyle }}">
                        <span class="pc-micon" style="{{ $iconStyle }}">
                            @if($menu->icon_type == 'ICON')
                                <i class="{{ $menu->icon_png ?? 'ti ti-circle' }}"></i>
                            @else
                                <img src="{{ asset('storage/' . $menu->icon_png) }}" width="20" height="20" alt="">
                            @endif
                        </span>
                        <span class="pc-mtext">{{ $menu->title }}</span>
                        <span class="pc-arrow"><i class="ti ti-chevron-right"></i></span>
                    </a>
                    <ul class="pc-submenu">
                        @foreach($menu->children as $child)
                            @php
                                $childUrl = getSidebarMenuUrl($child);
                                $isExt = isExternalUrl($childUrl);
                            @endphp
                            <li class="pc-item {{ Request::is(trim($child->url, '/') . '*') ? 'active' : '' }}">
                                <a class="pc-link {{ $isExt ? 'external-link' : '' }}" href="{{ $childUrl }}" {!! !empty($child->file_name) || $isExt ? 'target="_blank"' : '' !!}>{{ $child->title }}</a>
                            </li>
                        @endforeach
                    </ul>
                </li>
            @else
                @php
                    $menuUrl = getSidebarMenuUrl($menu);
                    $isExt = isExternalUrl($menuUrl);
                @endphp
                <li class="pc-item {{ $isActive ? 'active' : '' }}" style="border-bottom: 1px solid #e0e5e8; margin-bottom: 2px;">
                    <a href="{{ $menuUrl }}" class="pc-link {{ $isExt ? 'external-link' : '' }}" {!! !empty($menu->file_name) || $isExt ? 'target="_blank"' : '' !!} style="{{ $linkStyle }}">
                        <span class="pc-micon" style="{{ $iconStyle }}">
                            @if($menu->icon_type == 'ICON')
                                <i class="{{ $menu->icon_png ?? 'ti ti-circle' }}"></i>
                            @else
                                <img src="{{ asset('storage/' . $menu->icon_png) }}" width="20" height="20" alt="">
                            @endif
                        </span>
                        <span class="pc-mtext">{{ $menu->title }}</span>
                    </a>
                </li>
            @endif

        @endforeach
    @endif
</ul>