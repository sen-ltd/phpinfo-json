<?php

declare(strict_types=1);

namespace SenLtd\PhpinfoJson;

/**
 * Captures the HTML output of phpinfo() from the currently running PHP
 * interpreter, via output buffering. This is the default source when no file
 * argument is passed on the command line.
 *
 * The function is wrapped so tests can inject a fake via a callable and
 * exercise the buffering path without depending on the real phpinfo().
 */
final class PhpinfoCapture
{
    /** @var callable():void */
    private $callable;

    /**
     * @param callable():void|null $callable optional override, defaults to
     *                                       the real phpinfo() function
     */
    public function __construct(?callable $callable = null)
    {
        $this->callable = $callable ?? static function (): void {
            phpinfo();
        };
    }

    public function run(): string
    {
        if (ob_start() === false) {
            throw new ParseException('failed to start output buffer');
        }
        try {
            ($this->callable)();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw new ParseException('phpinfo() threw: ' . $e->getMessage(), 0, $e);
        }
        $out = ob_get_clean();
        if ($out === false || $out === '') {
            throw new ParseException('phpinfo() produced no output');
        }
        return $out;
    }
}
