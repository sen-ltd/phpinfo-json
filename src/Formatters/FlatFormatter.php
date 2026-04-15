<?php

declare(strict_types=1);

namespace SenLtd\PhpinfoJson\Formatters;

/**
 * Emits `section.key=value` lines, one per directive. Directive rows with a
 * distinct master value are rendered as `section.key=local (master: X)`.
 */
final class FlatFormatter
{
    /**
     * @param array{sections?: array<string, array<string, mixed>>, modules?: string[], general?: array<string, string>} $data
     */
    public function format(array $data): string
    {
        $lines = [];
        foreach (($data['general'] ?? []) as $key => $val) {
            $lines[] = 'general.' . $key . '=' . $this->scalar($val);
        }
        foreach (($data['sections'] ?? []) as $section => $rows) {
            foreach ($rows as $key => $val) {
                $lines[] = $section . '.' . $key . '=' . $this->renderValue($val);
            }
        }
        foreach (($data['modules'] ?? []) as $mod) {
            $lines[] = 'modules[]=' . $mod;
        }
        return implode("\n", $lines) . "\n";
    }

    /**
     * @param mixed $val
     */
    private function renderValue(mixed $val): string
    {
        if (is_array($val)) {
            $local = $this->scalar($val['local'] ?? '');
            $master = $this->scalar($val['master'] ?? '');
            if ($local === $master) {
                return $local;
            }
            return $local . ' (master: ' . $master . ')';
        }
        return $this->scalar($val);
    }

    private function scalar(mixed $val): string
    {
        if ($val === null) {
            return '';
        }
        if (is_scalar($val)) {
            // Replace newlines with \n to keep each entry on a single line.
            return str_replace(["\n", "\r"], ['\\n', ''], (string)$val);
        }
        return json_encode($val) ?: '';
    }
}
