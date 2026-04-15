<?php

declare(strict_types=1);

namespace SenLtd\PhpinfoJson\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\PhpinfoJson\ParseException;
use SenLtd\PhpinfoJson\PhpinfoCapture;

final class PhpinfoCaptureTest extends TestCase
{
    public function testRunWithInjectedCallable(): void
    {
        $capture = new PhpinfoCapture(static function (): void {
            echo '<h1>PHP Version 8.2.20</h1><table><tr><td>System</td><td>Linux</td></tr></table>';
        });
        $out = $capture->run();
        self::assertStringContainsString('PHP Version 8.2.20', $out);
    }

    public function testEmptyOutputThrows(): void
    {
        $capture = new PhpinfoCapture(static function (): void {
            // intentionally produce nothing
        });
        $this->expectException(ParseException::class);
        $capture->run();
    }

    public function testCallableThrowWrapped(): void
    {
        $capture = new PhpinfoCapture(static function (): void {
            throw new \RuntimeException('boom');
        });
        $this->expectException(ParseException::class);
        $capture->run();
    }

    public function testDefaultCallableUsesRealPhpinfo(): void
    {
        // Exercises the default code path inside the test runner itself.
        $capture = new PhpinfoCapture();
        $out = $capture->run();
        self::assertNotSame('', $out);
        self::assertStringContainsString('PHP', $out);
    }
}
