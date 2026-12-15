<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
declare(strict_types=1);

namespace Packetery\Tools;

if (!defined('_PS_VERSION_')) {
    exit;
}

class FrontAssetPathBuilder
{
    public const LOCAL = 'local';
    public const REMOTE = 'remote';

    /** @var \Packetery */
    private $module;

    public function __construct(\Packetery $module)
    {
        $this->module = $module;
    }

    public function getServer(bool $themeCacheEnabled): string
    {
        return $themeCacheEnabled ? self::LOCAL : self::REMOTE;
    }

    /** PrestaShop prefixes a 'local' path with the base uri and looks for the file on disk, so it gets neither. */
    public function getUri(string $relativePath, string $server): string
    {
        if ($server === self::REMOTE) {
            return "{$this->module->getPathUri()}{$relativePath}?v={$this->module->version}";
        }

        return 'modules/' . \Packetery::MODULE_SLUG . '/' . $relativePath;
    }
}
