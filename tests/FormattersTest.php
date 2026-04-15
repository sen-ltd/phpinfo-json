<?php

declare(strict_types=1);

namespace SenLtd\PhpinfoJson\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\PhpinfoJson\Formatters\FlatFormatter;
use SenLtd\PhpinfoJson\Formatters\JsonFormatter;

final class FormattersTest extends TestCase
{
    public function testJsonFormatterProducesPretty(): void
    {
        $out = (new JsonFormatter())->format(['a' => 1, 'b' => [2, 3]]);
        self::assertStringContainsString("{\n", $out);
        self::assertStringContainsString('"a": 1', $out);
        self::assertStringEndsWith("\n", $out);
    }

    public function testJsonFormatterCompact(): void
    {
        $out = (new JsonFormatter(false))->format(['a' => 1]);
        self::assertStringStartsWith('{"a":1}', $out);
    }

    public function testJsonFormatterEncodesUnicode(): void
    {
        $out = (new JsonFormatter())->format(['tz' => 'Asia/東京']);
        self::assertStringContainsString('Asia/東京', $out);
    }

    public function testFlatFormatterEmitsSectionDotKey(): void
    {
        $data = [
            'general'  => ['php_version' => '8.2.20'],
            'sections' => [
                'Core' => [
                    'memory_limit' => ['local' => '256M', 'master' => '128M'],
                    'display_errors' => ['local' => 'Off', 'master' => 'Off'],
                    'PDO drivers'  => 'mysql',
                ],
            ],
            'modules'  => ['Core', 'PDO'],
        ];
        $out = (new FlatFormatter())->format($data);
        self::assertStringContainsString('general.php_version=8.2.20', $out);
        self::assertStringContainsString('Core.memory_limit=256M (master: 128M)', $out);
        self::assertStringContainsString('Core.display_errors=Off', $out);
        self::assertStringContainsString('Core.PDO drivers=mysql', $out);
        self::assertStringContainsString('modules[]=Core', $out);
    }

    public function testFlatFormatterEscapesNewlinesInValues(): void
    {
        $data = [
            'sections' => [
                'Core' => [
                    'disable_functions' => "exec\nsystem",
                ],
            ],
        ];
        $out = (new FlatFormatter())->format($data);
        self::assertStringContainsString('Core.disable_functions=exec\\nsystem', $out);
    }
}
