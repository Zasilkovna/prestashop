<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
declare(strict_types=1);

namespace Packetery\Tests\Unit\DI;

use Packetery\DI\ContainerFactory;
use PHPUnit\Framework\TestCase;

class ContainerFactoryTest extends TestCase
{
    public function testModuleResolvesToTheInstanceTheContainerWasCreatedWith(): void
    {
        $module = new \Packetery();

        $this->assertSame($module, ContainerFactory::create($module)->get(\Packetery::class));
    }
}
