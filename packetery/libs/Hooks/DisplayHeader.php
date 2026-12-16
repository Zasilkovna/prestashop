<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
declare(strict_types=1);

namespace Packetery\Hooks;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Packetery\Tools\ControllerWrapper;
use Packetery\Tools\FrontAssetPathBuilder;
use Packetery\Tools\FrontAssetPolicy;

class DisplayHeader
{
    private const CHECKOUT_SCRIPTS = [
        'front.js',
        'stringifyOptions.js',
    ];

    /** @var \Packetery */
    private $module;

    /** @var FrontAssetPolicy */
    private $assetPolicy;

    /** @var FrontAssetPathBuilder */
    private $pathBuilder;

    /** @var ControllerWrapper */
    private $controllerWrapper;

    public function __construct(
        \Packetery $module,
        FrontAssetPolicy $assetPolicy,
        FrontAssetPathBuilder $pathBuilder,
        ControllerWrapper $controllerWrapper
    ) {
        $this->module = $module;
        $this->assetPolicy = $assetPolicy;
        $this->pathBuilder = $pathBuilder;
        $this->controllerWrapper = $controllerWrapper;
    }

    public function execute(): void
    {
        /** @var \FrontController $controller */
        $controller = $this->module->getContext()->controller;

        // the bundled PrestaShop stub declares getPageName() with an empty body, so IDEs infer void
        /** @var string $pageName */
        $pageName = $controller->getPageName();

        if ($this->assetPolicy->needsStylesheet($controller->php_self, $pageName)) {
            $this->registerStylesheet();
        }

        if ($this->assetPolicy->needsReturnsScript($pageName)) {
            $this->registerReturnsScript();
        }

        if ($this->assetPolicy->needsCheckoutAssets($controller->php_self)) {
            $this->registerCheckoutScripts();
        }
    }

    private function registerStylesheet(): void
    {
        $server = $this->pathBuilder->getServer((bool) \Configuration::get('PS_CSS_THEME_CACHE'));
        $uri = $this->pathBuilder->getUri('views/css/front.css', $server);

        $this->controllerWrapper->registerStylesheet(
            'packetery-front',
            $uri,
            ['server' => $server, 'media' => 'all']
        );
    }

    private function registerReturnsScript(): void
    {
        $server = $this->pathBuilder->getServer((bool) \Configuration::get('PS_JS_THEME_CACHE'));
        $uri = $this->pathBuilder->getUri('views/js/return.js', $server);

        $this->controllerWrapper->registerJavascript(
            'packetery-return',
            $uri,
            ['position' => 'bottom', 'priority' => 80, 'server' => $server]
        );
    }

    private function registerCheckoutScripts(): void
    {
        $server = $this->pathBuilder->getServer((bool) \Configuration::get('PS_JS_THEME_CACHE'));

        foreach ($this->getCheckoutScripts() as $relativePath) {
            $uri = $this->pathBuilder->getUri("views/js/{$relativePath}", $server);
            $this->controllerWrapper->registerJavascript(
                sha1($uri),
                $uri,
                ['position' => 'bottom', 'priority' => 80, 'server' => $server]
            );
        }
    }

    /**
     * @return string[]
     */
    private function getCheckoutScripts(): array
    {
        $scripts = self::CHECKOUT_SCRIPTS;

        $iterator = new \GlobIterator(
            __DIR__ . '/../../views/js/checkout-modules/*.js',
            \FilesystemIterator::CURRENT_AS_FILEINFO
        );
        foreach ($iterator as $entry) {
            $scripts[] = "checkout-modules/{$entry->getBasename()}";
        }

        return $scripts;
    }
}
