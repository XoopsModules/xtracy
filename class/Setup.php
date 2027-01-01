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
     * An own composer.json is kept only when its lock file fits the installed libraries. One from an older XOOPS
     * would exchange them for older versions.
     *
     * @return array{outdated: bool, copy: list<string>, run: string}|null null when the folder has no list of the libraries
     */
    public static function commands(string $vendor, bool $windows = PHP_OS_FAMILY === 'Windows'): ?array
    {
        $folder = dirname($vendor);
        $own = is_file($folder . '/composer.json');
        $shipped = is_file($folder . '/composer.dist.json');
        if ('' === $vendor || (! $own && ! $shipped)) {
            return null;
        }
        $path = static fn (string $file): string => '"' . ($windows ? str_replace('/', '\\', $folder . $file) : $folder . $file) . '"';
        $outdated = $own && $shipped && ! self::lockFits($folder . '/composer.lock', $vendor);
        $lock = is_file($folder . '/composer.lock');
        $copy = [];
        $old = '/composer.old';
        if ($outdated) {
            // Never over a file that was put aside before
            for ($i = 2; is_file($folder . $old . '.json') || is_file($folder . $old . '.lock'); ++$i) {
                $old = '/composer.old' . $i;
            }
            foreach ($lock ? ['json', 'lock'] : ['json'] as $type) {
                $copy[] = ($windows ? 'move ' : 'mv ') . $path('/composer.' . $type) . ' ' . $path($old . '.' . $type);
            }
        }
        if ($outdated || ! $own) {
            $copy[] = ($windows ? 'copy ' : 'cp ') . $path('/composer.dist.json') . ' ' . $path('/composer.json');
            $lock = is_file($folder . '/composer.dist.lock');
            if ($lock) {
                $copy[] = ($windows ? 'copy ' : 'cp ') . $path('/composer.dist.lock') . ' ' . $path('/composer.lock');
            }
        }

        // With --no-dev, Composer would remove developer tools that are installed
        $data = is_file($vendor . '/composer/installed.json') ? json_decode((string) file_get_contents($vendor . '/composer/installed.json'), true) : null;
        $tools = $own && ! $outdated && is_array($data) && [] !== ($data['dev-package-names'] ?? []);

        // Without a lock file Composer cannot update one library alone
        return ['outdated' => $outdated, 'copy' => $copy, 'run' => 'composer update ' . ($lock ? 'tracy/tracy ' : '') . ($tools ? '' : '--no-dev ') . '--working-dir=' . $path('')];
    }

    /** Are the installed libraries exactly those of this lock file? Tools from "require-dev" do not count. */
    public static function lockFits(string $lock, string $vendor): bool
    {
        $versions = static function (string $file): array {
            $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            $packages = is_array($data) && is_array($data['packages'] ?? null) ? $data['packages'] : [];
            $tools = is_array($data) && is_array($data['dev-package-names'] ?? null) ? $data['dev-package-names'] : [];
            $found = array_diff_key(array_column($packages, 'version', 'name'), array_flip($tools));
            ksort($found);

            return $found;
        };
        $installed = $versions($vendor . '/composer/installed.json');

        return [] !== $installed && $installed === $versions($lock);
    }

    /**
     * @param string $owner module that XOOPS has recorded for the error page
     *
     * @return array{library: bool, owner: bool, permission: bool, config: bool}
     */
    public static function steps(string $version, string $owner, bool $permission, bool $config): array
    {
        return ['library' => ! in_array($version, ['', '?'], true), 'owner' => in_array($owner, ['xtracy', 'tracy'], true), 'permission' => $permission, 'config' => $config];
    }
}
