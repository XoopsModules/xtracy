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

    /** The line for "require" in composer.json */
    public const REQUIRE_LINE = '"tracy/tracy": "^2.13",';

    /**
     * The commands that add Tracy to the libraries of XOOPS: some before the line is added to composer.json, one after it.
     *
     * XOOPS brings composer.dist.json, not composer.json. "composer require" without composer.json takes Tracy for
     * the only library that is wanted and deletes all others. "composer update" refuses to work without composer.json,
     * so it can do no harm. The lock file keeps the versions that XOOPS was tested with.
     *
     * The paths are complete, because "cd" in the command window of Windows does not change the drive.
     *
     * @return array{copy: list<string>, run: string}|null null when the folder has no list of the libraries
     */
    public static function commands(string $vendor, bool $windows = PHP_OS_FAMILY === 'Windows'): ?array
    {
        $folder = dirname($vendor);
        $own = is_file($folder . '/composer.json');
        if ('' === $vendor || (! $own && ! is_file($folder . '/composer.dist.json'))) {
            return null;
        }
        $path = static fn (string $file): string => '"' . ($windows ? str_replace('/', '\\', $folder . $file) : $folder . $file) . '"';
        $copy = [];
        $lock = is_file($folder . '/composer.lock');
        if (! $own) {
            $copy[] = ($windows ? 'copy ' : 'cp ') . $path('/composer.dist.json') . ' ' . $path('/composer.json');
            if (is_file($folder . '/composer.dist.lock')) {
                $copy[] = ($windows ? 'copy ' : 'cp ') . $path('/composer.dist.lock') . ' ' . $path('/composer.lock');
                $lock = true;
            }
        }

        // Without a lock file Composer cannot update one library alone
        return ['copy' => $copy, 'run' => 'composer update ' . ($lock ? 'tracy/tracy ' : '') . '--no-dev --working-dir=' . $path('')];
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
