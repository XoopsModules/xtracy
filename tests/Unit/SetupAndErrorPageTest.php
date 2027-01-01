<?php

declare(strict_types=1);

namespace XoopsModules\Xtracy\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use XoopsModules\Xtracy\ErrorPage;
use XoopsModules\Xtracy\Setup;

final class SetupAndErrorPageTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        if (! defined('XOOPS_ROOT_PATH')) {
            define('XOOPS_ROOT_PATH', dirname(__DIR__, 2));
        }
        require_once dirname(__DIR__, 2) . '/class/ErrorPage.php';
        require_once dirname(__DIR__, 2) . '/class/Setup.php';
        $this->dir = sys_get_temp_dir() . '/xtracy-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/vendor/tracy/tracy/src/Tracy/Debugger', 0755, true);
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->dir);
    }

    public function testComposerNeverRunsWithoutTheListOfXoops(): void
    {
        $vendor = $this->dir . '/vendor';
        self::assertSame([], Setup::commands($vendor), 'no list, no command: Composer would delete all other libraries');
        self::assertSame([], Setup::commands(''));

        touch($this->dir . '/composer.dist.json');
        touch($this->dir . '/composer.dist.lock');
        self::assertSame([
            'cd "' . $this->dir . '"',
            'cp composer.dist.json composer.json',
            'cp composer.dist.lock composer.lock',
            'composer require tracy/tracy',
        ], Setup::commands($vendor, 'cp'));

        // The developer's own list must not be overwritten
        touch($this->dir . '/composer.json');
        self::assertSame(['cd "' . $this->dir . '"', 'composer require tracy/tracy'], Setup::commands($vendor));
    }

    public function testTheVersionOfTheLibraryIsRead(): void
    {
        self::assertSame('', Setup::libraryVersion($this->dir));
        self::assertSame('', Setup::libraryVersion(''));
        self::assertSame('?', Setup::libraryVersion($this->dir . '/vendor'));
        file_put_contents($this->dir . '/vendor/tracy/tracy/src/Tracy/Debugger/Debugger.php', "<?php\npublic const Version = '2.13.0';");
        self::assertSame('2.13.0', Setup::libraryVersion($this->dir . '/vendor'));
    }

    public function testTheSteps(): void
    {
        self::assertSame(['library' => false, 'owner' => false, 'permission' => true, 'config' => false], Setup::steps('', 'xwhoops', true, false));
        self::assertSame(['library' => true, 'owner' => true, 'permission' => true, 'config' => true], Setup::steps('2.13.0', 'xtracy', true, true));
    }

    public function testEachStepHasItsTexts(): void
    {
        $language = (string) file_get_contents(dirname(__DIR__, 2) . '/language/english/admin.php');
        foreach (array_keys(Setup::steps('', '', false, false)) as $step) {
            self::assertStringContainsString("'_MA_XTRACY_STEP_" . strtoupper($step) . "'", $language);
            self::assertStringContainsString("'_MA_XTRACY_STEP_" . strtoupper($step) . "_FIX'", $language);
        }
    }

    public function testNoTextTellsPeopleToRunComposerWithoutTheWarning(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['README.md', 'docs/TUTORIAL.md', 'docs/install.txt', 'language/english/help/help.tpl'] as $file) {
            $text = (string) file_get_contents($root . '/' . $file);
            $command = strpos($text, 'composer require tracy/tracy');
            self::assertIsInt($command, $file);
            $before = substr($text, 0, $command);
            self::assertStringContainsString('composer.dist.json composer.json', $before, $file);
            self::assertStringContainsString('composer.dist.lock composer.lock', $before, $file);
        }
        foreach (['preloads/core.php', 'include/install.php', 'language/english/modinfo.php'] as $file) {
            self::assertStringNotContainsString('composer require', (string) file_get_contents($root . '/' . $file), $file);
        }
    }

    public function testTheQueriesAreShownEscaped(): void
    {
        $page = new ErrorPage([['sql' => 'SELECT 1', 'query_time' => null, 'error' => null, 'errno' => null], 'broken']);
        $page->log('debug', '', ['channel' => 'Blocks', 'name' => 'x']);
        $page->log('debug', '', ['channel' => 'Queries', 'sql' => 'SELECT "<b>"', 'query_time' => 0.00123, 'error' => null, 'errno' => null]);
        $page->log('error', '', ['channel' => 'Queries', 'sql' => 'SELCT', 'query_time' => 0.5, 'error' => 'You have <i>an error', 'errno' => 1064]);
        self::assertNull($page->panel(new \RuntimeException()));
        $panel = $page->panel(null);
        self::assertIsArray($panel);
        self::assertSame('Database queries (3)', $panel['tab']);
        self::assertStringContainsString('SELECT &quot;&lt;b&gt;&quot;', $panel['panel']);
        self::assertStringContainsString('1.23 ms', $panel['panel']);
        self::assertStringContainsString('1064 You have &lt;i&gt;an error', $panel['panel']);
    }

    public function testManyQueriesDoNotFillTheMemory(): void
    {
        $page = new ErrorPage();
        for ($i = 1; $i <= ErrorPage::SHOWN + 50; ++$i) {
            $page->log('debug', '', ['channel' => 'Queries', 'sql' => 'SELECT ' . $i . ';']);
        }
        $panel = $page->panel(null);
        self::assertIsArray($panel);
        self::assertSame('Database queries (250)', $panel['tab']);
        self::assertStringContainsString('<td>51</td>', $panel['panel']);
        self::assertStringNotContainsString('SELECT 50;', $panel['panel']);
        self::assertStringContainsString('<td>250</td>', $panel['panel']);
    }

    #[DataProvider('names')]
    public function testSecretsAreKnownByTheirName(string $name, bool $secret): void
    {
        self::assertSame($secret, ErrorPage::isSecret($name));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function names(): iterable
    {
        foreach (['XOOPS_DB_PASS', 'XOOPS_DB_SALT', 'pf_password', 'passwd', 'pass', 'XOOPS_TOKEN_REQUEST', 'api_key', 'xoopsUserPwd', 'remember_me', 'PHPSESSID'] as $name) {
            yield $name => [$name, true];
        }
        foreach (['XOOPS_DB_NAME', 'XOOPS_URL', 'uname', 'passenger', 'compass_direction', 'keywords', 'session', 'sql'] as $name) {
            yield $name => [$name, false];
        }
    }
}
