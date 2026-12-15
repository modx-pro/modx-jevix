<?php
/**
 * Tests for the shipped default snippet configuration
 * (_build/properties/properties.jevix.php) driven through ModxJevix.
 *
 * Cases describing behaviours fixed in later issues (#11, #2, #3)
 * are marked incomplete on purpose; their fix PRs activate them.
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
        // Variable, not a temporary: ModxJevix::__construct takes modX by
        // reference (to be removed in modx-pro/modx-jevix#8).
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
        $out = $this->process('<video>https://www.youtube.com/watch?v=abc123XYZ_-&t=10s</video>');

        self::assertStringContainsString('<iframe', $out);
        self::assertStringContainsString('src="https://www.youtube.com/embed/abc123XYZ_-"', $out);
    }

    public function testYouTubeShortUrlBecomesIframe(): void
    {
        $out = $this->process('<video>https://youtu.be/abc123XYZ_-</video>');

        self::assertStringContainsString('<iframe', $out);
        self::assertStringContainsString('src="https://www.youtube.com/embed/abc123XYZ_-"', $out);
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

    // --- Behaviours that are broken today; activated by the fix PRs ---

    public function testBlockquoteIsPreserved(): void
    {
        self::markTestIncomplete('Known bug (modx-pro/modx-jevix#11): blockquote is in cfgSetTagBlockType defaults but missing from cfgAllowTags, so it is stripped. Activate in the #11 PR.');
        self::assertSame('<blockquote>quoted</blockquote>', $this->process('<blockquote>quoted</blockquote>'));
    }

    public function testTableWithTbodyIsPreserved(): void
    {
        self::markTestIncomplete('Known bug (modx-pro/modx-jevix#11, child of #2): tbody is not in cfgAllowTags defaults, table markup collapses. Activate in the #11 PR.');
        self::assertSame(
            '<table><tbody><tr><td>a</td></tr></tbody></table>',
            $this->process('<table><tbody><tr><td>a</td></tr></tbody></table>')
        );
    }

    public function testRepeatedProcessingIsIdempotentForAmpersandInHref(): void
    {
        self::markTestIncomplete('Known bug (modx-pro/modx-jevix#3): a second pass turns &amp; into &amp;amp; in href attributes. Fix belongs to the core library (modx-pro/jevix) plus a version bump; activate here afterwards.');
        $input = '<a href="http://x.test/?a=1&b=2">l</a>';
        $once = $this->process($input);

        self::assertSame($once, $this->process($once));
    }
}
