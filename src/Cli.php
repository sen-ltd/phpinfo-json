<?php

declare(strict_types=1);

namespace SenLtd\PhpinfoJson;

use SenLtd\PhpinfoJson\Formatters\FlatFormatter;
use SenLtd\PhpinfoJson\Formatters\JsonFormatter;

/**
 * Command-line interface. All IO is injected so tests can drive it without
 * touching real stdin / stdout / phpinfo().
 */
final class Cli
{
    public const EXIT_OK = 0;
    public const EXIT_PARSE_ERROR = 1;
    public const EXIT_BAD_ARGS = 2;

    public const VERSION = '0.1.0';

    /** @var callable():string */
    private $phpinfoSource;

    /** @var callable(string):string */
    private $fileReader;

    /** @var callable():string */
    private $stdinReader;

    /**
     * @param callable():string|null         $phpinfoSource returns raw phpinfo() output
     * @param callable(string):string|null   $fileReader    reads a file by path
     * @param callable():string|null         $stdinReader   reads all of stdin
     */
    public function __construct(
        ?callable $phpinfoSource = null,
        ?callable $fileReader = null,
        ?callable $stdinReader = null,
    ) {
        $this->phpinfoSource = $phpinfoSource ?? static fn(): string => (new PhpinfoCapture())->run();
        $this->fileReader = $fileReader ?? static function (string $path): string {
            $contents = @file_get_contents($path);
            if ($contents === false) {
                throw new ParseException("cannot read file: {$path}");
            }
            return $contents;
        };
        $this->stdinReader = $stdinReader ?? static function (): string {
            $raw = stream_get_contents(STDIN);
            return $raw === false ? '' : $raw;
        };
    }

    /**
     * @param string[] $argv
     * @param resource $stdout
     * @param resource $stderr
     */
    public function run(array $argv, $stdout, $stderr): int
    {
        $parsed = $this->parseArgs($argv);
        if (is_int($parsed)) {
            return $parsed;
        }
        if ($parsed['help']) {
            fwrite($stdout, $this->helpText());
            return self::EXIT_OK;
        }
        if ($parsed['version']) {
            fwrite($stdout, 'phpinfo-json ' . self::VERSION . "\n");
            return self::EXIT_OK;
        }

        try {
            $sourceText = $this->readSource($parsed['source']);
        } catch (ParseException $e) {
            fwrite($stderr, 'error: ' . $e->getMessage() . "\n");
            return self::EXIT_PARSE_ERROR;
        }

        try {
            $parser = new Parser();
            $data = $parser->parse($sourceText, $parsed['input']);
        } catch (ParseException $e) {
            fwrite($stderr, 'parse error: ' . $e->getMessage() . "\n");
            return self::EXIT_PARSE_ERROR;
        }

        if ($parsed['diffPath'] !== null) {
            try {
                $otherRaw = ($this->fileReader)($parsed['diffPath']);
                $other = $parser->parse($otherRaw, Parser::FORMAT_AUTO);
            } catch (ParseException $e) {
                fwrite($stderr, 'parse error (diff): ' . $e->getMessage() . "\n");
                return self::EXIT_PARSE_ERROR;
            }
            $diff = (new Differ())->diff($data, $other);
            fwrite($stdout, (new JsonFormatter())->format($diff));
            return self::EXIT_OK;
        }

        if ($parsed['onlyModules']) {
            $out = $parsed['format'] === 'flat'
                ? implode("\n", $data['modules']) . "\n"
                : (new JsonFormatter())->format($data['modules']);
            fwrite($stdout, $out);
            return self::EXIT_OK;
        }

        if ($parsed['section'] !== null) {
            $section = $this->pickSection($data['sections'], $parsed['section']);
            if ($section === null) {
                fwrite($stderr, 'section not found: ' . $parsed['section'] . "\n");
                return self::EXIT_PARSE_ERROR;
            }
            [$name, $rows] = $section;
            if ($parsed['format'] === 'flat') {
                $scoped = ['sections' => [$name => $rows]];
                fwrite($stdout, (new FlatFormatter())->format($scoped));
            } else {
                fwrite($stdout, (new JsonFormatter())->format([$name => $rows]));
            }
            return self::EXIT_OK;
        }

        if ($parsed['format'] === 'flat') {
            fwrite($stdout, (new FlatFormatter())->format($data));
        } else {
            fwrite($stdout, (new JsonFormatter())->format($data));
        }
        return self::EXIT_OK;
    }

