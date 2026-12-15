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
        $modx->templateVars = ['intro' => 1];
        $resource = new modResource();
        $modx->resourceForTvLookup = $resource;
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
        $modx->templateVars = ['intro' => 1];
        $resource = new modResource();
        $modx->resourceForTvLookup = $resource;
        $resource->fields = ['content' => 'ok <script>alert(1)</script> <b>bold</b>'];
        $resource->tvs = ['intro' => '<script>x</script>hi'];

        $this->runPlugin($resource, ['fields' => 'content,intro'], $modx);

        self::assertSame('ok <b>bold</b>', $resource->fields['content']);
        // TVs are handled at the after-save event only (raw values are
        // written by the processor between the two events).
        self::assertSame('<script>x</script>hi', $resource->tvs['intro']);
        self::assertSame(0, $resource->saveCount);
    }

    public function testAfterDocFormSaveFiltersTvOnly(): void
    {
        $modx = new modX();
        $modx->event = (object)['name' => 'OnDocFormSave'];
        $modx->templateVars = ['intro' => 1];
        $resource = new modResource();
        $modx->resourceForTvLookup = $resource;
        $resource->fields = ['content' => '<script>x</script>keep'];
        $resource->tvs = ['intro' => 'hi <script>x</script> there'];

        $this->runPlugin($resource, ['fields' => 'content,intro'], $modx);

        self::assertSame('<script>x</script>keep', $resource->fields['content']);
        self::assertSame('hi there', $resource->tvs['intro']);
    }

    public function testYouTubeEmbedSurvivesDoubleFireAndResave(): void
    {
        $resource = new modResource();
        $resource->fields = ['content' => '<video>https://youtu.be/abc123XYZ_-</video>'];

        $before = new modX();
        $before->event = (object)['name' => 'OnBeforeDocFormSave'];
        $this->runPlugin($resource, ['fields' => 'content'], $before);
        self::assertStringContainsString('<iframe', $resource->fields['content']);

        $after = new modX();
        $after->event = (object)['name' => 'OnDocFormSave'];
        $this->runPlugin($resource, ['fields' => 'content'], $after);
        self::assertStringContainsString('youtube.com/embed/abc123XYZ_-', $resource->fields['content']);

        // A later unrelated save must not kill the generated embed either.
        $this->runPlugin($resource, ['fields' => 'content'], $before);
        self::assertStringContainsString('youtube.com/embed/abc123XYZ_-', $resource->fields['content']);
    }

    public function testLoadClassFailureIsLoggedAndSkipsFiltering(): void
    {
        $modx = new modX();
        $modx->loadClassResult = false;
        $resource = new modResource();
        $resource->fields = ['content' => '<script>x</script>hi'];

        $this->runPlugin($resource, ['fields' => 'content'], $modx);

        self::assertSame('<script>x</script>hi', $resource->fields['content']);
        self::assertSame(0, $resource->saveCount);
        self::assertStringContainsString('could not load ModxJevix', implode("\n", $modx->loggedMessages()));
    }

    public function testWhitespacePresetFallsBackToArticle(): void
    {
        $resource = new modResource();
        $resource->fields = ['content' => '<script>x</script>hi'];

        $this->runPlugin($resource, ['fields' => 'content', 'preset' => '   ']);

        self::assertSame('hi', $resource->fields['content']);
    }

    public function testTvWinsOverSameNamedField(): void
    {
        $modx = new modX();
        $modx->templateVars = ['content' => 1];
        $resource = new modResource();
        $modx->resourceForTvLookup = $resource;
        $resource->fields = ['content' => '<script>x</script>field'];
        $resource->tvs = ['content' => '<script>y</script>tv'];

        $this->runPlugin($resource, ['fields' => 'content'], $modx);

        self::assertSame('<script>x</script>field', $resource->fields['content']);
        self::assertSame('tv', $resource->tvs['content']);
    }

    public function testTvSaveFailureIsLogged(): void
    {
        $modx = new modX();
        $modx->templateVars = ['intro' => 1];
        $resource = new modResource();
        $modx->resourceForTvLookup = $resource;
        $resource->tvs = ['intro' => 'hi <script>x</script> there'];
        $resource->setTVValueResult = false;

        $this->runPlugin($resource, ['fields' => 'intro'], $modx);

        self::assertStringContainsString('could not save TV value', implode("\n", $modx->loggedMessages()));
    }

    public function testMissingResourceIsNoOp(): void
    {
        self::assertNull($this->runPlugin(null, ['fields' => 'content'], null, false));
    }
}
