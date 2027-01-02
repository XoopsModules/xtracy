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
        self::assertNull(Setup::commands($vendor), 'no list, no command: Composer would delete all other libraries');
        self::assertNull(Setup::commands(''));

        touch($this->dir . '/composer.dist.json');
        self::assertSame([
            'outdated' => false,
            'copy' => ['cp "' . $this->dir . '/composer.dist.json" "' . $this->dir . '/composer.json"'],
            'run' => 'composer update --no-dev --working-dir="' . $this->dir . '"',
        ], Setup::commands($vendor, false));
        touch($this->dir . '/composer.dist.lock');
        $commands = Setup::commands($vendor, true);
        self::assertIsArray($commands);
        self::assertCount(2, $commands['copy']);
        self::assertStringEndsWith('\\composer.dist.lock" "' . str_replace('/', '\\', $this->dir) . '\\composer.lock"', $commands['copy'][1]);
        self::assertStringStartsWith('composer update tracy/tracy --no-dev', $commands['run']);

        // The developer's own list must not be overwritten
        touch($this->dir . '/composer.json');
        mkdir($vendor . '/composer');
        file_put_contents($vendor . '/composer/installed.json', '{"packages":[{"name":"b/b","version":"2"},{"name":"a/a","version":"1"}]}');
        file_put_contents($this->dir . '/composer.lock', '{"packages":[{"name":"a/a","version":"1"},{"name":"b/b","version":"2"}]}');
        self::assertSame(['outdated' => false, 'copy' => [], 'run' => 'composer update tracy/tracy --no-dev --working-dir="' . $this->dir . '"'], Setup::commands($vendor, false));
    }

    public function testDeveloperToolsDoNotMakeTheListOld(): void
    {
        $vendor = $this->dir . '/vendor';
        mkdir($vendor . '/composer');
        file_put_contents($vendor . '/composer/installed.json', '{"packages":[{"name":"a/a","version":"1"},{"name":"tool/x","version":"9"}],"dev":true,"dev-package-names":["tool/x"]}');
        file_put_contents($this->dir . '/composer.lock', '{"packages":[{"name":"a/a","version":"1"}],"packages-dev":[{"name":"tool/x","version":"9"}]}');
        self::assertTrue(Setup::lockFits($this->dir . '/composer.lock', $vendor));
        touch($this->dir . '/composer.json');
        self::assertSame('composer update tracy/tracy --working-dir="' . $this->dir . '"', Setup::commands($vendor, false)['run'] ?? '', 'the tools stay');
    }

    public function testAnOldListIsPutAside(): void
    {
        $vendor = $this->dir . '/vendor';
        mkdir($vendor . '/composer');
        file_put_contents($vendor . '/composer/installed.json', '{"packages":[{"name":"a/a","version":"2"}]}');
        foreach (['composer.json', 'composer.dist.json', 'composer.dist.lock'] as $file) {
            touch($this->dir . '/' . $file);
        }
        file_put_contents($this->dir . '/composer.lock', '{"packages":[{"name":"a/a","version":"1"}]}');
        $commands = Setup::commands($vendor, false);
        self::assertIsArray($commands);
        self::assertTrue($commands['outdated']);
        self::assertSame(['mv', 'mv', 'cp', 'cp'], array_map(static fn (string $line): string => substr($line, 0, 2), $commands['copy']));
        self::assertStringContainsString('/composer.old.lock', $commands['copy'][1]);
        touch($this->dir . '/composer.old.json');
        self::assertStringContainsString('/composer.old2.json', Setup::commands($vendor, false)['copy'][0] ?? '', 'the first copy stays');
        self::assertFalse(Setup::lockFits($this->dir . '/missing.lock', $vendor));
        self::assertFalse(Setup::lockFits($this->dir . '/composer.lock', $this->dir));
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
        self::assertFalse(Setup::steps('?', 'xtracy', true, true)['library'], 'the folder alone is not enough');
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
            self::assertStringNotContainsString('composer require tracy', $text, $file);
            self::assertStringContainsString('composer.dist.json composer.json', $text, $file);
            self::assertStringContainsString('composer.dist.lock composer.lock', $text, $file);
            self::assertStringContainsString(Setup::REQUIRE_LINE, $text, $file);
            self::assertStringContainsString('composer update tracy/tracy --no-dev', $text, $file);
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

    public function testCookiesAreHiddenWhateverTheirNameIs(): void
    {
        $_COOKIE['my_site'] = 'signed-in-as-7';
        self::assertTrue(ErrorPage::hides('my_site', 'signed-in-as-7'));
        self::assertFalse(ErrorPage::hides('my_site', 'another value'));
        self::assertFalse(ErrorPage::hides('other', 'signed-in-as-7'));
        self::assertFalse(ErrorPage::hides('missing', null));
        unset($_COOKIE['my_site']);
    }

    public function testLongTextsAreShownComplete(): void
    {
        foreach ([str_repeat('a', 300000), str_repeat("it\\'s ", 50000), str_repeat('<a href="x.php?a=1&b=2">t</a>', 10000)] as $body) {
            $query = "UPDATE t SET body='" . $body . "', pass='%s' WHERE id=1";
            self::assertTrue(str_replace('%s', '***', $query) === ErrorPage::maskQuery(str_replace('%s', 'secret', $query)));
            self::assertTrue($body === ErrorPage::maskQuery($body));
            self::assertTrue($body === ErrorPage::maskAddress($body));
        }
    }

    public function testTextsWithSecretsAreHidden(): void
    {
        foreach (["UPDATE u SET pass='x' WHERE uid=1", '/user.php?op=a&token=abc', 'https://localhost/a.php?XOOPS_TOKEN_REQUEST=abc#x', 'my_site=1&api_key=abc'] as $text) {
            self::assertTrue(ErrorPage::hides('text', $text), $text);
        }
        foreach (["SELECT uname FROM u WHERE uid='1'", '/user.php?op=a&id=7', 'token', '', 'a = b', 7, null, ['x']] as $value) {
            self::assertFalse(ErrorPage::hides('text', $value));
        }
        self::assertTrue(ErrorPage::hides('Set-Cookie', 'my_site=abc'));
    }

    public function testSecretsInInsertsAreHidden(): void
    {
        self::assertSame(
            "INSERT INTO `u` (uname, `pass`, email) VALUES ('a,(b', '***', 'x@y.z'), ('it''s', '***', NOW()) ON DUPLICATE KEY UPDATE pass=VALUES(pass), uname='c'",
            ErrorPage::maskQuery("INSERT INTO `u` (uname, `pass`, email) VALUES ('a,(b', 'x\\'),(y', 'x@y.z'), ('it''s', CONCAT('p', 'q'), NOW()) ON DUPLICATE KEY UPDATE pass=VALUES(pass), uname='c'")
        );
        self::assertSame("INSERT INTO s (sess_id, sess_data) VALUES ('***', '***')", ErrorPage::maskQuery("INSERT INTO s (sess_id, sess_data) VALUES ('abc', 'token|s:3')"));
        foreach (["INSERT INTO t (a, b) VALUES ('pass', 1)", 'INSERT INTO t SELECT a FROM b', "REPLACE INTO t VALUES ('a')"] as $query) {
            self::assertSame($query, ErrorPage::maskQuery($query));
        }
        self::assertStringNotContainsString('open', ErrorPage::maskQuery("INSERT INTO u (pass) VALUES ('open"));
        $long = str_repeat('x', 300000);
        self::assertTrue("INSERT INTO t (body, pass) VALUES ('" . $long . "', '***')" === ErrorPage::maskQuery("INSERT INTO t (body, pass) VALUES ('" . $long . "', 'a')"));
    }

    public function testThePasswordInAnAddressIsHidden(): void
    {
        self::assertStringNotContainsString('geheim', ErrorPage::maskAddress('mysql://root:geheim@localhost:3306/db'));
        self::assertSame('http://localhost:80/a@b', ErrorPage::maskAddress('http://localhost:80/a@b'));
    }

    public function testErrorsDoNotRepeatASecret(): void
    {
        $page = new ErrorPage();
        $page->log('error', '', ['channel' => 'Queries', 'sql' => "SELECT * FROM u WHRE pass='geheim'", 'errno' => 1064, 'error' => "You have an error near 'pass='geheim'' at line 1"]);
        $page->log('error', '', ['channel' => 'Queries', 'sql' => "SELECT 1 FRM 'sichtbar'", 'errno' => 1064, 'error' => "You have an error near 'sichtbar' at line 1"]);
        $html = $page->panel(null)['panel'] ?? '';
        self::assertStringNotContainsString('geheim', $html);
        self::assertStringContainsString('1064', $html);
        self::assertStringContainsString('near &#039;sichtbar&#039; at line 1', $html);
    }

    public function testSecretsInQueriesAreHidden(): void
    {
        self::assertSame("UPDATE u SET pass = '***', uname = 'it\\'s me' WHERE `sess_id`='***' AND uid = 7", ErrorPage::maskQuery("UPDATE u SET pass = 'a\\'b''c', uname = 'it\\'s me' WHERE `sess_id`=\"xyz\" AND uid = 7"));
        self::assertSame('SELECT 1', ErrorPage::maskQuery('SELECT 1'));
    }

    #[DataProvider('names')]
    public function testSecretsAreKnownByTheirName(string $name, bool $secret): void
    {
        self::assertSame($secret, ErrorPage::isSecret($name));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function names(): iterable
    {
        foreach (['XOOPS_DB_PASS', 'XOOPS_DB_SALT', 'pf_password', 'passwd', 'pass', 'XOOPS_TOKEN_REQUEST', 'api_key', 'xoopsUserPwd', 'remember_me', 'PHPSESSID', 'Cookie', 'HTTP_COOKIE', 'PHP_AUTH_PW', 'HTTP_AUTHORIZATION'] as $name) {
            yield $name => [$name, true];
        }
        foreach (['XOOPS_DB_NAME', 'XOOPS_URL', 'uname', 'passenger', 'compass_direction', 'keywords', 'session', 'sql'] as $name) {
            yield $name => [$name, false];
        }
    }
}
