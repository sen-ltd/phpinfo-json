<?php

declare(strict_types=1);

namespace SenLtd\PhpinfoJson\Formatters;

final class JsonFormatter
{
    public function __construct(private readonly bool $pretty = true)
    {
    }

    public function format(mixed $data): string
    {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        if ($this->pretty) {
            $flags |= JSON_PRETTY_PRINT;
        }
        $out = json_encode($data, $flags);
        if ($out === false) {
            return '{}';
        }
        return $out . "\n";
    }
}
