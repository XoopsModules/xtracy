<?php declare(strict_types=1);

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

use Xmf\Module\Admin;
use XoopsModules\Xtracy\Setup;

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    Michael Beck (mambax7@gmail.com)
 * @author    Richard Griffith <richard@geekwright.com> (xWhoops, from which this
 *            admin scaffolding is derived)
 */
require __DIR__ . '/admin_header.php';

$moduleAdmin = Admin::getInstance();
$moduleWorkspace->navigation($moduleAdmin, 'index.php');

require_once __DIR__ . '/../class/Setup.php';

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$vendor = Setup::vendor();
$version = Setup::libraryVersion($vendor);
$owner = defined('XOOPS_ERROR_SCREEN_OWNER') ? (string) constant('XOOPS_ERROR_SCREEN_OWNER') : 'core';
$pinned = defined('XOOPS_ERROR_SCREEN_SOURCE') && 'config' === constant('XOOPS_ERROR_SCREEN_SOURCE');
if ('core' === $owner && ! $pinned && function_exists('xoops_getRecordedErrorScreenOwner')) {
    // Without debug.php, XOOPS says "core", although a module is recorded
    $recorded = xoops_getRecordedErrorScreenOwner();
    $owner = '' === $recorded ? $owner : $recorded;
}
$steps = Setup::steps(
    $version,
    $owner,
    (new \Xmf\Module\Helper\Permission('xtracy'))->checkPermission('use_xtracy', 0, false),
    function_exists('xoops_getDebugConfig') && [] !== xoops_getDebugConfig()
);
$active = $steps['owner'] && defined('XOOPS_ERROR_SCREEN_STATUS') && 'active' === constant('XOOPS_ERROR_SCREEN_STATUS');

echo '<style>
.xtracy-setup{padding:.8em 1em;margin:1em 0;border:1px solid var(--border-color,#ccc);border-inline-start:4px solid #d68910;border-radius:4px}
.xtracy-setup.xtracy-active{border-inline-start-color:#2e8b57}
.xtracy-setup p{margin:.3em 0}
.xtracy-setup li{margin:.6em 0}
.xtracy-setup pre{padding:.6em .8em;margin:.4em 0;overflow-x:auto;background:rgba(128,128,128,.15);border-radius:3px;color:inherit}
</style><div class="xtracy-setup' . ($active ? ' xtracy-active' : '') . '">';
if ($active) {
    echo '<p><strong>' . $esc(sprintf(_MA_XTRACY_ACTIVE, $version)) . '</strong></p>';
} else {
    $message = defined('XOOPS_ERROR_SCREEN_MESSAGE') ? (string) constant('XOOPS_ERROR_SCREEN_MESSAGE') : '';
    echo in_array(false, $steps, true)
        ? '<p><strong>' . $esc(_MA_XTRACY_TODO) . '</strong></p>'
        : '<p><strong>' . $esc(_MA_XTRACY_INACTIVE) . '</strong> ' . $esc($message) . '</p>';
    echo '<ol>';
    foreach ($steps as $step => $done) {
        $name = '_MA_XTRACY_STEP_' . strtoupper($step);
        echo '<li><strong>' . $esc($done ? _MA_XTRACY_DONE : _MA_XTRACY_OPEN) . ':</strong> ' . $esc((string) constant($name));
        if (! $done) {
            $fix = (string) constant($name . '_FIX');
            $commands = 'library' === $step ? Setup::commands($vendor) : null;
            if ('library' === $step && null === $commands) {
                $fix = _MA_XTRACY_LIBRARY_NO_LIST;
            }
            $value = ['owner' => $owner, 'config' => constant('XOOPS_VAR_PATH') . '/data'][$step] ?? null;
            echo '<p>' . $esc(null === $value ? $fix : sprintf($fix, $value)) . '</p>';
            if (null !== $commands) {
                if ([] !== $commands['copy']) {
                    echo '<p>' . $esc($commands['outdated'] ? _MA_XTRACY_LIBRARY_OUTDATED : _MA_XTRACY_LIBRARY_COPY) . '</p><pre>' . $esc(implode("\n", $commands['copy'])) . '</pre>';
                }
                echo '<p>' . $esc(_MA_XTRACY_LIBRARY_LINE) . '</p><pre>' . $esc(Setup::REQUIRE_LINE) . '</pre><p>' . $esc(_MA_XTRACY_LIBRARY_RUN) . '</p><pre>' . $esc($commands['run']) . '</pre><p>'
                    . $esc(_MA_XTRACY_LIBRARY_WARNING) . '</p><p>' . $esc(_MA_XTRACY_LIBRARY_AGAIN) . '</p>';
            }
        }
        echo '</li>';
    }
    echo '</ol>';
}
$files = $steps['library'] ? Setup::commands($vendor) : null;
if (null !== $files && $files['outdated']) {
    echo '<p>' . $esc(sprintf(_MA_XTRACY_LIBRARY_STALE, dirname($vendor))) . '</p>';
}
echo '</div>';

$moduleAdmin->displayIndex();

require __DIR__ . '/admin_footer.php';
