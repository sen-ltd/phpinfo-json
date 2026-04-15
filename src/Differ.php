<?php

declare(strict_types=1);

namespace SenLtd\PhpinfoJson;

/**
 * Compares two parsed phpinfo() shapes and returns a diff describing added,
 * removed and changed keys. The use case is "two containers claim to run the
 * same PHP stack — where do they actually differ?".
 */
final class Differ
{
    /**
     * @param array{sections: array<string, array<string, mixed>>, modules: string[], general: array<string, string>} $a
     * @param array{sections: array<string, array<string, mixed>>, modules: string[], general: array<string, string>} $b
     * @return array{
     *   added: array<string, mixed>,
     *   removed: array<string, mixed>,
     *   changed: array<string, array{from: mixed, to: mixed}>,
     *   modules: array{added: string[], removed: string[]}
     * }
     */
    public function diff(array $a, array $b): array
    {
        $flatA = $this->flatten($a['sections']);
        $flatB = $this->flatten($b['sections']);

        $added = [];
        $removed = [];
        $changed = [];

        foreach ($flatB as $key => $valB) {
            if (!array_key_exists($key, $flatA)) {
                $added[$key] = $valB;
            } elseif ($this->normalize($flatA[$key]) !== $this->normalize($valB)) {
                $changed[$key] = ['from' => $flatA[$key], 'to' => $valB];
            }
        }
        foreach ($flatA as $key => $valA) {
            if (!array_key_exists($key, $flatB)) {
                $removed[$key] = $valA;
            }
        }

        ksort($added);
        ksort($removed);
        ksort($changed);

        $modA = $a['modules'] ?? [];
        $modB = $b['modules'] ?? [];
        $modules = [
            'added'   => array_values(array_diff($modB, $modA)),
            'removed' => array_values(array_diff($modA, $modB)),
        ];
        sort($modules['added']);
        sort($modules['removed']);

        return [
            'added'   => $added,
            'removed' => $removed,
            'changed' => $changed,
            'modules' => $modules,
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $sections
     * @return array<string, mixed>
     */
    private function flatten(array $sections): array
    {
        $out = [];
        foreach ($sections as $section => $rows) {
            foreach ($rows as $key => $val) {
                $out[$section . '.' . $key] = $val;
            }
        }
        return $out;
    }

    private function normalize(mixed $val): string
    {
        if (is_array($val)) {
            ksort($val);
            $parts = [];
            foreach ($val as $k => $v) {
                $parts[] = $k . '=' . (is_scalar($v) ? (string)$v : json_encode($v));
            }
            return implode('|', $parts);
        }
        return is_scalar($val) ? (string)$val : (json_encode($val) ?: '');
    }
}
