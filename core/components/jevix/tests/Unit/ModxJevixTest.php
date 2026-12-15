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

/**
 * ModxJevix subclass exercising the pre/postProcess extension hooks (#10).
 */
class HookedModxJevix extends ModxJevix
{
    public function preProcess($text)
    {
        return '<b>pre</b> ' . $text;
    }

    public function postProcess($text)
    {
        return $text . ' <b>post</b>';
    }
}

class ThrowingPreModxJevix extends ModxJevix
{
    public function preProcess($text)
    {
        throw new Error('pre boom');
    }
}

class ThrowingPostModxJevix extends ModxJevix
{
    public function postProcess($text)
    {
        throw new Error('post boom');
    }
}

class InvalidPreModxJevix extends ModxJevix
{
    public function preProcess($text)
    {
        return [];
    }
}

class InvalidPostModxJevix extends ModxJevix
{
    public function postProcess($text)
    {
        return null;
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
            'cfgSetTagShort' => new stdClass(),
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

    public function testConfigIsAppliedInConstructorAndProcessingIsRepeatable(): void
    {
        $jevix = $this->jevix([
            'cfgAllowTags' => 'p',
            'cfgSetAutoReplace' => '[["(c)"],["©"]]',
        ]);

        // Configuration must already be applied before any process() call.
        // (Reflection properties are accessible by default since PHP 8.1.)
        $prop = new ReflectionProperty('Jevix', 'autoReplace');
        self::assertSame(['from' => ['(c)'], 'to' => ['©']], $prop->getValue($jevix->jevix));

        $first = $jevix->process('(c) test');
        $second = $jevix->process('(c) test');
        self::assertSame('© test', $first);
        self::assertSame($first, $second);
        self::assertSame(['from' => ['(c)'], 'to' => ['©']], $prop->getValue($jevix->jevix));
    }

    public function testNonCfgPrefixedPropertyIsIgnoredSilently(): void
    {
        // Real cfgSetAutoBrMode=false must win; xcfg*/mycfg* keys merely
        // containing "cfg" must be skipped silently (no unknown-method log).
        $jevix = $this->jevix([
            'cfgAllowTags' => 'p',
            'cfgSetAutoBrMode' => false,
            'xcfgSetAutoBrMode' => true,
            'mycfgFoo' => 'bar',
        ]);

        $out = $jevix->process("line1\nline2");
        self::assertStringNotContainsString('<br', $out);
        self::assertSame([], $this->modx->loggedMessages());
    }

    public function testZeroStringConfigValueReachesCore(): void
    {
        $jevix = $this->jevix([
            'cfgAllowTags' => '0,p',
            'cfgSetTagShort' => '0',
        ]);

        self::assertArrayHasKey('0', $jevix->jevix->tagsRules);
        self::assertTrue($jevix->jevix->tagsRules['0'][Jevix::TR_TAG_SHORT]);
    }

    public function testPreAndPostProcessHooksAreApplied(): void
    {
        // pre hook output must pass through the parser (<b> is allowed and
        // survives); post hook output must survive untouched after parsing.
        $jevix = new HookedModxJevix($this->modx, ['cfgAllowTags' => 'p,b']);

        self::assertSame('<b>pre</b> x <b>post</b>', $jevix->process('x'));
    }

    public function testPreProcessThrowableFailsClosed(): void
    {
        $jevix = new ThrowingPreModxJevix($this->modx, ['cfgAllowTags' => 'p,b']);

        self::assertSame('&lt;b&gt;x&lt;/b&gt;', $jevix->process('<b>x</b>'));
        self::assertStringContainsString('pre boom', implode("\n", $this->modx->loggedMessages()));
    }

    public function testPostProcessThrowableKeepsParsedText(): void
    {
        $jevix = new ThrowingPostModxJevix($this->modx, ['cfgAllowTags' => 'b']);

        self::assertSame('<b>x</b>', $jevix->process('<b>x</b>'));
        self::assertStringContainsString('post boom', implode("\n", $this->modx->loggedMessages()));
    }

    public function testInvalidPreProcessReturnFailsClosed(): void
    {
        $jevix = new InvalidPreModxJevix($this->modx, ['cfgAllowTags' => 'p,b']);

        self::assertSame('&lt;b&gt;x&lt;/b&gt;', $jevix->process('<b>x</b>'));
        self::assertStringContainsString('preProcess() must return a string', implode("\n", $this->modx->loggedMessages()));
    }

    public function testInvalidPostProcessReturnKeepsParsedText(): void
    {
        $jevix = new InvalidPostModxJevix($this->modx, ['cfgAllowTags' => 'b']);

        self::assertSame('<b>x</b>', $jevix->process('<b>x</b>'));
        self::assertStringContainsString('postProcess() must return a string', implode("\n", $this->modx->loggedMessages()));
    }

    public function testUnknownCfgMethodIsLoggedOnceAcrossProcessCalls(): void
    {
        $jevix = $this->jevix([
            'cfgAllowTags' => 'p',
            'cfgNoSuchMethod' => 'a',
        ]);
        $jevix->process('x');
        $jevix->process('x');
        $jevix->process('x');

        self::assertSame(1, substr_count(implode("\n", $this->modx->loggedMessages()), 'unknown method cfgNoSuchMethod'));
    }

    public function testIntegerConfigKeysAreIgnored(): void
    {
        $jevix = $this->jevix([
            0 => 'ignored',
            123 => 'also ignored',
            'cfgAllowTags' => 'p',
        ]);

        self::assertSame('x', $jevix->process('x'));
        self::assertSame([], $this->modx->loggedMessages());
    }

    public function testConfigMutationAfterConstructionAffectsOnlyDebugFlags(): void
    {
        // cfg* settings froze at construction time...
        $jevix = $this->jevix([
            'cfgAllowTags' => 'p',
            'cfgSetAutoBrMode' => false,
        ]);
        $jevix->config['cfgSetAutoBrMode'] = true;
        self::assertStringNotContainsString('<br', $jevix->process("line1\nline2"));

        // ...but debug/logErrors flags are still read per process() call.
        $modx = new modX();
        $jevix = new ModxJevix($modx, [
            'cfgAllowTags' => 'img',
            'cfgAllowTagParams' => '{"img":["src","width"]}',
            'logErrors' => false,
        ]);
        $jevix->config['logErrors'] = true;
        $jevix->process('<img src="x.jpg" width="bad">');
        self::assertStringContainsString('Jevix errors', implode("\n", $modx->loggedMessages()));
    }

    public function testCommentsPresetStripsTablesAndHeadings(): void
    {
        $jevix = $this->jevix(['preset' => 'comments']);
        $out = $jevix->process('<h1>T</h1><table><tr><td>c</td></tr></table><p>ok</p>');

        self::assertStringNotContainsString('<h1', $out);
        self::assertStringNotContainsString('<table', $out);
        self::assertStringContainsString('<p>ok</p>', $out);
    }

    public function testExplicitConfigOverridesPreset(): void
    {
        $jevix = $this->jevix([
            'preset' => 'strict',
            'cfgAllowTags' => 'p,b',
        ]);

        self::assertSame('<b>x</b>y', $jevix->process('<b>x</b><i>y</i>'));
    }

    public function testSystemSettingPresetIsUsedWhenPresetOmitted(): void
    {
        $this->modx->settings = ['jevix_preset' => 'comments'];
        $jevix = $this->jevix([]);
        $out = $jevix->process('<table><tr><td>c</td></tr></table><p>ok</p>');

        self::assertStringNotContainsString('<table', $out);
        self::assertStringContainsString('<p>ok</p>', $out);
    }

    public function testUnknownPresetIsLoggedAndIgnored(): void
    {
        $jevix = $this->jevix([
            'preset' => 'no-such-preset',
            'cfgAllowTags' => 'p',
        ]);

        self::assertSame('x', $jevix->process('x'));
        self::assertStringContainsString('unknown preset', implode("\n", $this->modx->loggedMessages()));
    }

    public function testArticlePresetIsNoOpOverlay(): void
    {
        $jevix = $this->jevix([
            'preset' => 'article',
            'cfgAllowTags' => 'p',
        ]);

        self::assertSame('x', $jevix->process('<b>x</b>'));
    }

    public function testPresetAppliesOverShippedSnippetDefaults(): void
    {
        // Real snippet calls always carry the shipped property defaults;
        // the preset must still take effect for values the caller did
        // not customize (caught by the MODX build-smoke rehearsal).
        $config = jevixDefaultConfig();
        $config['preset'] = 'comments';
        $jevix = $this->jevix($config);

        $out = $jevix->process('<table><tr><td>c</td></tr></table><p>ok</p>');
        self::assertStringNotContainsString('<table', $out);
        self::assertStringContainsString('<p>ok</p>', $out);

        // Article-only behaviours that the preset does not define must not
        // leak in through untouched shipped defaults: no YouTube iframe
        // conversion (video is not even allowed), and no exception noise
        // from article childs rules referencing disallowed tags.
        $out = $jevix->process('<video>https://youtu.be/abc123XYZ_-</video><ul><li>i</li></ul>');
        self::assertStringNotContainsString('<iframe', $out);
        self::assertStringNotContainsString('Jevix exception', implode("\n", $this->modx->loggedMessages()));
    }

    public function testArrayFormOfDefaultAllowTagsStillLosesToPreset(): void
    {
        $config = jevixDefaultConfig();
        $config['cfgAllowTags'] = array_map('trim', explode(',', $config['cfgAllowTags']));
        $config['preset'] = 'comments';
        $jevix = $this->jevix($config);

        self::assertStringNotContainsString('<table', $jevix->process('<table><tr><td>c</td></tr></table>'));
    }

    public function testNonStringPresetIsLoggedAndDoesNotFallBackToSystemSetting(): void
    {
        $this->modx->settings = ['jevix_preset' => 'comments'];
        $jevix = $this->jevix([
            'preset' => 123,
            'cfgAllowTags' => 'table,p',
        ]);

        $out = $jevix->process('<table><tr><td>c</td></tr></table>');
        self::assertStringContainsString('<table', $out);
        self::assertStringContainsString('unknown preset', implode("\n", $this->modx->loggedMessages()));
    }

    public function testUppercasePresetNameIsAccepted(): void
    {
        $jevix = $this->jevix(['preset' => 'COMMENTS']);

        self::assertStringNotContainsString('<table', $jevix->process('<table><tr><td>c</td></tr></table>'));
    }

    public function testArticlePresetMatchesShippedDefaults(): void
    {
        $method = new ReflectionMethod('ModxJevix', 'getPresetConfig');
        $article = $method->invoke($this->jevix([]), 'article');
        $defaults = jevixDefaultConfig();

        foreach ($article as $key => $value) {
            self::assertSame($value, $defaults[$key], $key);
        }
        foreach (array_keys($defaults) as $key) {
            if (strpos($key, 'cfg') === 0) {
                self::assertArrayHasKey($key, $article, $key);
            }
        }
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
