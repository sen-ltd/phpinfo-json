<?php

declare(strict_types=1);

namespace SenLtd\PhpinfoJson\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\PhpinfoJson\Differ;
use SenLtd\PhpinfoJson\Parser;

final class DifferTest extends TestCase
{
    private function parseFixture(string $name): array
    {
        $raw = file_get_contents(__DIR__ . '/fixtures/' . $name) ?: '';
        return (new Parser())->parse($raw);
    }

    public function testDiffDetectsChanged(): void
    {
        $a = $this->parseFixture('sample.html');
        $b = $this->parseFixture('sample-b.html');
        $diff = (new Differ())->diff($a, $b);
        self::assertArrayHasKey('Core.memory_limit', $diff['changed']);
        self::assertSame('256M', $diff['changed']['Core.memory_limit']['from']['local']);
        self::assertSame('512M', $diff['changed']['Core.memory_limit']['to']['local']);
    }

    public function testDiffDetectsAdded(): void
    {
        $a = $this->parseFixture('sample.html');
        $b = $this->parseFixture('sample-b.html');
        $diff = (new Differ())->diff($a, $b);
        self::assertArrayHasKey('Core.max_execution_time', $diff['added']);
    }

    public function testDiffDetectsRemoved(): void
    {
        $a = $this->parseFixture('sample.html');
        $b = $this->parseFixture('sample-b.html');
        $diff = (new Differ())->diff($a, $b);
        self::assertArrayHasKey('Core.disable_functions', $diff['removed']);
    }

    public function testDiffDetectsModuleDeltas(): void
    {
        $a = $this->parseFixture('sample.html');
        $b = $this->parseFixture('sample-b.html');
        $diff = (new Differ())->diff($a, $b);
        self::assertContains('curl', $diff['modules']['added']);
        self::assertContains('opcache', $diff['modules']['removed']);
    }

    public function testDiffIdenticalInputsHaveEmptyDelta(): void
    {
        $a = $this->parseFixture('sample.html');
        $diff = (new Differ())->diff($a, $a);
        self::assertSame([], $diff['added']);
        self::assertSame([], $diff['removed']);
        self::assertSame([], $diff['changed']);
        self::assertSame([], $diff['modules']['added']);
        self::assertSame([], $diff['modules']['removed']);
    }
}
