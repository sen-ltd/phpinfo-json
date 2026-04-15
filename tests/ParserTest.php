<?php

declare(strict_types=1);

namespace SenLtd\PhpinfoJson\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\PhpinfoJson\ParseException;
use SenLtd\PhpinfoJson\Parser;

final class ParserTest extends TestCase
{
    private function loadHtml(): string
    {
        $path = __DIR__ . '/fixtures/sample.html';
        return file_get_contents($path) ?: '';
    }

    private function loadText(): string
    {
        $path = __DIR__ . '/fixtures/sample.txt';
        return file_get_contents($path) ?: '';
    }

    public function testDetectFormatHtml(): void
    {
        $parser = new Parser();
        self::assertSame(Parser::FORMAT_HTML, $parser->detectFormat($this->loadHtml()));
    }

    public function testDetectFormatText(): void
    {
        $parser = new Parser();
        self::assertSame(Parser::FORMAT_TEXT, $parser->detectFormat($this->loadText()));
    }

    public function testParseHtmlReturnsSections(): void
    {
        $parser = new Parser();
        $data = $parser->parse($this->loadHtml());
        self::assertArrayHasKey('Core', $data['sections']);
        self::assertArrayHasKey('opcache', $data['sections']);
        self::assertArrayHasKey('PDO', $data['sections']);
        self::assertArrayHasKey('json', $data['sections']);
    }

    public function testParseHtmlExtractsGeneralPhpVersion(): void
    {
        $parser = new Parser();
        $data = $parser->parse($this->loadHtml());
        self::assertSame('8.2.20', $data['general']['php_version']);
        self::assertSame('Command Line Interface', $data['general']['server_api']);
        self::assertStringContainsString('Linux fixture', $data['general']['system']);
    }

    public function testParseHtmlDirectiveLocalVsMaster(): void
    {
        $parser = new Parser();
        $data = $parser->parse($this->loadHtml());
        $core = $data['sections']['Core'];
        self::assertIsArray($core['display_errors']);
        self::assertSame('Off', $core['display_errors']['local']);
        self::assertSame('On', $core['display_errors']['master']);
        self::assertSame('256M', $core['memory_limit']['local']);
        self::assertSame('128M', $core['memory_limit']['master']);
    }

    public function testParseHtmlNoValueBecomesEmptyString(): void
    {
        $parser = new Parser();
        $data = $parser->parse($this->loadHtml());
        $core = $data['sections']['Core'];
        self::assertIsArray($core['open_basedir']);
        self::assertSame('', $core['open_basedir']['local']);
        self::assertSame('', $core['open_basedir']['master']);
    }

    public function testParseHtmlMultilineDirectiveValuesPreserved(): void
    {
        $parser = new Parser();
        $data = $parser->parse($this->loadHtml());
        $core = $data['sections']['Core'];
        self::assertIsArray($core['disable_functions']);
        self::assertStringContainsString('exec', $core['disable_functions']['local']);
        self::assertStringContainsString('system', $core['disable_functions']['local']);
        self::assertStringContainsString('passthru', $core['disable_functions']['local']);
    }

    public function testParseHtmlSimpleTwoColumnRows(): void
    {
        $parser = new Parser();
        $data = $parser->parse($this->loadHtml());
        self::assertSame('enabled', $data['sections']['PDO']['PDO support']);
        self::assertSame('mysql, sqlite', $data['sections']['PDO']['PDO drivers']);
    }

    public function testParseHtmlModulesListIncludesCoreAndExtensions(): void
    {
        $parser = new Parser();
        $data = $parser->parse($this->loadHtml());
        self::assertContains('Core', $data['modules']);
        self::assertContains('PDO', $data['modules']);
        self::assertContains('json', $data['modules']);
        self::assertContains('opcache', $data['modules']);
    }

    public function testParseHtmlModulesExcludesNonModuleSections(): void
    {
        $parser = new Parser();
        $data = $parser->parse($this->loadHtml());
        self::assertNotContains('PHP Variables', $data['modules']);
    }

    public function testParseTextFallback(): void
    {
        $parser = new Parser();
        $data = $parser->parse($this->loadText());
        self::assertSame('8.2.20', $data['general']['php_version']);
        self::assertArrayHasKey('Core', $data['sections']);
        self::assertIsArray($data['sections']['Core']['memory_limit']);
        self::assertSame('256M', $data['sections']['Core']['memory_limit']['local']);
        self::assertSame('128M', $data['sections']['Core']['memory_limit']['master']);
    }

    public function testParseTextTwoColumn(): void
    {
        $parser = new Parser();
        $data = $parser->parse($this->loadText());
        self::assertSame('enabled', $data['sections']['PDO']['PDO support']);
    }

    public function testParseTextNoValue(): void
    {
        $parser = new Parser();
        $data = $parser->parse($this->loadText());
        $core = $data['sections']['Core'];
        self::assertSame('', $core['open_basedir']['local']);
        self::assertSame('', $core['open_basedir']['master']);
    }

    public function testParseAutoDetectsHtml(): void
    {
        $parser = new Parser();
        $data = $parser->parse($this->loadHtml(), Parser::FORMAT_AUTO);
        self::assertNotEmpty($data['sections']);
    }

    public function testParseEmptyThrows(): void
    {
        $this->expectException(ParseException::class);
        (new Parser())->parse('');
    }

    public function testParseUnknownFormatThrows(): void
    {
        $this->expectException(ParseException::class);
        (new Parser())->parse('anything', 'bogus');
    }

    public function testParseHtmlAcceptsUtf8Values(): void
    {
        $html = '<html><body>'
            . '<h1>PHP Version 8.2.20</h1>'
            . '<h2>Core</h2>'
            . '<table><tr class="h"><th>Directive</th><th>Local Value</th><th>Master Value</th></tr>'
            . '<tr><td class="e">date.timezone</td><td class="v">Asia/東京</td><td class="v">Asia/東京</td></tr>'
            . '</table></body></html>';
        $data = (new Parser())->parse($html);
        self::assertSame('Asia/東京', $data['sections']['Core']['date.timezone']['local']);
    }
}
