<?php

declare(strict_types=1);

namespace Drupal\AiBestPractices\Tests\AiBestPractices\Composer;

use Composer\Composer;
use Composer\Config;
use Composer\IO\NullIO;
use Composer\Json\JsonFile;
use Composer\Package\RootPackage;
use Composer\Script\Event;
use Drupal\AiBestPractices\Composer\AiBestPracticesPlugin;
use Drupal\AiBestPractices\Config\AiBestPracticesConfigLoader;
use Drupal\AiBestPractices\Console\AiBestPracticesApplication;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class AiBestPracticesPluginTest extends TestCase
{
    private string $root;
    private string $cwd;

    protected function setUp(): void
    {
        $cwd = getcwd();
        self::assertIsString($cwd);
        $this->cwd = $cwd;
        $this->root = sys_get_temp_dir().'/abp-json-'.uniqid('', true);
        mkdir($this->root);
        chdir($this->root);
        AiBestPracticesConfigLoader::clearCache();
        file_put_contents($this->root.'/composer.json', <<<'JSON'
{
    "name": "test/consumer",
    "require": {},
    "autoload": {"psr-4": {}},
    "extra": {"object": {}, "list": []},
    "scripts": {"test": ["@php -v"]},
    "config": {"platform": {}, "allow-plugins": {"drupal/ai_best_practices": true, "other/plugin": false}}
}
JSON);
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
        AiBestPracticesConfigLoader::clearCache();
        (new Filesystem())->remove($this->root);
    }

    public function testRegistersScriptWithoutChangingUnrelatedJsonTypes(): void
    {
        $before = $this->data();
        $plugin = new AiBestPracticesPlugin();
        $plugin->registerScripts($this->event());
        $after = $this->data();
        self::assertSame(AiBestPracticesApplication::COMPOSER_SCRIPT_CALLBACK, $after->scripts->{'drupal-ai'});
        unset($after->scripts->{'drupal-ai'});
        self::assertEquals($before, $after);
        $this->assertJsonTypes();
        $contents = file_get_contents($this->root.'/composer.json');
        $plugin->registerScripts($this->event());
        self::assertSame($contents, file_get_contents($this->root.'/composer.json'));
    }

    public function testRegistersScriptWhenScriptsAreAbsent(): void
    {
        $data = $this->data();
        unset($data->scripts);
        $this->write($data);
        (new AiBestPracticesPlugin())->registerScripts($this->event());
        self::assertSame(AiBestPracticesApplication::COMPOSER_SCRIPT_CALLBACK, $this->data()->scripts->{'drupal-ai'});
        $this->assertJsonTypes();
    }

    public function testMigratesLegacyScriptWithoutReplacingCustomDrupalAi(): void
    {
        $data = $this->data();
        $data->scripts->abp = AiBestPracticesApplication::COMPOSER_SCRIPT_CALLBACK;
        $data->scripts->{'drupal-ai'} = '@php custom.php';
        $this->write($data);
        (new AiBestPracticesPlugin())->registerScripts($this->event());
        self::assertObjectNotHasProperty('abp', $this->data()->scripts);
        self::assertSame('@php custom.php', $this->data()->scripts->{'drupal-ai'});
        $this->assertJsonTypes();
    }

    public function testUninstallPreservesJsonTypesAndOtherSettings(): void
    {
        $data = $this->data();
        $data->scripts->{'drupal-ai'} = AiBestPracticesApplication::COMPOSER_SCRIPT_CALLBACK;
        $this->write($data);
        (new AiBestPracticesPlugin())->uninstall($this->event()->getComposer(), new NullIO());
        $data = $this->data();
        self::assertObjectNotHasProperty('drupal-ai', $data->scripts);
        self::assertSame(['@php -v'], $data->scripts->test);
        self::assertObjectNotHasProperty('drupal/ai_best_practices', $data->config->{'allow-plugins'});
        self::assertFalse($data->config->{'allow-plugins'}->{'other/plugin'});
        self::assertInstanceOf(\stdClass::class, $data->config->platform);
        $this->assertJsonTypes();
    }

    public function testUninstallPrunesOnlyPluginContainers(): void
    {
        $data = $this->data();
        $data->scripts = (object) ['drupal-ai' => AiBestPracticesApplication::COMPOSER_SCRIPT_CALLBACK];
        $data->config = (object) ['allow-plugins' => (object) ['drupal/ai_best_practices' => true]];
        $this->write($data);
        (new AiBestPracticesPlugin())->uninstall($this->event()->getComposer(), new NullIO());
        self::assertObjectNotHasProperty('scripts', $this->data());
        self::assertObjectNotHasProperty('config', $this->data());
        $this->assertJsonTypes();
    }

    public function testUninstallWithoutPluginSettingsDoesNotRewrite(): void
    {
        $data = $this->data();
        unset($data->config->{'allow-plugins'}->{'drupal/ai_best_practices'});
        $this->write($data);
        $contents = file_get_contents($this->root.'/composer.json');
        (new AiBestPracticesPlugin())->uninstall($this->event()->getComposer(), new NullIO());
        self::assertSame($contents, file_get_contents($this->root.'/composer.json'));
    }

    private function event(): Event
    {
        $composer = new Composer();
        $config = new Config(false, $this->root);
        $config->merge(['config' => ['vendor-dir' => $this->root.'/vendor']]);
        $composer->setConfig($config);
        $composer->setPackage(new RootPackage('test/consumer', '1.0.0.0', '1.0.0'));

        return new Event('post-update-cmd', $composer, new NullIO());
    }

    private function data(): \stdClass
    {
        return json_decode((string) file_get_contents($this->root.'/composer.json'), false, 512, JSON_THROW_ON_ERROR);
    }

    private function write(\stdClass $data): void
    {
        file_put_contents($this->root.'/composer.json', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function assertJsonTypes(): void
    {
        $data = $this->data();
        self::assertInstanceOf(\stdClass::class, $data->require);
        self::assertInstanceOf(\stdClass::class, $data->autoload->{'psr-4'});
        self::assertInstanceOf(\stdClass::class, $data->extra->object);
        self::assertSame([], $data->extra->list);
        (new JsonFile($this->root.'/composer.json'))->validateSchema(JsonFile::LAX_SCHEMA);
    }
}
