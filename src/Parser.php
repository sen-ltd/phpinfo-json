<?php

declare(strict_types=1);

namespace SenLtd\PhpinfoJson;

/**
 * Parses phpinfo() output into a structured array shape:
 *
 *   [
 *     'sections' => [
 *       '<section name>' => [
 *         '<key>' => string | ['local' => string, 'master' => string],
 *         ...
 *       ],
 *     ],
 *     'modules'  => ['ext1', 'ext2', ...],
 *     'general'  => [
 *       'php_version'   => '8.2.20',
 *       'system'        => 'Linux ...',
 *       ...
 *     ],
 *   ]
 *
 * Supports both HTML (default) and text (`php -i`) formats.
 */
final class Parser
{
    public const FORMAT_AUTO = 'auto';
    public const FORMAT_HTML = 'html';
    public const FORMAT_TEXT = 'text';

    /**
     * @return array{sections: array<string, array<string, mixed>>, modules: string[], general: array<string, string>}
     */
    public function parse(string $source, string $format = self::FORMAT_AUTO): array
    {
        $format = $format === self::FORMAT_AUTO ? $this->detectFormat($source) : $format;
        if ($format === self::FORMAT_HTML) {
            return $this->parseHtml($source);
        }
        if ($format === self::FORMAT_TEXT) {
            return $this->parseText($source);
        }
        throw new ParseException("unknown format: {$format}");
    }

    public function detectFormat(string $source): string
    {
        // phpinfo() HTML output always includes <table tags; text output does not.
        return stripos($source, '<table') !== false ? self::FORMAT_HTML : self::FORMAT_TEXT;
    }

