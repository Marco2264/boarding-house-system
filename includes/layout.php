<?php
require_once __DIR__.'/mobile_record_cards.php';
function pageStart(string $title, bool $public=false, bool $showHeading=true, bool $settingsPane=false, bool $topbarTitle=false): void {
    global $pdo;
    $user = currentUser();
    $currentPath = $_SERVER['SCRIPT_NAME'] ?? '';
    $authPage=$public && str_ends_with($currentPath,'/auth/login.php');
    
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="theme-color" content="#F7F7F7">';
    echo '<title>' . e($title) . ' · '.e(systemName()).'</title>';
    echo '<link rel="stylesheet" href="'.APP_BASE.'/assets/css/fonts.css?v='.filemtime(__DIR__.'/../assets/css/fonts.css').'">';
    echo '<script src="'.APP_BASE.'/assets/js/theme.js?v='.filemtime(__DIR__.'/../assets/js/theme.js').'"></script>';
    echo '<link rel="stylesheet" href="'.APP_BASE.'/assets/css/app.css?v='.filemtime(__DIR__.'/../assets/css/app.css').'">';
    echo '<script src="' . APP_BASE . '/assets/js/ui.js?v='.filemtime(__DIR__.'/../assets/js/ui.js').'" defer></script>';
    echo '<script src="'.APP_BASE.'/assets/vendor/sweetalert2/sweetalert2.all.min.js" defer></script>';
    echo '<script src="'.APP_BASE.'/assets/js/success-notices.js?v='.filemtime(__DIR__.'/../assets/js/success-notices.js').'" defer></script>';
    if (!$public) echo '<script src="'.APP_BASE.'/assets/js/notifications.js?v='.filemtime(__DIR__.'/../assets/js/notifications.js').'" defer></script>';
    if ($authPage) echo '<link rel="stylesheet" href="'.APP_BASE.'/assets/css/login.css?v='.filemtime(__DIR__.'/../assets/css/login.css').'">';
    if ($public && !$authPage) echo '<link rel="stylesheet" href="'.APP_BASE.'/assets/css/public-header.css?v='.filemtime(__DIR__.'/../assets/css/public-header.css').'">';
    echo '<link rel="stylesheet" href="'.APP_BASE.'/assets/css/system-theme.css?v='.filemtime(__DIR__.'/../assets/css/system-theme.css').'">';
    echo '<link rel="stylesheet" href="'.APP_BASE.'/assets/css/responsive.css?v='.filemtime(__DIR__.'/../assets/css/responsive.css').'">';
    if (!$public && !$settingsPane) {
        echo '<link rel="stylesheet" href="'.APP_BASE.'/assets/css/mobile-records.css?v='.filemtime(__DIR__.'/../assets/css/mobile-records.css').'">';
        echo '<script src="'.APP_BASE.'/assets/js/mobile-records.js?v='.filemtime(__DIR__.'/../assets/js/mobile-records.js').'" defer></script>';
    }
    echo '<script src="'.APP_BASE.'/assets/js/system-layout.js?v='.filemtime(__DIR__.'/../assets/js/system-layout.js').'" defer></script>';
    echo '<style id="system-appearance"'.($authPage ? ' nonce="'.e(loginStyleNonce()).'"' : '').'>'.systemAppearanceCss().'</style>';
    echo '</head><body '.($public && !$authPage ? 'id="public-site" ' : '').'class="' . ($authPage ? 'public-layout auth-layout' : ($public ? 'public-layout' : 'app-layout')) . ($settingsPane ? ' settings-pane-page' : '') . '">';
    if ($authPage) { echo '<main class="login-page">'; return; }
    
    if ($public) {
        if (basename($currentPath) !== 'landing.php') {
            echo '<link rel="stylesheet" href="'.APP_BASE.'/assets/css/landing-home.css?v='.filemtime(__DIR__.'/../assets/css/landing-home.css').'">';
            require __DIR__.'/public_navigation.php';
        }
        
        echo '<main class="public-container">';
    } elseif (recordViewPane()) {
        echo '<main class="record-pane">';
    } elseif ($settingsPane) {
        echo '<main class="app-content container wide">';
    } else {
        // App Layout: Sidebar + Main Content Area
        echo '<div class="app-shell">';
        
        // Sidebar Navigation
        echo '<button class="sidebar-backdrop" type="button" aria-label="Close navigation" tabindex="-1"></button>';
        echo '<aside class="app-sidebar" id="app-navigation" aria-label="Main navigation">';
        echo '<div class="sidebar-header">';
        echo '<a class="nav-brand" aria-label="'.e(systemName()).'" href="' . APP_BASE . '/dashboard.php">';
        if(!systemImageUrl('logo')) echo '<span class="nav-brand-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg></span>';
        if(systemImageUrl('logo')) echo '<img class="system-brand-logo" src="'.e(systemImageUrl('logo')).'" alt="">';
        echo '<span>'.e(systemName()).'</span></a>';
        echo '<button type="button" class="sidebar-close" aria-label="Close navigation" data-menu-close><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6"/></svg></button>';
        echo '</div>';
        
        echo '<nav class="sidebar-menu">';

        
        $navLinks = [];
        if (userCan('view_dashboard')) {
            $navLinks['dashboard.php'] = [
                'label' => 'Sales Overview',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/></svg>'
            ];
        }
        if (userCan('collect_payments')) {
            $navLinks['payments/index.php'] = ['label'=>'Payments','icon'=>'<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="3"/><path d="M2 10h20"/></svg>'];
        }
        if (userCan('manage_rooms')) {
            $navLinks['rooms/index.php'] = [
                'label' => 'Rooms',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>'
            ];
        }
        if (userCan('manage_clients') || userCan('collect_payments')) {
            $navLinks['boarders/index.php'] = [
                'label' => 'Boarders',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>'
            ];
        }
        if (userCan('manage_bookings')) {
            $navLinks['bookings/index.php'] = [
                'label' => 'Bookings',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/><path d="m9 16 2 2 4-4"/></svg>'
            ];
        }
        
        if (($user['role'] ?? '') === 'admin') {
            $navLinks['admin/users/index.php'] = [
                'label' => 'Users & Staff',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>'
            ];
            $navLinks['admin/audits/index.php'] = [
                'label' => 'Activity Logs',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 8h8m-8 4h8m-8 4h5"/></svg>',
            ];
        }

        $navLinks['help.php'] = [
            'label' => 'Help',
            'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 0 1 5 .3c0 2-2.5 2-2.5 4M12 16.5h.01"/></svg>'
        ];
        $navGroups=[
            ''=>['dashboard.php'],
            'Management'=>['payments/index.php','rooms/index.php','boarders/index.php','bookings/index.php'],
            'Administration'=>['admin/users/index.php','admin/audits/index.php','help.php']
        ];
        $relativePath=ltrim(substr($currentPath,strlen(APP_BASE)),'/');
        foreach($navGroups as $group=>$urls) {
            $visible=array_filter($urls,static fn($url)=>isset($navLinks[$url]));
            if(!$visible)continue;
            $groupId='nav-'.strtolower($group);
            if ($group !== '') {
                echo '<details open class="sidebar-group"><summary id="'.$groupId.'" class="sidebar-section-title">'.e($group).'</summary><div class="sidebar-group-links" role="group" aria-labelledby="'.$groupId.'">';
            }
            foreach($visible as $url) {
                $item=$navLinks[$url];$prefix=dirname($url);
                $isActive=$relativePath===$url || ($prefix!=='.' && str_starts_with($relativePath,$prefix.'/'));

                echo '<a class="sidebar-link '.($isActive ? 'active' : '').'" '.($isActive ? 'aria-current="page" ' : '').'aria-label="'.e($item['label']).'" title="'.e($item['label']).'" href="'.APP_BASE.'/'.$url.'">';
                echo '<span class="sidebar-icon" aria-hidden="true">'.$item['icon'].'</span><span class="sidebar-link-label">'.e($item['label']).'</span>';
                if ($prefix === 'bookings') {
                    echo '<span class="sidebar-notification-ping" data-sidebar-ping="'.e($prefix).'" aria-hidden="true" hidden></span>';
                }
                echo '</a>';
            }
            if ($group !== '') echo '</div></details>';
        }
        echo '</nav>';
        
        echo '<div class="sidebar-tools">';
        echo '<div class="sidebar-identity"><span class="sidebar-avatar" aria-hidden="true">'.e(mb_strtoupper(mb_substr($user['name'] ?? 'U',0,1))).'</span><div class="sidebar-identity-copy"><strong title="'.e($user['name'] ?? 'User').'">'.e($user['name'] ?? 'User').'</strong><small>'.e(ucfirst($user['role'] ?? 'staff')).'</small></div></div>';
        echo '</div></aside><div class="app-main">';
        echo '<header class="app-topbar system-topbar">';
        echo '<button type="button" class="mobile-menu-toggle" data-menu-toggle aria-controls="app-navigation" aria-expanded="false" aria-label="Open navigation"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>';
        if ($topbarTitle) {
            echo '<h1 class="system-topbar-title">'.e($title).'</h1>';
        } else {
            echo '<span class="system-topbar-title mobile-page-title">'.e($title).'</span>';
        }
        echo '<div class="system-topbar-controls">';
        require __DIR__.'/notification_menu.php';
        echo '<button type="button" class="theme-toggle topbar-theme-toggle" data-theme-toggle aria-label="Switch theme"><svg class="topbar-theme-sun" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.4 1.4m11.2 11.2L19 19m0-14-1.4 1.4M6.4 17.6 5 19"/></svg><svg class="topbar-theme-moon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><path d="M20.9 14A9 9 0 0 1 10 3.1 9 9 0 1 0 20.9 14Z"/></svg></button>';
        echo '<button type="button" id="account-menu-trigger" popovertarget="account-menu" aria-label="Account options"><span class="sidebar-avatar" aria-hidden="true">'.e(mb_strtoupper(mb_substr($user['name'] ?? 'U',0,1))).'</span><span class="topbar-profile-copy"><strong>'.e($user['name'] ?? 'User').'</strong><small>'.e(ucfirst($user['role'] ?? 'staff')).'</small></span><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>';
        echo '<div id="account-menu" popover aria-label="Account options">';
        echo '<button type="button" data-settings-open aria-haspopup="dialog"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7h5m4 0h7M4 17h10m4 0h2"/><circle cx="11" cy="7" r="2"/><circle cx="16" cy="17" r="2"/></svg>Settings</button>';
        echo '<button type="button" data-logout-open aria-haspopup="dialog"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 4H4v16h6m-2-8h12m-4-4 4 4-4 4"/></svg>Sign out</button></div>';
        require __DIR__.'/management_settings.php';
        echo '</div></header>';
        echo '<dialog class="logout-dialog" aria-labelledby="logout-title"><h2 id="logout-title">Sign out?</h2><p>Are you sure you want to sign out of your account?</p><div class="logout-actions"><button type="button" class="btn btn-secondary" data-logout-close>Stay signed in</button><form method="post" action="'.APP_BASE.'/auth/logout.php">';
        csrfField();
        echo '<button type="submit" class="btn btn-danger">Sign out</button></form></div></dialog>';
        
        echo '<main class="app-content container wide">';
        
        // Page Title Header
        if ($showHeading) {
        echo '<div class="page-header primary-page-heading">';
        echo '<div class="page-title-area">';
        echo '<h1>' . e($title) . '</h1>';
        echo '</div>';
        echo '</div>';
        }
    }
    
    $flash = getFlash();
    if ($flash && $flash['type']==='success') {
        echo '<span hidden data-success-notice data-message="'.e($flash['message']).'"></span>';
    } elseif ($flash && !empty($flash['sweet_alert'])) {
        echo '<span hidden data-boarder-action-notice data-type=' . chr(34) . e($flash['type']) . chr(34) . ' data-message=' . chr(34) . e($flash['message']) . chr(34) . '></span>';
    } elseif ($flash) {
        $type = $flash['type'] === 'success' ? 'success' : ($flash['type'] === 'error' ? 'error' : 'info');
        $boarderNotice = $type === 'success' && in_array($flash['message'], ['Boarder profile successfully updated.', 'Room assignment saved successfully.'], true);
        echo '<div class="alert ' . e($type) . ($boarderNotice ? ' boarder-save-notice' : '') . '"'.($boarderNotice ? ' data-boarder-save-notice role="status"' : '').'>';
        if ($type === 'success') {
            echo '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>';
        } else {
            echo '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
        }
        echo '<span>' . e($flash['message']) . '</span>';
        echo '</div>';
    }
}
function showErrors(array $errors): void {
    if ($errors) {
        echo '<div class="alert error">';
        echo '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
        echo '<div>';
        foreach ($errors as $error) {
            echo '<div>' . e($error) . '</div>';
        }
        echo '</div></div>';
    }
}
function pageEnd(bool $settingsPane=false): void {
    $currentPath = $_SERVER['SCRIPT_NAME'] ?? '';
    $isPublic = str_contains($currentPath, 'booking/') || str_contains($currentPath, 'auth/');
    if (recordViewPane()) {
        require __DIR__.'/payment_modal.php';
        echo '</main></body></html>';
    } elseif ($isPublic || $settingsPane) {
        echo '</main></body></html>';
    } else {
        require __DIR__.'/payment_modal.php';
        echo '</main></div></div>';
        echo '<dialog class="record-dialog" data-app-base="'.e(APP_BASE).'" aria-labelledby="record-dialog-title"><header class="payment-modal-header"><h2 id="record-dialog-title">Details</h2><button type="button" class="payment-modal-close" aria-label="Close details"><svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg></button></header></dialog>';
        echo '<script defer src="'.APP_BASE.'/assets/js/record-dialog.js?v='.filemtime(__DIR__.'/../assets/js/record-dialog.js').'"></script></body></html>';
    }
}



