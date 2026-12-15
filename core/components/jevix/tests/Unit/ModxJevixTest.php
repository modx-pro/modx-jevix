<?php
/**
 * Unit tests for the ModxJevix wrapper (modx-pro/modx-jevix#12).
 *
 * Cases that describe behaviours fixed in later issues (#8, #9, #10)
 * are marked incomplete on purpose: the fix PRs activate them by
 * removing the markTestIncomplete() call.
 */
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

        $jevix = $this->jevix([
            'cfgAllowTags' => 'p',
            'debug' => true,
        ]);
        $jevix->process('x');

        self::assertSame($beforeLevel, $this->modx->getLogLevel());
        self::assertSame($beforeDisplay, ini_get('display_errors'));
    }

    public function testTrueBooleanEnablesAutoBr(): void
    {
        $jevix = $this->jevix([
            'cfgAllowTags' => 'p',
            'cfgSetAutoBrMode' => true,
        ]);

        self::assertStringContainsString('<br', $jevix->process("line1\nline2"));
    }

    // --- Behaviours that are broken today; activated by the fix PRs ---

    public function testZeroStringInputIsProcessed(): void
    {
        self::markTestIncomplete('Known bug (modx-pro/modx-jevix#9): process() drops input "0" via empty(). Activate in the #9 PR.');
        self::assertSame('0', $this->jevix(jevixDefaultConfig())->process('0'));
    }

    public function testFalseBooleanDisablesAutoBr(): void
    {
        self::markTestIncomplete('Known bug (modx-pro/modx-jevix#8): string "false" from combo-boolean properties is treated as truthy. Activate in the #8 PR.');
        foreach (['false', '0', '', 0, false] as $value) {
            $jevix = $this->jevix([
                'cfgAllowTags' => 'p',
                'cfgSetAutoBrMode' => $value,
            ]);
            self::assertStringNotContainsString('<br', $jevix->process("line1\nline2"), 'value: ' . var_export($value, true));
        }
    }

    public function testBrokenJsonConfigIsLoggedNotThrown(): void
    {
        self::markTestIncomplete('Known bug (modx-pro/modx-jevix#8): invalid JSON makes json_decode() return null and count(null) throws TypeError on PHP 8. Activate in the #8 PR.');
        $jevix = $this->jevix([
            'cfgAllowTags' => 'p',
            'cfgSetAutoReplace' => '[broken json',
        ]);

        self::assertSame('x', $jevix->process('x'));
        self::assertNotEmpty($this->modx->loggedMessages());
    }

    public function testShortTagChildsEntryDoesNotWarn(): void
    {
        self::markTestIncomplete('Known bug (modx-pro/modx-jevix#8): cfgSetTagChilds entries without indexes 1..3 raise "Undefined array key" warnings on PHP 8. Activate in the #8 PR.');
        $jevix = $this->jevix([
            'cfgAllowTags' => 'p,ul,li',
            'cfgSetTagChilds' => '[["ul"]]',
        ]);

        self::assertSame('x', $jevix->process('x'));
    }

    public function testCoreThrowableRestoresGlobalState(): void
    {
        self::markTestIncomplete('Known bug (modx-pro/modx-jevix#8): process() catches only Exception, so a Throwable from the core escapes without restoring display_errors/error_reporting/log level (try/finally missing). Activate in the #8 PR.');
        self::assertTrue(true);
    }
}
