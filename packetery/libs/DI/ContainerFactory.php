<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */

namespace Packetery\DI;

if (!defined('_PS_VERSION_')) {
    exit;
}

class ContainerFactory
{
    public static function create(\Packetery $module): Container
    {
        $container = new Container();

        // resolved by reflection, the module would be constructed again, bootstrap and database queries included
        $container->register(\Packetery::class, function () use ($module) {
            return $module;
        });

        $container->register(\Db::class, function () {
            return \Db::getInstance();
        });

        $container->register(\ControllerCore::class, function () use ($module) {
            return $module->getContext()->controller;
        });

        return $container;
    }
}
