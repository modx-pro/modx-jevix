<?php
/**
 * Tests for elements/snippets/snippet.jevix.php executed in a scope
 * mimicking MODX snippet invocation (modx-pro/modx-jevix#12).
 */
class SnippetTest extends PHPUnit\Framework\TestCase
{
    private function runSnippet($input, $scriptProperties = [], $options = null, $modx = null, $setInput = true)
    {
        if ($modx === null) {
            $modx = new modX();
        }
        if (!$setInput) {
            unset($input);
        }

        return include dirname(__DIR__, 2) . '/elements/snippets/snippet.jevix.php';
    }

    public function testSnippetCallWithProperties(): void
    {
        $out = $this->runSnippet('a <b>bold</b> <script>x</script>', [
            'cfgAllowTags' => 'b',
            'cfgSetTagCutWithContent' => 'script',
        ]);

        self::assertSame('a <b>bold</b> ', $out);
    }

    public function testSnippetEscapeTagsOption(): void
    {
        $out = $this->runSnippet('see [[~1]]', [
            'cfgAllowTags' => 'p',
            'escapeTags' => true,
        ]);

        self::assertStringContainsString('&#91;&#91;~1&#93;&#93;', $out);
    }

    public function testPresetPropertyStripsTables(): void
    {
        $out = $this->runSnippet('<table><tr><td>c</td></tr></table><p>ok</p>', ['preset' => 'comments']);

        self::assertStringNotContainsString('<table', $out);
        self::assertStringContainsString('<p>ok</p>', $out);
    }

    public function testEscapeTagsStringFalseDoesNotEscapeBraces(): void
    {
        // The core itself always escapes [ and ] in text; the snippet-level
        // escapeTags option additionally escapes {, } and backticks.
        // A string 'false' must behave like boolean false here.
        $out = $this->runSnippet('see {test}', [
            'cfgAllowTags' => 'p',
            'escapeTags' => 'false',
        ]);

        self::assertStringContainsString('{test}', $out);
    }

    public function testOptionsJsonMergesOverSnippetProperties(): void
    {
        // Observable effect of the options: AutoBr turns the newline into
        // <br/>. If options were silently ignored (or replaced the
        // properties, losing cfgAllowTags=b), this output would differ.
        $out = $this->runSnippet("a\n<b>x</b> <p>y</p>", ['cfgAllowTags' => 'b'], '{"cfgSetAutoBrMode":true}');

        // Jevix uses \r\n as its newline sequence after <br/>.
        self::assertSame('a<br/>' . "\r\n" . '<b>x</b> y', $out);
    }

    public function testZeroInputGoesThroughSnippet(): void
    {
        self::assertSame('0', $this->runSnippet('0', ['cfgAllowTags' => 'p']));
    }

    public function testIntegerZeroInputGoesThroughSnippet(): void
    {
        self::assertSame('0', $this->runSnippet(0, ['cfgAllowTags' => 'p']));
    }

    public function testInvalidOptionsJsonFallsBackToProperties(): void
    {
        $modx = new modX();
        $out = $this->runSnippet('a <b>bold</b>', ['cfgAllowTags' => 'b'], '{broken json', $modx);

        self::assertSame('a <b>bold</b>', $out);
        self::assertStringContainsString('invalid JSON', implode("\n", $modx->loggedMessages()));
    }

    public function testNonScalarInputReturnsEmptyString(): void
    {
        $modx = new modX();

        self::assertSame('', $this->runSnippet(['array'], [], null, $modx));
        self::assertNotEmpty($modx->loggedMessages());
    }

    public function testLoadClassFailureIsLoggedAndLocalized(): void
    {
        $modx = new modX();
        $modx->loadClassResult = false;

        $out = $this->runSnippet('text', [], null, $modx);

        self::assertSame('Could not load Jevix class!', $out);
        self::assertStringContainsString('could not load ModxJevix', implode("\n", $modx->loggedMessages()));
        self::assertSame(modX::LOG_LEVEL_ERROR, $modx->logs[0][0]);
    }

    public function testNullAndFalseInputsReturnEmptyString(): void
    {
        self::assertSame('', $this->runSnippet(null, ['cfgAllowTags' => 'p']));
        self::assertSame('', $this->runSnippet(false, ['cfgAllowTags' => 'p']));
    }

    public function testObjectInputReturnsEmptyStringAndLogs(): void
    {
        $modx = new modX();

        self::assertSame('', $this->runSnippet(new stdClass(), [], null, $modx));
        self::assertStringContainsString('must be a string', implode("\n", $modx->loggedMessages()));
    }

    public function testUndefinedInputReturnsEmptyString(): void
    {
        self::assertSame('', $this->runSnippet('ignored', [], null, null, false));
    }

    public function testNonArrayScriptPropertiesAreIgnored(): void
    {
        // Falls back to empty properties: no tags are allowed by default,
        // tag markup is stripped but its text content is kept.
        self::assertSame('a bold', $this->runSnippet('a <b>bold</b>', 'string-props'));
    }
}
