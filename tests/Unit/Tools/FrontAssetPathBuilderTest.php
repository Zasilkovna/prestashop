<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
declare(strict_types=1);

namespace Packetery\Tests\Unit\Tools;

use Packetery\Tools\FrontAssetPathBuilder;
use PHPUnit\Framework\TestCase;

class FrontAssetPathBuilderTest extends TestCase
{
    private const ASSET = 'views/css/front.css';
    private const MODULE_PATH = 'modules/packetery/';

    private const ROOT_BASE_URI = '/';
    private const SUBDIR_BASE_URI = '/ps91-dev/';

    private const SHOP_ROOT = '/var/www/html';

    public function testThemeCacheDecidesTheServer(): void
    {
        $builder = $this->createBuilder(self::ROOT_BASE_URI);

        $this->assertSame(FrontAssetPathBuilder::LOCAL, $builder->getServer(true));
        $this->assertSame(FrontAssetPathBuilder::REMOTE, $builder->getServer(false));
    }

    public function testLocalPathCarriesNoBaseUri(): void
    {
        $root = $this->createBuilder(self::ROOT_BASE_URI);
        $subdir = $this->createBuilder(self::SUBDIR_BASE_URI);

        $expected = self::MODULE_PATH . self::ASSET;
        $this->assertSame($expected, $root->getUri(self::ASSET, FrontAssetPathBuilder::LOCAL));
        $this->assertSame($expected, $subdir->getUri(self::ASSET, FrontAssetPathBuilder::LOCAL));
    }

    public function testRemotePathCarriesTheBaseUri(): void
    {
        $root = $this->createBuilder(self::ROOT_BASE_URI);
        $subdir = $this->createBuilder(self::SUBDIR_BASE_URI);

        $this->assertSame(
            '/modules/packetery/views/css/front.css?v=3.6.0',
            $root->getUri(self::ASSET, FrontAssetPathBuilder::REMOTE)
        );
        $this->assertSame(
            '/ps91-dev/modules/packetery/views/css/front.css?v=3.6.0',
            $subdir->getUri(self::ASSET, FrontAssetPathBuilder::REMOTE)
        );
    }

    public function testVersionIsAppendedOnlyToARemoteAsset(): void
    {
        $builder = $this->createBuilder(self::ROOT_BASE_URI);

        $this->assertStringNotContainsString('?v=', $builder->getUri(self::ASSET, FrontAssetPathBuilder::LOCAL));
        $this->assertStringContainsString('?v=', $builder->getUri(self::ASSET, FrontAssetPathBuilder::REMOTE));
    }

    public function testPrestaShopResolvesTheLocalPathIntoTheModuleDirectory(): void
    {
        $root = $this->createBuilder(self::ROOT_BASE_URI)->getUri(self::ASSET, FrontAssetPathBuilder::LOCAL);
        $subdir = $this->createBuilder(self::SUBDIR_BASE_URI)->getUri(self::ASSET, FrontAssetPathBuilder::LOCAL);

        $expected = self::SHOP_ROOT . '/modules/packetery/views/css/front.css';
        $this->assertSame($expected, $this->resolveAsPrestaShopWould($root, self::ROOT_BASE_URI));
        $this->assertSame($expected, $this->resolveAsPrestaShopWould($subdir, self::SUBDIR_BASE_URI));
    }

    public function testTheBaseUriWouldBeDoubledIfTheLocalPathCarriedIt(): void
    {
        $withBaseUri = self::SUBDIR_BASE_URI . self::MODULE_PATH . self::ASSET;

        $this->assertSame(
            self::SHOP_ROOT . '/ps91-dev/modules/packetery/views/css/front.css',
            $this->resolveAsPrestaShopWould($withBaseUri, self::SUBDIR_BASE_URI)
        );
    }

    /** Mirrors AbstractAssetManager::getFullPath() and AssetUrlGeneratorTrait::getPathFromUri(). */
    private function resolveAsPrestaShopWould(string $registeredPath, string $baseUri): string
    {
        $fullUri = $baseUri . ltrim($registeredPath, '/');

        $trimmedUri = rtrim($baseUri, '/');
        if ($trimmedUri !== '') {
            return self::SHOP_ROOT . preg_replace('#' . preg_quote($trimmedUri) . '#', '', $fullUri, 1);
        }

        return self::SHOP_ROOT . $fullUri;
    }

    private function createBuilder(string $baseUri): FrontAssetPathBuilder
    {
        $module = $this->createStub(\Packetery::class);
        $module
            ->method('getPathUri')
            ->willReturn($baseUri . self::MODULE_PATH);

        return new FrontAssetPathBuilder($module);
    }
}
