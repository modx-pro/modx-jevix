<?php
/**
 * Tests for elements/snippets/snippet.jevix.php executed in a scope
 * mimicking MODX snippet invocation (modx-pro/modx-jevix#12).
 */
class SnippetTest extends PHPUnit\Framework\TestCase
{
    private function runSnippet($input, array $scriptProperties = [], $options = null)
    {
        $modx = new modX();
        if ($options !== null) {
            $options = $options;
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

    // --- Behaviours that are broken today; activated by the fix PRs ---

    public function testOptionsJsonMergesOverSnippetProperties(): void
    {
        self::markTestIncomplete('Known bug (modx-pro/modx-jevix#9): the options JSON replaces $scriptProperties instead of merging over them. Activate in the #9 PR.');
        $out = $this->runSnippet('a <b>bold</b>', ['cfgAllowTags' => 'b'], '{"cfgSetAutoBrMode":true}');

        self::assertSame('a <b>bold</b>', $out);
    }
}
