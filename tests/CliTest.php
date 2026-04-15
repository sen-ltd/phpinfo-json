<?php

declare(strict_types=1);

namespace SenLtd\PhpinfoJson\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\PhpinfoJson\Cli;

final class CliTest extends TestCase
{
    /**
     * @return array{0: Cli, 1: resource, 2: resource}
     */
    private function cli(?callable $phpinfo = null, ?callable $stdin = null): array
    {
        $fileReader = static function (string $path): string {
            $c = @file_get_contents($path);
            if ($c === false) {
                throw new \SenLtd\PhpinfoJson\ParseException("cannot read file: {$path}");
            }
            return $c;
        };
        $phpinfo ??= static fn(): string => file_get_contents(__DIR__ . '/fixtures/sample.html') ?: '';
        $stdin ??= static fn(): string => '';
        $cli = new Cli($phpinfo, $fileReader, $stdin);
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        if ($out === false || $err === false) {
            $this->fail('failed to open memory streams');
        }
        return [$cli, $out, $err];
    }

    private function read($stream): string
    {
        rewind($stream);
        return stream_get_contents($stream) ?: '';
    }

    public function testHelpFlag(): void
    {
        [$cli, $out, $err] = $this->cli();
        $code = $cli->run(['phpinfo-json', '--help'], $out, $err);
        self::assertSame(Cli::EXIT_OK, $code);
        self::assertStringContainsString('phpinfo-json', $this->read($out));
        self::assertStringContainsString('--diff', $this->read($out));
    }

    public function testVersionFlag(): void
    {
        [$cli, $out, $err] = $this->cli();
        $code = $cli->run(['phpinfo-json', '-V'], $out, $err);
        self::assertSame(Cli::EXIT_OK, $code);
        self::assertStringContainsString('phpinfo-json ' . Cli::VERSION, $this->read($out));
    }

    public function testDefaultUsesInjectedPhpinfoSource(): void
    {
        [$cli, $out, $err] = $this->cli();
        $code = $cli->run(['phpinfo-json'], $out, $err);
        self::assertSame(Cli::EXIT_OK, $code);
        $data = json_decode($this->read($out), true);
        self::assertIsArray($data);
        self::assertArrayHasKey('sections', $data);
        self::assertArrayHasKey('Core', $data['sections']);
    }

    public function testFilePositionalArgument(): void
    {
        [$cli, $out, $err] = $this->cli();
        $path = __DIR__ . '/fixtures/sample.html';
        $code = $cli->run(['phpinfo-json', $path], $out, $err);
        self::assertSame(Cli::EXIT_OK, $code);
        self::assertStringContainsString('"Core"', $this->read($out));
    }

    public function testStdinSource(): void
    {
        $stdin = static fn(): string => file_get_contents(__DIR__ . '/fixtures/sample.txt') ?: '';
        [$cli, $out, $err] = $this->cli(null, $stdin);
        $code = $cli->run(['phpinfo-json', '-', '--input', 'text'], $out, $err);
        self::assertSame(Cli::EXIT_OK, $code);
        self::assertStringContainsString('"Core"', $this->read($out));
    }

    public function testSectionFilter(): void
    {
        [$cli, $out, $err] = $this->cli();
        $code = $cli->run(['phpinfo-json', '--section', 'Core'], $out, $err);
        self::assertSame(Cli::EXIT_OK, $code);
        $data = json_decode($this->read($out), true);
        self::assertIsArray($data);
        self::assertArrayHasKey('Core', $data);
        self::assertArrayHasKey('memory_limit', $data['Core']);
    }

    public function testSectionCaseInsensitive(): void
    {
        [$cli, $out, $err] = $this->cli();
        $code = $cli->run(['phpinfo-json', '--section', 'core'], $out, $err);
        self::assertSame(Cli::EXIT_OK, $code);
        self::assertStringContainsString('"Core"', $this->read($out));
    }

    public function testSectionNotFound(): void
    {
        [$cli, $out, $err] = $this->cli();
        $code = $cli->run(['phpinfo-json', '--section', 'nope'], $out, $err);
        self::assertSame(Cli::EXIT_PARSE_ERROR, $code);
        self::assertStringContainsString('section not found', $this->read($err));
    }

    public function testOnlyModulesJson(): void
    {
        [$cli, $out, $err] = $this->cli();
        $code = $cli->run(['phpinfo-json', '--only-modules'], $out, $err);
        self::assertSame(Cli::EXIT_OK, $code);
        $data = json_decode($this->read($out), true);
        self::assertIsArray($data);
        self::assertContains('Core', $data);
    }

    public function testOnlyModulesFlat(): void
    {
        [$cli, $out, $err] = $this->cli();
        $code = $cli->run(['phpinfo-json', '--only-modules', '--format', 'flat'], $out, $err);
        self::assertSame(Cli::EXIT_OK, $code);
        self::assertStringContainsString("Core\n", $this->read($out));
    }

    public function testFlatFormat(): void
    {
        [$cli, $out, $err] = $this->cli();
        $code = $cli->run(['phpinfo-json', '--format', 'flat'], $out, $err);
        self::assertSame(Cli::EXIT_OK, $code);
        self::assertStringContainsString('Core.memory_limit=', $this->read($out));
    }

    public function testDiffMode(): void
    {
        [$cli, $out, $err] = $this->cli();
        $code = $cli->run([
            'phpinfo-json',
            __DIR__ . '/fixtures/sample.html',
            '--diff',
            __DIR__ . '/fixtures/sample-b.html',
        ], $out, $err);
        self::assertSame(Cli::EXIT_OK, $code);
        $data = json_decode($this->read($out), true);
        self::assertIsArray($data);
        self::assertArrayHasKey('changed', $data);
        self::assertArrayHasKey('added', $data);
        self::assertArrayHasKey('removed', $data);
        self::assertArrayHasKey('modules', $data);
    }

    public function testUnknownFlagReturnsExit2(): void
    {
        [$cli, $out, $err] = $this->cli();
        $code = $cli->run(['phpinfo-json', '--bogus'], $out, $err);
        self::assertSame(Cli::EXIT_BAD_ARGS, $code);
    }

    public function testInvalidFormatReturnsExit2(): void
    {
        [$cli, $out, $err] = $this->cli();
        $code = $cli->run(['phpinfo-json', '--format', 'yaml'], $out, $err);
        self::assertSame(Cli::EXIT_BAD_ARGS, $code);
    }

    public function testInvalidInputReturnsExit2(): void
    {
        [$cli, $out, $err] = $this->cli();
        $code = $cli->run(['phpinfo-json', '--input', 'xml'], $out, $err);
        self::assertSame(Cli::EXIT_BAD_ARGS, $code);
    }

    public function testFileNotFoundReturnsParseError(): void
    {
        [$cli, $out, $err] = $this->cli();
        $code = $cli->run(['phpinfo-json', '/nonexistent/phpinfo.html'], $out, $err);
        self::assertSame(Cli::EXIT_PARSE_ERROR, $code);
    }
}
