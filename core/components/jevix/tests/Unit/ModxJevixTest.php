<?php
/**
 * Unit tests for the ModxJevix wrapper (modx-pro/modx-jevix#12).
 *
 * Cases that describe behaviours fixed in later issues (#10) are
 * marked incomplete on purpose: the fix PRs activate them by
 * removing the markTestIncomplete() call. (#8/#9 cases were
 * activated by their respective PRs.)
 */
/**
 * Jevix stub whose parse() always throws an Error (Throwable, not
 * Exception) to prove process() restores global state anyway (#8).
 */
class ThrowingJevixStub
{
    public function __call($name, $arguments)
    {
    }

    public function parse($text, &$errors)
    {
        throw new Error('boom');
    }
}

class ModxJevixTest extends PHPUnit\Framework\TestCase
{
    /** @var modX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new modX();
    }

    private function jevix(array $config = [])
    {
        return new ModxJevix($this->modx, $config);
    }

    public function testProcessStripsScriptWhenConfiguredAsCutWithContent(): void
    {
        $jevix = $this->jevix([
            'cfgAllowTags' => 'p,b',
            'cfgSetTagCutWithContent' => 'script',
        ]);

        self::assertSame('ok end', $jevix->process('ok <script>alert(1)</script> end'));
    }

    public function testAutoLinkStripsTrailingPunctuation(): void
    {
        $jevix = $this->jevix([
            'cfgAllowTags' => 'p,a',
            'cfgAllowTagParams' => '{"a":["href"]}',
        ]);

        self::assertSame(
            'see <a href="http://www.example.com">www.example.com</a>.',
            $jevix->process('see www.example.com.')
        );
    }

    public function testEmptyInputReturnsEmptyString(): void
    {
        self::assertSame('', $this->jevix()->process(''));
    }

    public function testUnknownCfgMethodIsLoggedAndIgnored(): void
    {
        $jevix = $this->jevix([
            'cfgAllowTags' => 'p',
            'cfgNoSuchMethod' => 'a',
        ]);

        self::assertSame('x', $jevix->process('x'));
        self::assertNotEmpty($this->modx->loggedMessages());
        self::assertStringContainsString('unknown method cfgNoSuchMethod', implode("\n", $this->modx->loggedMessages()));
    }

    public function testDebugModeRestoresLogLevelAndIniSettings(): void
    {
        $beforeLevel = $this->modx->getLogLevel();
        $beforeDisplay = ini_get('display_errors');
        $beforeReporting = ini_get('error_reporting');

        $jevix = $this->jevix([
            'cfgAllowTags' => 'p',
            'debug' => true,
        ]);
        $jevix->process('x');

        self::assertSame($beforeLevel, $this->modx->getLogLevel());
        self::assertSame($beforeDisplay, ini_get('display_errors'));
        self::assertSame($beforeReporting, ini_get('error_reporting'));
    }

    public function testLogErrorsStringFalseDisablesErrorLogging(): void
    {
        $config = [
            'cfgAllowTags' => 'img',
            'cfgAllowTagParams' => '{"img":["src","width"]}',
            'logErrors' => 'false',
        ];
        $jevix = $this->jevix($config);
        // width="bad" violates the core #int rule and produces a parse error.
        $jevix->process('<img src="x.jpg" width="bad">');

        self::assertStringNotContainsString('Jevix errors', implode("\n", $this->modx->loggedMessages()));
    }

    public function testLogErrorsTrueEnablesErrorLogging(): void
    {
        $modx = new modX();
        $jevix = new ModxJevix($modx, [
            'cfgAllowTags' => 'img',
            'cfgAllowTagParams' => '{"img":["src","width"]}',
            'logErrors' => true,
        ]);
        $jevix->process('<img src="x.jpg" width="bad">');

        self::assertStringContainsString('Jevix errors', implode("\n", $modx->loggedMessages()));
    }

    public function testAllowTagsAcceptsArrayInput(): void
    {
        $jevix = $this->jevix(['cfgAllowTags' => ['p', 'b']]);

        self::assertSame('<b>x</b>', $jevix->process('<b>x</b>'));
    }

    public function testProgrammaticArrayValueForCfgAllowTagParams(): void
    {
        $jevix = $this->jevix([
            'cfgAllowTags' => 'a',
            'cfgAllowTagParams' => ['a' => ['href']],
        ]);

        self::assertStringContainsString('<a href="http://www.example.com">', $jevix->process('www.example.com'));
    }

    public function testUnsupportedValueTypeIsLoggedAndSkipped(): void
    {
        $jevix = $this->jevix([
            'cfgAllowTags' => 'p',
            'cfgSetTagShort' => 123,
        ]);

        self::assertSame('x', $jevix->process('x'));
        self::assertStringContainsString('unsupported value type', implode("\n", $this->modx->loggedMessages()));
    }

    public function testJsonWithLeadingSpaceIsDecoded(): void
    {
        $jevix = $this->jevix([
            'cfgAllowTags' => 'a',
            'cfgAllowTagParams' => ' {"a":["href"]}',
        ]);

        self::assertStringContainsString('<a href="http://www.example.com">', $jevix->process('www.example.com'));
    }

    public function testBooleanModeMethodsAllNormalized(): void
    {
        // AutoLink off via string 'false': no anchor is generated.
        $jevix = $this->jevix([
            'cfgAllowTags' => 'p,a',
            'cfgAllowTagParams' => '{"a":["href"]}',
            'cfgSetAutoLinkMode' => 'false',
        ]);
        self::assertStringNotContainsString('<a href', $jevix->process('www.example.com'));

        // XHTML off via string 'false': <br> instead of <br/>.
        $jevix = $this->jevix([
            'cfgAllowTags' => 'p',
            'cfgSetAutoBrMode' => true,
            'cfgSetXHTMLMode' => 'false',
        ]);
        $out = $jevix->process("line1\nline2");
        self::assertStringContainsString('<br>', $out);
        self::assertStringNotContainsString('<br/>', $out);
    }

    public function testTrueBooleanEnablesAutoBr(): void
    {
        foreach ([true, 'true', '1', 1, 'yes', 'on'] as $value) {
            $jevix = $this->jevix([
                'cfgAllowTags' => 'p',
                'cfgSetAutoBrMode' => $value,
            ]);
            self::assertStringContainsString('<br', $jevix->process("line1\nline2"), 'value: ' . var_export($value, true));
        }
    }

    public function testProcessHandlesScalarAndNonScalarInputs(): void
    {
        $jevix = $this->jevix(['cfgAllowTags' => 'p']);

        self::assertSame('', $jevix->process(null));
        self::assertSame('', $jevix->process(false));
        self::assertSame('0', $jevix->process(0));
        self::assertSame('', $jevix->process(['array']));
        self::assertStringContainsString('must be a string', implode("\n", $this->modx->loggedMessages()));
    }

    public function testZeroStringInputIsProcessed(): void
    {
        self::assertSame('0', $this->jevix(jevixDefaultConfig())->process('0'));
    }

    public function testFalseBooleanDisablesAutoBr(): void
    {
        foreach (['false', '0', '', 0, false, 'no', 'off'] as $value) {
            $jevix = $this->jevix([
                'cfgAllowTags' => 'p',
                'cfgSetAutoBrMode' => $value,
            ]);
            self::assertStringNotContainsString('<br', $jevix->process("line1\nline2"), 'value: ' . var_export($value, true));
        }
    }

    public function testBrokenJsonConfigIsLoggedNotThrown(): void
    {
        $jevix = $this->jevix([
            'cfgAllowTags' => 'p',
            'cfgSetAutoReplace' => '[broken json',
        ]);

        self::assertSame('x', $jevix->process('x'));
        self::assertNotEmpty($this->modx->loggedMessages());
    }

    public function testShortTagChildsEntryDoesNotWarn(): void
    {
        $jevix = $this->jevix([
            'cfgAllowTags' => 'p,ul,li',
            'cfgSetTagChilds' => '[["ul"]]',
        ]);

        self::assertSame('x', $jevix->process('x'));
    }

    public function testCoreThrowableRestoresGlobalState(): void
    {
        $beforeLevel = $this->modx->getLogLevel();
        $beforeDisplay = ini_get('display_errors');

        $jevix = $this->jevix([
            'cfgAllowTags' => 'p',
            'debug' => true,
        ]);
        $jevix->jevix = new ThrowingJevixStub();

        // Fail closed: unprocessed markup must never leak through on error.
        self::assertSame(
            '&lt;script&gt;alert(1)&lt;/script&gt;plain',
            $jevix->process('<script>alert(1)</script>plain')
        );
        self::assertStringContainsString('boom', implode("\n", $this->modx->loggedMessages()));
        self::assertSame($beforeLevel, $this->modx->getLogLevel());
        self::assertSame($beforeDisplay, ini_get('display_errors'));
    }
}