    /**
     * @return array{sections: array<string, array<string, mixed>>, modules: string[], general: array<string, string>}
     */
    private function parseHtml(string $source): array
    {
        if (trim($source) === '') {
            throw new ParseException('empty input');
        }

        $prev = libxml_use_internal_errors(true);
        $doc = new \DOMDocument();
        // phpinfo() emits an HTML fragment wrapped in <html>; DOMDocument needs a hint.
        $wrapped = '<?xml encoding="UTF-8"?>' . $source;
        $loaded = $doc->loadHTML($wrapped, LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if ($loaded === false) {
            throw new ParseException('failed to parse HTML');
        }

        $xpath = new \DOMXPath($doc);

        $sections = [];
        $general = $this->extractGeneralFromHtml($xpath);

        // phpinfo() structure: each section is a <h2>Section Name</h2> followed
        // by a <table> of <tr><td>key</td><td>value</td>[<td>master</td>]</tr>.
        // We walk <h2> elements in document order and pick up the next <table>
        // sibling (or descendant within the wrapping <div>).
        $h2Nodes = $xpath->query('//h2');
        if ($h2Nodes === false || $h2Nodes->length === 0) {
            // Fall back: some phpinfo themes use <h1> for section headers.
            $h2Nodes = $xpath->query('//h1');
        }
        if ($h2Nodes !== false) {
            foreach ($h2Nodes as $h2) {
                $name = trim($h2->textContent);
                if ($name === '' || stripos($name, 'phpinfo') !== false || stripos($name, 'php version') !== false) {
                    continue;
                }
                $tables = $this->tablesBefore($h2, $xpath);
                $rows = [];
                foreach ($tables as $table) {
                    foreach ($this->extractTableRows($table, $xpath) as $k => $v) {
                        $rows[$k] = $v;
                    }
                }
                if ($rows !== []) {
                    $sections[$name] = $rows;
                }
            }
        }

        $modules = $this->extractModulesFromSections($sections);

        return [
            'sections' => $sections,
            'modules'  => $modules,
            'general'  => $general,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function extractGeneralFromHtml(\DOMXPath $xpath): array
    {
        $general = [];
        // phpinfo() puts "PHP Version 8.x.y" in the first <h1> inside .center or at top.
        $h1 = $xpath->query('//h1');
        if ($h1 !== false && $h1->length > 0) {
            $text = trim($h1->item(0)->textContent);
            if (preg_match('/PHP Version\s+([0-9][^\s<]*)/i', $text, $m) === 1) {
                $general['php_version'] = $m[1];
            }
        }
        // System info is often in the first data table's first row ("System").
        $rows = $xpath->query('//table//tr');
        if ($rows !== false) {
            foreach ($rows as $tr) {
                $tds = $xpath->query('./td', $tr);
                if ($tds === false || $tds->length < 2) {
                    continue;
                }
                $key = trim($tds->item(0)->textContent);
                $val = trim($tds->item(1)->textContent);
                if ($key === 'System' && !isset($general['system'])) {
                    $general['system'] = $val;
                }
                if ($key === 'Build Date' && !isset($general['build_date'])) {
                    $general['build_date'] = $val;
                }
                if ($key === 'Server API' && !isset($general['server_api'])) {
                    $general['server_api'] = $val;
                }
            }
        }
        return $general;
    }

    /**
     * Collect every <table> between this <h2> and the next <h2> (or end of doc).
     * phpinfo() often splits a single section across multiple consecutive tables
     * — e.g. Core has one table for "PHP Version" and a second for directives.
     *
     * @return \DOMElement[]
     */
    private function tablesBefore(\DOMNode $h2, \DOMXPath $xpath): array
    {
        $tables = [];
        $node = $h2->nextSibling;
        while ($node !== null) {
            if ($node instanceof \DOMElement) {
                $name = strtolower($node->nodeName);
                if ($name === 'h2' || $name === 'h1') {
                    break;
                }
                if ($name === 'table') {
                    $tables[] = $node;
                } else {
                    $inner = $xpath->query('.//table', $node);
                    if ($inner !== false) {
                        foreach ($inner as $t) {
                            /** @var \DOMElement $t */
                            $tables[] = $t;
                        }
                    }
                }
            }
            $node = $node->nextSibling;
        }
        return $tables;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractTableRows(\DOMElement $table, \DOMXPath $xpath): array
    {
        $out = [];
        $rows = $xpath->query('.//tr', $table);
        if ($rows === false) {
            return $out;
        }
        foreach ($rows as $tr) {
            $tds = $xpath->query('./td', $tr);
            if ($tds === false) {
                continue;
            }
            $count = $tds->length;
            if ($count < 2) {
                continue;
            }
            $key = $this->cleanCell($tds->item(0)->textContent);
            if ($key === '') {
                continue;
            }
            if ($count >= 3) {
                // Directive | Local Value | Master Value
                $local = $this->cleanCell($tds->item(1)->textContent);
                $master = $this->cleanCell($tds->item(2)->textContent);
                $out[$key] = [
                    'local'  => $local,
                    'master' => $master,
                ];
            } else {
                $out[$key] = $this->cleanCell($tds->item(1)->textContent);
            }
        }
        return $out;
    }

    private function cleanCell(string $raw): string
    {
        // phpinfo() uses "\n" inside cells for multi-line values and "no value"
        // literally for unset entries. Normalize whitespace but preserve newlines.
        $s = str_replace(["\r\n", "\r"], "\n", $raw);
        // Collapse runs of spaces/tabs but keep newlines.
        $s = preg_replace('/[ \t]+/', ' ', $s) ?? $s;
        $lines = array_map('trim', explode("\n", $s));
        $lines = array_values(array_filter($lines, static fn(string $l): bool => $l !== ''));
        $joined = implode("\n", $lines);
        // Normalize <i>no value</i> / "no value" to empty string for downstream.
        if (strcasecmp($joined, 'no value') === 0) {
            return '';
        }
        return $joined;
    }

    /**
     * @param array<string, array<string, mixed>> $sections
     * @return string[]
     */
    private function extractModulesFromSections(array $sections): array
    {
        // A "module" = any section that looks like an extension name. phpinfo()
        // typically has a "Core" section plus one section per loaded extension.
        // We filter out the obvious non-module sections.
        $skip = [
            'PHP License',
            'PHP Variables',
            'Environment',
            'Apache Environment',
            'HTTP Headers Information',
            'Additional Modules',
            'Registered PHP Streams',
            'Registered Stream Socket Transports',
            'Registered Stream Filters',
            'Configuration',
            'PHP Core',
        ];
        $modules = [];
        foreach (array_keys($sections) as $name) {
            if (in_array($name, $skip, true)) {
                continue;
            }
            // Heuristic: section names with spaces are usually not extension names
            // EXCEPT a handful of well-known multi-word extensions.
            $multiWordOk = ['Zend OPcache', 'Zend Optimizer'];
            if (str_contains($name, ' ') && !in_array($name, $multiWordOk, true)) {
                continue;
            }
            $modules[] = $name;
        }
        // "Core" is always loaded; include it explicitly for completeness.
        if (isset($sections['Core']) && !in_array('Core', $modules, true)) {
            array_unshift($modules, 'Core');
        }
        return array_values(array_unique($modules));
    }

    /**
     * @return array{sections: array<string, array<string, mixed>>, modules: string[], general: array<string, string>}
     */
    private function parseText(string $source): array
    {
        if (trim($source) === '') {
            throw new ParseException('empty input');
        }

        $sections = [];
        $general = [];
        $currentSection = null;
        /** @var array<string, mixed> $currentRows */
        $currentRows = [];

        $lines = preg_split('/\r\n|\r|\n/', $source) ?: [];
        $flush = function () use (&$sections, &$currentSection, &$currentRows): void {
            if ($currentSection !== null && $currentRows !== []) {
                $sections[$currentSection] = $currentRows;
            }
            $currentRows = [];
        };

        foreach ($lines as $rawLine) {
            $line = rtrim($rawLine);
            if ($line === '') {
                continue;
            }
            if (str_starts_with($line, 'phpinfo()')) {
                continue;
            }
            // General top-of-file lines.
            if (preg_match('/^PHP Version\s*=>\s*(.+)$/', $line, $m) === 1) {
                $general['php_version'] = trim($m[1]);
                continue;
            }
            if (preg_match('/^System\s*=>\s*(.+)$/', $line, $m) === 1) {
                $general['system'] = trim($m[1]);
                continue;
            }
            if (preg_match('/^Server API\s*=>\s*(.+)$/', $line, $m) === 1) {
                $general['server_api'] = trim($m[1]);
                continue;
            }

            // Section headers in text mode are lines that do NOT contain '=>'
            // and are not separator rules.
            if (preg_match('/^-{3,}$/', $line) === 1) {
                continue;
            }
            if (!str_contains($line, '=>')) {
                // New section header.
                $flush();
                $currentSection = trim($line);
                $currentRows = [];
                continue;
            }

            if ($currentSection === null) {
                // Value before any section — put it in an implicit "General" bucket.
                $currentSection = 'General';
            }

            $parts = explode('=>', $line);
            if (count($parts) === 3) {
                // "Directive => local => master"
                $key = trim($parts[0]);
                $local = trim($parts[1]);
                $master = trim($parts[2]);
                if ($key === 'Directive' && $local === 'Local Value') {
                    continue; // header row
                }
                $currentRows[$key] = [
                    'local'  => $local === 'no value' ? '' : $local,
                    'master' => $master === 'no value' ? '' : $master,
                ];
            } elseif (count($parts) === 2) {
                $key = trim($parts[0]);
                $val = trim($parts[1]);
                if ($val === 'no value') {
                    $val = '';
                }
                $currentRows[$key] = $val;
            }
        }
        $flush();

        $modules = $this->extractModulesFromSections($sections);

        return [
            'sections' => $sections,
            'modules'  => $modules,
            'general'  => $general,
        ];
    }
}
