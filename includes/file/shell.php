<?php
declare(strict_types=1);

/**
 * Institutional shell for the File Management mode. It is deliberately
 * separate from the HRAS sidebar so the two modes never blend together.
 */

/** @return array<int,array{section:string,items:array<int,array>}> */
function fm_nav_structure(array $user): array {
    $sections = [
        ['section' => 'Overview', 'items' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => '/file/index.php', 'perm' => 'fm.view', 'icon' => 'grid'],
            ['key' => 'search', 'label' => 'Universal Search', 'href' => '/file/search.php', 'perm' => 'fm.file.search', 'icon' => 'search'],
            ['key' => 'alerts', 'label' => 'Alerts & Overdue', 'href' => '/file/alerts.php', 'perm' => 'fm.alert.view', 'icon' => 'bell'],
        ]],
        ['section' => 'Registries', 'items' => [
            ['key' => 'register', 'label' => 'Register File', 'href' => '/file/register.php', 'perm' => 'fm.file.register', 'icon' => 'plus'],
            ['key' => 'ap', 'label' => 'AP Registry', 'href' => '/file/registry.php?code=ap', 'perm' => 'fm.registry.ap', 'icon' => 'folder'],
            ['key' => 'open', 'label' => 'Open Registry', 'href' => '/file/registry.php?code=open', 'perm' => 'fm.registry.open', 'icon' => 'folder'],
            ['key' => 'confidential', 'label' => 'Confidential Registry', 'href' => '/file/registry.php?code=confidential', 'perm' => 'fm.registry.confidential', 'icon' => 'lock'],
            ['key' => 'pension', 'label' => 'Pension Registry', 'href' => '/file/registry.php?code=pension', 'perm' => 'fm.registry.pension', 'icon' => 'archive'],
        ]],
        ['section' => 'Movement', 'items' => [
            ['key' => 'new_movement', 'label' => 'Request Movement', 'href' => '/file/movements.php?new=1', 'perm' => 'fm.movement.create', 'icon' => 'swap'],
            ['key' => 'movements', 'label' => 'Movement Register', 'href' => '/file/movements.php', 'perm' => 'fm.movement.view', 'icon' => 'list'],
            ['key' => 'approvals', 'label' => 'Approvals', 'href' => '/file/movements.php?view=approvals', 'perm' => 'fm.movement.approve', 'icon' => 'check'],
            ['key' => 'returns', 'label' => 'Awaiting Return', 'href' => '/file/movements.php?view=returns', 'perm' => 'fm.movement.view', 'icon' => 'return'],
            ['key' => 'requests', 'label' => 'Personnel File Requests', 'href' => '/file/requests.php', 'perm' => 'fm.request.view', 'icon' => 'file'],
            ['key' => 'office_flow', 'label' => 'Office File Flow', 'href' => '/file/office-flow.php', 'perm' => 'fm.office.action', 'icon' => 'swap'],
            ['key' => 'institutions', 'label' => 'External Institutions', 'href' => '/file/institutions.php', 'perm' => 'fm.movement.view', 'icon' => 'building'],
        ]],
        ['section' => 'Physical Records', 'items' => [
            ['key' => 'storage', 'label' => 'Storage Hierarchy', 'href' => '/file/storage.php', 'perm' => 'fm.storage.view', 'icon' => 'cabinet'],
            ['key' => 'inventory', 'label' => 'Inventory Verification', 'href' => '/file/inventory.php', 'perm' => 'fm.inventory.view', 'icon' => 'clipboard'],
            ['key' => 'qr', 'label' => 'QR Labels & Scan', 'href' => '/file/scan.php', 'perm' => 'fm.file.qr', 'icon' => 'qr'],
        ]],
        ['section' => 'Digital & Assurance', 'items' => [
            ['key' => 'documents', 'label' => 'Digital Documents', 'href' => '/file/documents.php', 'perm' => 'fm.document.view', 'icon' => 'file'],
            ['key' => 'confidential_control', 'label' => 'Confidential Control', 'href' => '/file/confidential.php', 'perm' => 'fm.registry.confidential', 'icon' => 'shield'],
            ['key' => 'pension_control', 'label' => 'Pension Transfers', 'href' => '/file/pension.php', 'perm' => 'fm.transfer.manage', 'icon' => 'transfer'],
            ['key' => 'reports', 'label' => 'Reports & Exports', 'href' => '/file/reports.php', 'perm' => 'fm.report.view', 'icon' => 'chart'],
            ['key' => 'audit', 'label' => 'Audit Trail', 'href' => '/file/audit.php', 'perm' => 'fm.audit.view', 'icon' => 'history'],
        ]],
        ['section' => 'Administration', 'items' => [
            ['key' => 'office_setup', 'label' => 'Office Flow Setup', 'href' => '/file/office-flow.php?view=setup', 'perm' => 'fm.office.manage', 'icon' => 'building'],
            ['key' => 'users', 'label' => 'Users & Roles', 'href' => '/file/users.php', 'perm' => 'fm.user.manage', 'icon' => 'users'],
            ['key' => 'settings', 'label' => 'Settings', 'href' => '/file/settings.php', 'perm' => 'fm.settings.manage', 'icon' => 'gear'],
        ]],
    ];

    foreach ($sections as &$sec) {
        $sec['items'] = array_values(array_filter($sec['items'], function ($it) use ($user) {
            return fm_can($it['perm'], null, $user);
        }));
    }
    unset($sec);
    return array_values(array_filter($sections, fn($s) => !empty($s['items'])));
}

