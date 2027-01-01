<?php declare(strict_types=1);

namespace XoopsModules\Xtracy;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * What a developer has to do before the error page appears. The administration shows it as a check list.
 *
 * @copyright 2000-2027 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
final class Setup
{
    /** Folder "vendor" with the libraries of XOOPS, without a slash at the end */
    public static function vendor(): string
    {
        return function_exists('xoops_findVendorDirectory') ? xoops_findVendorDirectory() : '';
    }

    /** @return string version of the Tracy library in this folder, '?' when it cannot be read, '' when it is not there */
    public static function libraryVersion(string $vendor): string
    {
        $folder = $vendor . '/tracy/tracy';
        if ('' === $vendor || ! is_dir($folder)) {
            return '';
        }
        $code = is_file($folder . '/src/Tracy/Debugger/Debugger.php') ? (string) file_get_contents($folder . '/src/Tracy/Debugger/Debugger.php') : '';

        return 1 === preg_match('/const\s+(?:string\s+)?version\s*=\s*[\'"]([^\'"]+)/i', $code, $match) ? $match[1] : '?';
    }

    /**
     * The commands that add Tracy to the libraries of XOOPS.
     *
     * XOOPS brings composer.dist.json, not composer.json. Without composer.json, Composer takes Tracy for
     * the only library that is wanted and deletes all others. So the copies come first. The lock file
     * keeps the versions that XOOPS was tested with.
     *
     * @return list<string> empty when the folder has neither file; then there is no safe command
     */
    public static function commands(string $vendor, string $copy = PHP_OS_FAMILY === 'Windows' ? 'copy' : 'cp'): array
    {
        $folder = dirname($vendor);
        if ('' === $vendor || (! is_file($folder . '/composer.json') && ! is_file($folder . '/composer.dist.json'))) {
            return [];
        }
        $commands = ['cd "' . $folder . '"'];
        if (! is_file($folder . '/composer.json')) {
            $commands[] = $copy . ' composer.dist.json composer.json';
            if (is_file($folder . '/composer.dist.lock') && ! is_file($folder . '/composer.lock')) {
                $commands[] = $copy . ' composer.dist.lock composer.lock';
            }
        }
        $commands[] = 'composer require tracy/tracy';

        return $commands;
    }

    /**
     * @param string $owner module that XOOPS has recorded for the error page
     *
     * @return array{library: bool, owner: bool, permission: bool, config: bool}
     */
    public static function steps(string $version, string $owner, bool $permission, bool $config): array
    {
        return ['library' => '' !== $version, 'owner' => in_array($owner, ['xtracy', 'tracy'], true), 'permission' => $permission, 'config' => $config];
    }
}
