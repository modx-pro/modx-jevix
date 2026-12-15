<?php
/**
 * Tests for the shipped default snippet configuration
 * (_build/properties/properties.jevix.php) driven through ModxJevix.
 *
 * All cases, including the core-library ampersand idempotence
 * (#3, fixed in modx-pro/jevix 1.2.7), are active assertions.
 */
class DefaultConfigTest extends PHPUnit\Framework\TestCase
{
    /** @var array<string, mixed> */
    private $config;

    protected function setUp(): void
    {
        $this->config = jevixDefaultConfig();
    }

    private function process($text)
    {
        $modx = new modX();
        $jevix = new ModxJevix($modx, $this->config);

        return $jevix->process($text);
    }

    public function testScriptIsCutWithContent(): void
    {
        self::assertSame('ok end', $this->process('ok <script>alert(1)</script> end'));
    }

    public function testYouTubeWatchUrlBecomesIframe(): void
    {
        // http:// input must still produce an https:// embed (no mixed content).
        $out = $this->process('<video>http://www.youtube.com/watch?v=abc123XYZ_-&t=10s</video>');

        self::assertStringContainsString('<iframe', $out);
        self::assertStringContainsString('src="https://www.youtube.com/embed/abc123XYZ_-"', $out);
        self::assertStringContainsString('allow="accelerometer; autoplay; encrypted-media; picture-in-picture"', $out);
        self::assertStringContainsString('title="YouTube video player"', $out);
        self::assertStringContainsString('loading="lazy"', $out);
        self::assertStringContainsString('referrerpolicy="strict-origin-when-cross-origin"', $out);
        self::assertStringNotContainsString('frameborder', $out);
    }

    public function testYouTubeShortUrlBecomesIframe(): void
    {
        $out = $this->process('<video>https://youtu.be/abc123XYZ_-?t=42</video>');

        self::assertStringContainsString('<iframe', $out);
        self::assertStringContainsString('src="https://www.youtube.com/embed/abc123XYZ_-"', $out);
        self::assertStringContainsString('allow="accelerometer; autoplay; encrypted-media; picture-in-picture"', $out);
        self::assertStringContainsString('title="YouTube video player"', $out);
        self::assertStringContainsString('loading="lazy"', $out);
        self::assertStringContainsString('referrerpolicy="strict-origin-when-cross-origin"', $out);
        self::assertStringNotContainsString('frameborder', $out);
    }

    public function testPlainTableIsPreserved(): void
    {
        self::assertSame(
            '<table><tr><td>a</td><td>b</td></tr></table>',
            $this->process('<table><tr><td>a</td><td>b</td></tr></table>')
        );
    }

    public static function xssProvider(): array
    {
        return [
            'img onerror dropped' => [
                '<img src="http://x.test/a.png" onerror="alert(1)">',
                'onerror',
            ],
            'a javascript href dropped' => [
                '<a href="javascript:alert(1)">click</a>',
                'javascript:',
            ],
            'style attribute dropped' => [
                '<p style="color:red">text</p>',
                'style=',
            ],
            'svg onload dropped' => [
                '<svg onload="alert(1)"></svg>text',
                'onload',
            ],
        ];
    }

    #[PHPUnit\Framework\Attributes\DataProvider('xssProvider')]
    public function testXssPayloadsAreNeutralized($input, $forbidden): void
    {
        $out = $this->process($input);

        self::assertStringNotContainsString($forbidden, mb_strtolower($out, 'UTF-8'));
    }

    public function testBlockquoteIsPreserved(): void
    {
        self::assertSame('<blockquote>quoted</blockquote>', $this->process('<blockquote>quoted</blockquote>'));
    }

    public function testTableWithTbodyIsPreserved(): void
    {
        self::assertSame(
            '<table><tbody><tr><td>a</td></tr></tbody></table>',
            $this->process('<table><tbody><tr><td>a</td></tr></tbody></table>')
        );
    }

    public function testTableWithTheadAndTfootIsPreserved(): void
    {
        self::assertSame(
            '<table><thead><tr><th>h</th></tr></thead><tbody><tr><td>a</td></tr></tbody><tfoot><tr><td>f</td></tr></tfoot></table>',
            $this->process('<table><thead><tr><th>h</th></tr></thead><tbody><tr><td>a</td></tr></tbody><tfoot><tr><td>f</td></tr></tfoot></table>')
        );
    }

    public function testTargetBlankLinkGetsNoopenerRel(): void
    {
        $out = $this->process('<a href="http://example.com" target="_blank">x</a>');

        self::assertStringContainsString('target="_blank"', $out);
        self::assertStringContainsString('rel="noopener noreferrer"', $out);

        // An author-provided rel is merged by the core for target=_blank:
        // author tokens (except opener) are kept, noopener/noreferrer enforced.
        $out = $this->process('<a href="http://example.com" target="_blank" rel="opener nofollow">x</a>');
        self::assertStringContainsString('rel="nofollow noopener noreferrer"', $out);
        self::assertStringNotContainsString('rel="opener', $out);
    }

    public function testInvalidTargetValueIsDropped(): void
    {
        $out = $this->process('<a href="http://example.com" target="evilframe">x</a>');

        self::assertStringContainsString('href="http://example.com"', $out);
        self::assertStringNotContainsString('evilframe', $out);
    }

    public function testFormattedTableHasNoBrInsideSections(): void
    {
        $out = $this->process("<table>\n<thead>\n<tr><th>h</th></tr>\n</thead>\n<tbody>\n<tr><td>a</td></tr>\n</tbody>\n</table>");

        self::assertStringContainsString('<thead>', $out);
        self::assertStringContainsString('<tbody>', $out);
        self::assertStringNotContainsString('<br', $out);
    }

    public function testImgObsoleteAttributesAreDropped(): void
    {
        $out = $this->process('<img src="x.jpg" align="right" hspace="5" vspace="6">');

        self::assertStringNotContainsString('align=', $out);
        self::assertStringNotContainsString('hspace=', $out);
        self::assertStringNotContainsString('vspace=', $out);
    }

    public function testEntityObfuscatedJavascriptUrlsAreDropped(): void
    {
        $cases = [
            'jav&#97;script:alert(1)',
            'javascript&#58;alert(1)',
            'java&Tab;script:alert(1)',
            'java&#9;script:alert(1)',
            'JAV&#65;SCRIPT:alert(1)',
            'JAV&#X41;SCRIPT:alert(1)',
        ];
        foreach ($cases as $href) {
            $out = $this->process('<a href="' . $href . '">x</a>');
            self::assertStringNotContainsString('href=', $out, $href);
            self::assertStringNotContainsString('javascript', mb_strtolower($out, 'UTF-8'), $href);
        }

        // Functional counterpart: entity-encoded email still gets mailto:
        // (browsers decode &#64; to @, validation sees the decoded value).
        $out = $this->process('<a href="mail&#64;yandex.ru">x</a>');
        self::assertStringContainsString('mailto:mail&#64;yandex.ru', $out);
    }

    public function testRepeatedProcessingIsIdempotentForAmpersandInHref(): void
    {
        $input = '<a href="http://x.test/?a=1&b=2" title="a & b">l</a>';
        $once = $this->process($input);

        self::assertStringContainsString('href="http://x.test/?a=1&amp;b=2"', $once);
        self::assertStringContainsString('title="a &amp; b"', $once);
        self::assertSame($once, $this->process($once));

        // Text nodes were already idempotent in the core; keep them pinned.
        $textOnce = $this->process('Tom & Jerry');
        self::assertSame('Tom &amp; Jerry', $textOnce);
        self::assertSame($textOnce, $this->process($textOnce));
    }
}