    /**
     * @return array{source: ?string, input: string, format: string, section: ?string, onlyModules: bool, diffPath: ?string, help: bool, version: bool}|int
     */
    private function parseArgs(array $argv)
    {
        $source = null;
        $input = Parser::FORMAT_AUTO;
        $format = 'json';
        $section = null;
        $onlyModules = false;
        $diffPath = null;
        $help = false;
        $version = false;
        $positional = [];

        for ($i = 1, $n = count($argv); $i < $n; $i++) {
            $a = $argv[$i];
            switch ($a) {
                case '-h':
                case '--help':
                    $help = true;
                    break;
                case '-V':
                case '--version':
                    $version = true;
                    break;
                case '--input':
                    $i++;
                    $input = $argv[$i] ?? '';
                    break;
                case '--format':
                    $i++;
                    $format = $argv[$i] ?? '';
                    break;
                case '--section':
                    $i++;
                    $section = $argv[$i] ?? '';
                    break;
                case '--only-modules':
                    $onlyModules = true;
                    break;
                case '--diff':
                    $i++;
                    $diffPath = $argv[$i] ?? '';
                    break;
                default:
                    if (str_starts_with($a, '--')) {
                        return self::EXIT_BAD_ARGS;
                    }
                    $positional[] = $a;
            }
        }

        if (count($positional) > 1) {
            return self::EXIT_BAD_ARGS;
        }
        if ($positional !== []) {
            $source = $positional[0];
        }

        if (!in_array($input, [Parser::FORMAT_AUTO, Parser::FORMAT_HTML, Parser::FORMAT_TEXT], true)) {
            return self::EXIT_BAD_ARGS;
        }
        if (!in_array($format, ['json', 'flat'], true)) {
            return self::EXIT_BAD_ARGS;
        }

        return [
            'source'      => $source,
            'input'       => $input,
            'format'      => $format,
            'section'     => $section,
            'onlyModules' => $onlyModules,
            'diffPath'    => $diffPath,
            'help'        => $help,
            'version'     => $version,
        ];
    }

    private function readSource(?string $source): string
    {
        if ($source === null) {
            return ($this->phpinfoSource)();
        }
        if ($source === '-') {
            return ($this->stdinReader)();
        }
        return ($this->fileReader)($source);
    }

    /**
     * Case-insensitive section lookup. Returns [name, rows] or null.
     *
     * @param array<string, array<string, mixed>> $sections
     * @return array{0: string, 1: array<string, mixed>}|null
     */
    private function pickSection(array $sections, string $needle): ?array
    {
        if (isset($sections[$needle])) {
            return [$needle, $sections[$needle]];
        }
        $lower = strtolower($needle);
        foreach ($sections as $name => $rows) {
            if (strtolower($name) === $lower) {
                return [$name, $rows];
            }
        }
        return null;
    }

    private function helpText(): string
    {
        return <<<HELP
phpinfo-json — parse phpinfo() output into clean JSON

Usage:
  phpinfo-json [source] [options]

Arguments:
  source               File path, '-' for stdin, or omitted to call phpinfo()
                       inside the current PHP process.

Options:
  --input FORMAT       Force parser: auto (default), html, text
  --format FORMAT      Output: json (default), flat
  --section NAME       Only emit one section (case-insensitive, e.g. Core)
  --only-modules       Emit just the list of loaded modules
  --diff FILE          Diff against another phpinfo() dump, emit JSON diff
  -h, --help           Print this help
  -V, --version        Print version

Exit codes:
  0  success
  1  parse error or IO error
  2  bad CLI arguments

Examples:
  phpinfo-json                                # dump this container's phpinfo
  phpinfo-json phpinfo.html --format flat     # section.key=value lines
  phpinfo-json --only-modules                 # just the module list
  phpinfo-json --section opcache              # one section only
  phpinfo-json env-a.html --diff env-b.html   # compare two environments

HELP;
    }
}