function fm_icon(string $name): string {
    $paths = [
        'grid' => '<rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'bell' => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'plus' => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'folder' => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>',
        'lock' => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'archive' => '<polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/><line x1="10" y1="12" x2="14" y2="12"/>',
        'swap' => '<polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/>',
        'list' => '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
        'check' => '<polyline points="20 6 9 17 4 12"/>',
        'return' => '<polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 0 0-4-4H4"/>',
        'building' => '<rect x="4" y="3" width="16" height="18" rx="2"/><line x1="9" y1="8" x2="9" y2="8"/><line x1="15" y1="8" x2="15" y2="8"/><line x1="9" y1="12" x2="9" y2="12"/><line x1="15" y1="12" x2="15" y2="12"/><path d="M10 21v-4h4v4"/>',
        'cabinet' => '<rect x="4" y="2" width="16" height="20" rx="2"/><line x1="4" y1="9" x2="20" y2="9"/><line x1="4" y1="16" x2="20" y2="16"/><line x1="12" y1="5" x2="12" y2="6"/><line x1="12" y1="12" x2="12" y2="13"/><line x1="12" y1="19" x2="12" y2="20"/>',
        'clipboard' => '<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><line x1="9" y1="13" x2="15" y2="13"/><line x1="9" y1="17" x2="13" y2="17"/>',
        'qr' => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="3" height="3"/><rect x="18" y="18" width="3" height="3"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'transfer' => '<polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/>',
        'chart' => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
        'history' => '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><polyline points="3 3 3 8 8 8"/><path d="M12 7v5l3 2"/>',
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 1 1 0 7.75"/>',
        'gear' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
    ];
    return '<svg class="ico fm-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" '
        . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['file']) . '</svg>';
}

/** Convert the module nav into the section format consumed by the HRAS shell. */
function fm_header_nav_sections(array $user): array {
    $sections = [];
    foreach (fm_nav_structure($user) as $sec) {
        $items = [];
        foreach ($sec['items'] as $it) {
            $items[] = [
                'key' => $it['key'],
                'label' => $it['label'],
                'href' => $it['href'],
                'icon' => fm_icon($it['icon']),
            ];
        }
        $sections[] = ['section' => $sec['section'], 'items' => $items];
    }
    return $sections;
}

/**
 * Open the document using the shared HRAS topbar and sidebar. The module only
 * replaces the navigation sections and adds the mode/return controls.
 */
