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

    public function testTableWithCaptionColgroupAndCellParamsIsPreserved(): void
    {
        self::assertSame(
            '<table><caption>Cap</caption><colgroup><col span="2"></colgroup><thead><tr><th scope="col" colspan="2">h</th></tr></thead><tbody><tr><td colspan="2" rowspan="3">a</td></tr></tbody></table>',
            $this->process('<table><caption>Cap</caption><colgroup><col span="2"></colgroup><thead><tr><th scope="col" colspan="2">h</th></tr></thead><tbody><tr><td colspan="2" rowspan="3">a</td></tr></tbody></table>')
        );
    }

    public function testFormattedTableWithCaptionHasNoBrInsideSections(): void
    {
        $out = $this->process("<table>\n<caption>C</caption>\n<colgroup>\n<col>\n</colgroup>\n<tbody>\n<tr>\n<td>a</td>\n</tr>\n</tbody>\n</table>");

        self::assertSame('<table><caption>C</caption><colgroup><col></colgroup><tbody><tr><td>a</td></tr></tbody></table>', $out);
        self::assertStringNotContainsString('<br', $out);
    }

    public function testOrphanTableFragmentsAreUnwrappedButContentKept(): void
    {
        // Invalid HTML by construction: a section/row/cell without its
        // required ancestors loses its wrapper, but the content (and any
        // valid inner structure) is preserved. Pinned as intended
        // sanitizer behaviour (follow-up #23).
        self::assertSame('<tr><td>x</td></tr>', $this->process('<tbody><tr><td>x</td></tr></tbody>'));
        self::assertSame('<td>x</td>', $this->process('<tr><td>x</td></tr>'));
        self::assertSame('x', $this->process('<td>x</td>'));
    }

    public function testYouTubeUrlFormsBecomeIframe(): void
    {
        $forms = [
            'watch with list param first' => '<video>https://www.youtube.com/watch?list=PL123abc&v=abc123XYZ_-</video>',
            'shorts' => '<video>https://www.youtube.com/shorts/abc123XYZ_-</video>',
            'music subdomain' => '<video>https://music.youtube.com/watch?v=abc123XYZ_-</video>',
            'direct embed' => '<video>https://www.youtube.com/embed/abc123XYZ_-</video>',
            'mobile subdomain' => '<video>https://m.youtube.com/watch?v=abc123XYZ_-</video>',
            'video tag with attributes' => '<video width="640" controls>https://youtu.be/abc123XYZ_-</video>',
            'schemeless' => '<video>youtube.com/watch?v=abc123XYZ_-</video>',
            'amp entity before v=' => '<video>https://www.youtube.com/watch?list=PL123abc&amp;v=abc123XYZ_-</video>',
            'fragment after id' => '<video>https://youtu.be/abc123XYZ_-#t=10</video>',
        ];
        foreach ($forms as $label => $input) {
            $out = $this->process($input);
            self::assertStringContainsString('src="https://www.youtube.com/embed/abc123XYZ_-"', $out, $label);
        }

        self::assertStringNotContainsString('<iframe', $this->process('<video>https://example.com/movie.mp4</video>'));
        self::assertStringNotContainsString('<iframe', $this->process('<video>https://youtube.com.evil.test/watch?v=abc123XYZ_-</video>'));
    }

    public function testStrayShortCloseTagDoesNotBreakTable(): void
    {
        self::assertSame(
            '<table><colgroup><col></colgroup><tbody><tr><td>x</td></tr></tbody></table>',
            $this->process('<table><colgroup><col></col></colgroup><tbody><tr><td>x</td></tr></tbody></table>')
        );
    }

    public function testEmptyColgroupWithSpanIsKept(): void
    {
        $out = $this->process('<table><colgroup span="2"></colgroup><tbody><tr><td>a</td></tr></tbody></table>');

        self::assertStringContainsString('<colgroup span="2"></colgroup>', $out);
    }

    public function testCellParamValidation(): void
    {
        // scope allowlist is case-insensitive (enumerated attribute)
        $out = $this->process('<table><tr><th scope="COL">h</th></tr></table>');
        self::assertStringContainsString('scope="COL"', $out);

        // Non-integer colspan is dropped (attribute only, tag survives)
        $out = $this->process('<table><tr><td colspan="2.5">a</td></tr></table>');
        self::assertStringContainsString('<td>a</td>', $out);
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

    public function testLexiconKeysCoverAllSnippetProperties(): void
    {
        $properties = array_keys(jevixDefaultConfig());
        foreach (['ru', 'en'] as $lang) {
            $_lang = [];
            include dirname(__DIR__, 2) . '/lexicon/' . $lang . '/properties.inc.php';
            foreach ($properties as $name) {
                self::assertArrayHasKey('jevix_prop_' . $name, $_lang, $lang . ' properties lexicon');
            }
            $expectedKeys = array_map(function ($name) {
                return 'jevix_prop_' . $name;
            }, $properties);
            sort($expectedKeys);
            $actualKeys = array_values(array_filter(array_keys($_lang), function ($key) {
                return strpos($key, 'jevix_prop_') === 0;
            }));
            sort($actualKeys);
            self::assertSame($expectedKeys, $actualKeys, $lang . ' properties lexicon exact key set');

            $_lang = [];
            include dirname(__DIR__, 2) . '/lexicon/' . $lang . '/default.inc.php';
            self::assertArrayHasKey('jevix_could_not_load', $_lang, $lang . ' default lexicon');
            self::assertArrayHasKey('setting_jevix_preset', $_lang, $lang . ' default lexicon (system setting)');
            self::assertArrayHasKey('setting_jevix_preset_desc', $_lang, $lang . ' default lexicon (system setting desc)');
        }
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
