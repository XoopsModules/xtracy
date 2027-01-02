<?php declare(strict_types=1);

namespace XoopsModules\Xtracy;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * What XOOPS adds to Tracy's error page: the database queries of the request.
 * And what it takes away: the values of passwords and keys.
 *
 * XoopsLogger passes each query on to log(), also while the debug mode of XOOPS is off and
 * it keeps no list itself.
 *
 * @copyright 2000-2027 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
final class ErrorPage
{
    /** More queries than this are counted, but only the newest are shown */
    public const SHOWN = 200;

    /** Names of constants, parameters, session and cookie entries whose value nobody needs to find a fault */
    private const SECRET = '/(?<!com)pass(?:w|_|$|phrase)|pwd|secret|salt|token|(?:api|private|license|encryption)_?key|credential|remember|autologin|sess(?:ion)?_?(?:id|data)$|^(?:http_|set-)?cookie$|authorization|_pw$/i';

    /** Shown in place of a text that could not be searched for secrets */
    private const UNCHECKED = '(not shown)';

    private int $count = 0;

    /** @var list<array{sql: string, ms: float|null, error: string}> */
    private array $queries = [];

    public static function isSecret(string $name): bool
    {
        return 1 === preg_match(self::SECRET, $name) || $name === session_name();
    }

    /**
     * Tracy asks this for each value that it shows. All cookies are hidden, whatever their name is,
     * and so is a text that contains a secret: a query, or an address with a token.
     */
    public static function hides(string $name, mixed $value): bool
    {
        if (self::isSecret($name)) {
            return true;
        }

        return is_string($value)
            && ($value === ($_COOKIE[$name] ?? null) || self::maskQuery($value) !== $value || self::maskAddress($value) !== $value);
    }

    /** Hide the password of user:password@host and the value of parameters such as token in an address, with the same mark as Tracy. */
    public static function maskAddress(string $address): string
    {
        return preg_replace_callback(
            '/((?:^|[?&])([^?&=\s]++)=)[^&#\s]++/',
            static fn (array $match): string => self::isSecret(urldecode($match[2])) ? $match[1] . '*****' : $match[0],
            preg_replace('#(://[^\s/:@]*+:)[^\s/@]++(?=@)#', '${1}*****', $address) ?? self::UNCHECKED
        ) ?? self::UNCHECKED;
    }

    /** Hide the values that an INSERT or REPLACE writes to a column such as pass or sess_id. */
    private static function maskInsert(string $sql): string
    {
        if (1 !== preg_match('/^\s*+(?:INSERT|REPLACE)\b[^(]*+\(([^()]*+)\)\s*+VALUES?\s*+/i', $sql, $head)) {
            return $sql;
        }
        $secret = [];
        foreach (explode(',', $head[1]) as $i => $name) {
            if (self::isSecret(trim($name, " \t\r\n`\""))) {
                $secret[$i] = true;
            }
        }
        if ([] === $secret) {
            return $sql;
        }

        $values = substr($sql, strlen($head[0]));
        preg_match_all('/\'(?:[^\'\\\\]++|\\\\.|\'\')*+\'|"(?:[^"\\\\]++|\\\\.|"")*+"|[(),]|[^\'"(),]++/s', $values, $parts);
        if (implode('', $parts[0]) !== $values) {
            return self::UNCHECKED;
        }
        $depth = $column = $read = 0;
        $hidden = false;
        $masked = $head[0];
        foreach ($parts[0] as $part) {
            if (0 === $depth && 1 === preg_match('/\S/', $part) && ! in_array($part, ['(', ','], true)) {
                // What follows the values, such as ON DUPLICATE KEY UPDATE
                return $masked . substr($values, $read);
            }
            $read += strlen($part);
            $depth += ['(' => 1, ')' => -1][$part] ?? 0;
            if (('(' === $part && 1 === $depth) || (')' === $part && 0 === $depth)) {
                $column = 0;
                $hidden = false;
            } elseif (',' === $part && 1 === $depth) {
                ++$column;
                $hidden = false;
            } elseif ($depth > 0 && isset($secret[$column]) && ($hidden || '' !== trim($part))) {
                $part = $hidden ? '' : substr($part, 0, strspn($part, " \t\r\n")) . "'***'";
                $hidden = true;
            }
            $masked .= $part;
        }

        return $masked;
    }

    /** Hide the text that is compared with, or written to, a column such as pass or sess_id. */
    public static function maskQuery(string $sql): string
    {
        return preg_replace_callback(
            '/((?<!\w)(\w++)`?\s*+(?:=|<>|!=|\blike\b)\s*+)(\'(?:[^\'\\\\]++|\\\\.|\'\')*+\'|"(?:[^"\\\\]++|\\\\.|"")*+")/is',
            static fn (array $match): string => self::isSecret($match[2]) ? $match[1] . "'***'" : $match[0],
            self::maskInsert($sql)
        ) ?? self::UNCHECKED;
    }

    /** @param iterable<mixed> $earlier the queries that XoopsLogger has kept so far */
    public function __construct(iterable $earlier = [])
    {
        foreach ($earlier as $query) {
            if (is_array($query)) {
                $this->add($query);
            }
        }
    }

    /**
     * Called by XoopsLogger.
     *
     * @param array<string, mixed> $context
     */
    public function log(mixed $level, mixed $message, array $context = []): void
    {
        if ('Queries' === ($context['channel'] ?? '')) {
            $this->add($context);
        }
    }

    /** @return array{tab: string, panel: string}|null Tracy asks for each exception, and once without one for the page */
    public function panel(?\Throwable $exception): ?array
    {
        if ($exception instanceof \Throwable) {
            return null;
        }
        if ([] === $this->queries) {
            return ['tab' => 'Database queries (0)', 'panel' => '<p>This request has not asked the database.</p>'];
        }

        $first = $this->count - count($this->queries);
        $html = $first > 0 ? '<p>The newest ' . count($this->queries) . ' of ' . $this->count . ' queries.</p>' : '';
        $html .= '<div style="overflow-x:auto"><table><tr><th>No.</th><th>Time</th><th>Query</th></tr>';
        foreach ($this->queries as $i => $query) {
            $html .= '<tr><td>' . ($first + $i + 1) . '</td><td style="white-space:nowrap">'
                . (null === $query['ms'] ? '' : number_format($query['ms'], 2) . ' ms') . '</td><td><code>' . self::escape($query['sql']) . '</code>'
                . ('' === $query['error'] ? '' : '<br><strong style="color:#c00">' . self::escape($query['error']) . '</strong>') . '</td></tr>';
        }

        return ['tab' => 'Database queries (' . $this->count . ')', 'panel' => $html . '</table></div>'];
    }

    /** @param array<array-key, mixed> $query */
    private function add(array $query): void
    {
        $text = static fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '';
        $sql = $text($query['sql'] ?? '');
        $masked = self::maskQuery($sql);
        $error = self::maskQuery(trim($text($query['errno'] ?? '') . ' ' . $text($query['error'] ?? '')));
        if ($masked !== $sql) {
            // The database quotes a part of the query or a value in its message
            $error = preg_replace("/(\\b(?:near|entry|value:?)) '.*?'(?= at line| for |\$)/s", "\$1 '***'", $error) ?? self::UNCHECKED;
        }
        ++$this->count;
        $this->queries[] = [
            'sql' => $masked,
            'ms' => is_numeric($query['query_time'] ?? null) ? 1000 * (float) $query['query_time'] : null,
            'error' => $error,
        ];
        if (count($this->queries) > self::SHOWN) {
            array_shift($this->queries);
        }
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