function fm_page_start(string $title, string $active = 'dashboard', array $user = []): void {
    if (!$user) $user = current_user() ?: [];
    $roles = fm_user_roles($user);
    $roleLabel = $roles ? implode(', ', array_map('fm_role_label', $roles)) : (string)($user['role'] ?? '');
    $elevated = fm_is_superadmin($user) && fm_elevated_valid(false);
    $remaining = $elevated && !empty($_SESSION['fm_elevated']['expires_at'])
        ? max(0, (int)$_SESSION['fm_elevated']['expires_at'] - time()) : 0;
    $timeText = gmdate('H:i:s', $remaining) . ' remaining';
    $badge = $elevated ? 'FILE MANAGEMENT MODE ACTIVE · ' . $timeText : 'FILE MANAGEMENT MODE';

    $modeHtml = '<div class="fm-mode-title">'
        . e($elevated ? 'Mode active' : 'File Management mode') . '</div>';
    if ($elevated) {
        $modeHtml .= '<div class="fm-mode-timer" id="fm-mode-timer">' . e($timeText) . '</div>';
    }
    if (!fm_is_file_only($user)) {
        $modeHtml .= '<form method="post" action="/file/return_mode.php">'
            . csrf_field()
            . '<button class="fm-mode-return" type="submit" '
            . 'title="Return to HRAS without signing out">RETURN TO HRAS MODE</button></form>';
    } else {
        $modeHtml .= '<div class="fm-mode-timer">Dedicated file account</div>';
    }

    // File detail pages use a prefixed key; the nav entry itself is the bare code.
    $pageKey = str_starts_with($active, 'registry_') ? substr($active, 9) : $active;

    // Variables inherited by the shared header template.
    $user = $user;
    $page = $pageKey;
    $page_title = $title . ' — File Management';
    $page_css = '/assets/file.css';
    $body_class = 'fm-mode';
    $nav_sections = fm_header_nav_sections($user);
    $fm_mode = [
        'badge' => $badge,
        'elevated' => $elevated,
        'role_label' => $roleLabel,
        'sidebar_html' => $modeHtml,
    ];

    require_once dirname(__DIR__) . '/header.php';
    echo fm_flash_all();
}

/** Close the shared shell and page. */
function fm_page_end(): void {
    require_once dirname(__DIR__) . '/footer.php';
?>
<script>
(function(){
  var badge = document.querySelector('.mode-badge.active');
  var timer = document.getElementById('fm-mode-timer');
  var source = badge || timer;
  if (!source || !/remaining/.test(source.textContent)) return;
  var m = source.textContent.match(/(\d+):(\d+):(\d+)/);
  if (!m) return;
  var left = (+m[1]) * 3600 + (+m[2]) * 60 + (+m[3]);
  setInterval(function(){
    if (left <= 0) { window.location.reload(); return; }
    --left;
    var text = String(Math.floor(left / 3600)).padStart(2, '0') + ':'
             + String(Math.floor((left % 3600) / 60)).padStart(2, '0') + ':'
             + String(left % 60).padStart(2, '0') + ' remaining';
    if (timer) timer.textContent = text;
    if (badge) badge.textContent = 'FILE MANAGEMENT MODE ACTIVE · ' + text;
  }, 1000);
})();
</script>
<?php
}

/** Reusable page heading block. */
function fm_heading(string $title, string $subtitle = '', string $actions = ''): void {
    echo '<div class="fm-heading"><div><h1>' . e($title) . '</h1>';
    if ($subtitle !== '') echo '<p>' . $subtitle . '</p>';
    echo '</div><div class="fm-heading-actions">' . $actions . '</div></div>';
}

/** Simple count card. */
function fm_stat_card(string $label, $value, string $tone = '', string $link = ''): void {
    $inner = '<div class="fm-stat-label">' . e($label) . '</div><div class="fm-stat-value">' . e((string)$value) . '</div>';
    if ($link !== '') echo '<a class="fm-stat ' . e($tone) . '" href="' . e($link) . '">' . $inner . '</a>';
    else echo '<div class="fm-stat ' . e($tone) . '">' . $inner . '</div>';
}
