<?php
/**
 * Tests for elements/plugins/plugin.jevix.php (OnResourceSave filter,
 * modx-pro/modx-jevix#29) executed in a scope mimicking MODX plugin
 * invocation with the stub modResource.
 */
class PluginTest extends PHPUnit\Framework\TestCase
{
    private function runPlugin($resource, array $scriptProperties = [], $modx = null, $setResource = true)
    {
        if ($modx === null) {
            $modx = new modX();
        }
        if (!$setResource) {
            unset($resource);
        }

        return include dirname(__DIR__, 2) . '/elements/plugins/plugin.jevix.php';
    }

    public function testFiltersContentFieldAndSavesOnce(): void
    {
        $resource = new modResource();
        $resource->fields = ['content' => 'ok <script>alert(1)</script> <b>bold</b>'];

        $this->runPlugin($resource, ['fields' => 'content']);

        self::assertSame('ok <b>bold</b>', $resource->fields['content']);
        self::assertSame(1, $resource->saveCount);
    }

    public function testAlreadyFilteredContentDoesNotSaveAgain(): void
    {
        // Recursion guard by idempotence: the follow-up save fires the
        // event again, but already-filtered values must not re-save.
        $resource = new modResource();
        $resource->fields = ['content' => 'clean <b>bold</b>'];

        $this->runPlugin($resource, ['fields' => 'content']);

        self::assertSame(0, $resource->saveCount);
    }

    public function testFiltersTvValue(): void
    {
        $modx = new modX();
        $modx->templateVars = ['intro'];
        $resource = new modResource();
        $resource->tvs = ['intro' => 'hi <script>x</script> there'];

        $this->runPlugin($resource, ['fields' => 'intro'], $modx);

        self::assertSame('hi there', $resource->tvs['intro']);
        self::assertSame(1, $resource->saveCount);
    }

    public function testPresetPropertyStripsTablesFromContent(): void
    {
        $resource = new modResource();
        $resource->fields = ['content' => '<table><tr><td>c</td></tr></table><p>ok</p>'];

        $this->runPlugin($resource, ['fields' => 'content', 'preset' => 'comments']);

        self::assertStringNotContainsString('<table', $resource->fields['content']);
        self::assertStringContainsString('<p>ok</p>', $resource->fields['content']);
    }

    public function testEmptyFieldsPropertyIsNoOp(): void
    {
        $resource = new modResource();
        $resource->fields = ['content' => '<script>x</script>'];

        $this->runPlugin($resource, ['fields' => '']);

        self::assertSame('<script>x</script>', $resource->fields['content']);
        self::assertSame(0, $resource->saveCount);
    }

    public function testBeforeDocFormSaveFiltersInPlaceWithoutSaving(): void
    {
        $modx = new modX();
        $modx->event = (object)['name' => 'OnBeforeDocFormSave'];
        $resource = new modResource();
        $resource->fields = ['content' => 'ok <script>alert(1)</script> <b>bold</b>'];

        $this->runPlugin($resource, ['fields' => 'content'], $modx);

        self::assertSame('ok <b>bold</b>', $resource->fields['content']);
        self::assertSame(0, $resource->saveCount);
    }

    public function testMissingResourceIsNoOp(): void
    {
        self::assertNull($this->runPlugin(null, ['fields' => 'content'], null, false));
    }
}
