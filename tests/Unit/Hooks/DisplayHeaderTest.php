<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
declare(strict_types=1);

namespace Packetery\Tests\Unit\Hooks;

use Packetery\Hooks\DisplayHeader;
use Packetery\Tools\ControllerWrapper;
use Packetery\Tools\FrontAssetPathBuilder;
use Packetery\Tools\FrontAssetPolicy;
use PHPUnit\Framework\TestCase;

class DisplayHeaderTest extends TestCase
{
    private const MODULE_PATH_URI = '/modules/packetery/';

    protected function setUp(): void
    {
        \Configuration::reset();
    }

    public function testCheckoutGetsTheStylesheetAndEveryScript(): void
    {
        $this->enableThemeCache();
        $wrapper = $this->execute('order', 'checkout');

        $this->assertCount(1, $wrapper->stylesheets);
        $this->assertCount($this->expectedScriptCount(), $wrapper->scripts);
    }

    public function testOrderDetailGetsTheStylesheetAndTheReturnsScript(): void
    {
        $this->enableThemeCache();
        $wrapper = $this->execute('order-detail', 'order-detail');

        $this->assertCount(1, $wrapper->stylesheets);
        $this->assertSame(['modules/packetery/views/js/return.js'], array_column($wrapper->scripts, 1));
    }

    /**
     * Module front controllers leave php_self null, so the returns page is matched by page name only.
     */
    public function testGuestReturnPageGetsTheStylesheetAndTheReturnsScript(): void
    {
        $this->enableThemeCache();
        $wrapper = $this->execute(null, 'module-packetery-return');

        $this->assertCount(1, $wrapper->stylesheets);
        $this->assertSame(['modules/packetery/views/js/return.js'], array_column($wrapper->scripts, 1));
    }

    public function testReturnsScriptFollowsTheJavascriptThemeCacheSetting(): void
    {
        \Configuration::set('PS_CSS_THEME_CACHE', '1');
        \Configuration::set('PS_JS_THEME_CACHE', '0');
        $wrapper = $this->execute(null, 'module-packetery-return');

        [$name, $uri, $params] = $wrapper->scripts[0];
        $this->assertSame('packetery-return', $name);
        $this->assertSame('/modules/packetery/views/js/return.js?v=3.6.0', $uri);
        $this->assertSame(FrontAssetPathBuilder::REMOTE, $params['server']);
    }

    public function testUnrelatedPageGetsNothing(): void
    {
        $this->enableThemeCache();
        $wrapper = $this->execute('index', 'index');

        $this->assertSame([], $wrapper->stylesheets);
        $this->assertSame([], $wrapper->scripts);
    }

    public function testThemeCacheOnRegistersAssetsAsLocalWithoutTheBaseUri(): void
    {
        $this->enableThemeCache();
        $wrapper = $this->execute('order', 'checkout');

        [, $cssUri, $cssParams] = $wrapper->stylesheets[0];
        $this->assertSame('modules/packetery/views/css/front.css', $cssUri);
        $this->assertSame(FrontAssetPathBuilder::LOCAL, $cssParams['server']);

        [, $jsUri, $jsParams] = $wrapper->scripts[0];
        $this->assertSame('modules/packetery/views/js/front.js', $jsUri);
        $this->assertSame(FrontAssetPathBuilder::LOCAL, $jsParams['server']);
    }

    public function testThemeCacheOffRegistersAssetsAsRemoteWithTheVersion(): void
    {
        \Configuration::set('PS_CSS_THEME_CACHE', '0');
        \Configuration::set('PS_JS_THEME_CACHE', '0');
        $wrapper = $this->execute('order', 'checkout');

        [, $cssUri, $cssParams] = $wrapper->stylesheets[0];
        $this->assertSame('/modules/packetery/views/css/front.css?v=3.6.0', $cssUri);
        $this->assertSame(FrontAssetPathBuilder::REMOTE, $cssParams['server']);

        [, $jsUri, $jsParams] = $wrapper->scripts[0];
        $this->assertSame('/modules/packetery/views/js/front.js?v=3.6.0', $jsUri);
        $this->assertSame(FrontAssetPathBuilder::REMOTE, $jsParams['server']);
    }

    /**
     * The two settings are independent in PrestaShop, so the module must not derive one from the other.
     */
    public function testTheTwoThemeCacheSettingsAreReadSeparately(): void
    {
        \Configuration::set('PS_CSS_THEME_CACHE', '1');
        \Configuration::set('PS_JS_THEME_CACHE', '0');
        $wrapper = $this->execute('order', 'checkout');

        $this->assertSame(FrontAssetPathBuilder::LOCAL, $wrapper->stylesheets[0][2]['server']);
        $this->assertSame(FrontAssetPathBuilder::REMOTE, $wrapper->scripts[0][2]['server']);
    }

    public function testCheckoutModulesAreRegisteredAfterTheFixedScripts(): void
    {
        $this->enableThemeCache();
        $wrapper = $this->execute('order', 'checkout');

        $uris = array_column($wrapper->scripts, 1);
        $this->assertSame('modules/packetery/views/js/front.js', $uris[0]);
        $this->assertSame('modules/packetery/views/js/stringifyOptions.js', $uris[1]);

        foreach (array_slice($uris, 2) as $uri) {
            $this->assertStringContainsString('views/js/checkout-modules/', $uri);
        }
    }

    private function enableThemeCache(): void
    {
        \Configuration::set('PS_CSS_THEME_CACHE', '1');
        \Configuration::set('PS_JS_THEME_CACHE', '1');
    }

    private function expectedScriptCount(): int
    {
        $checkoutModules = glob(__DIR__ . '/../../../packetery/views/js/checkout-modules/*.js');

        return 2 + count($checkoutModules === false ? [] : $checkoutModules);
    }

    private function execute(?string $phpSelf, string $pageName): object
    {
        $wrapper = $this->createControllerWrapper();
        $module = $this->createModuleStub($phpSelf, $pageName);

        $hook = new DisplayHeader(
            $module,
            new FrontAssetPolicy(),
            new FrontAssetPathBuilder($module),
            $wrapper
        );
        $hook->execute();

        return $wrapper;
    }

    private function createModuleStub(?string $phpSelf, string $pageName): \Packetery
    {
        $controller = new class($phpSelf, $pageName) {
            /** @var string|null */
            public $php_self;

            /** @var string */
            private $pageName;

            public function __construct(?string $phpSelf, string $pageName)
            {
                $this->php_self = $phpSelf;
                $this->pageName = $pageName;
            }

            public function getPageName(): string
            {
                return $this->pageName;
            }
        };

        $context = new \stdClass();
        $context->controller = $controller;

        $module = $this->createStub(\Packetery::class);
        $module
            ->method('getContext')
            ->willReturn($context);
        $module
            ->method('getPathUri')
            ->willReturn(self::MODULE_PATH_URI);

        return $module;
    }

    /**
     * Records what the hook registers; the real wrapper needs a PrestaShop controller.
     */
    private function createControllerWrapper(): ControllerWrapper
    {
        return new class extends ControllerWrapper {
            /** @var array<int, array{0: string, 1: string, 2: array<string, mixed>}> */
            public $scripts = [];

            /** @var array<int, array{0: string, 1: string, 2: array<string, mixed>}> */
            public $stylesheets = [];

            public function __construct()
            {
            }

            public function registerJavascript($name, $uri, array $params)
            {
                $this->scripts[] = [$name, $uri, $params];
            }

            public function registerStylesheet($name, $uri, array $params)
            {
                $this->stylesheets[] = [$name, $uri, $params];
            }
        };
    }
}
