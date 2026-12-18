<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */

namespace Packetery\Module;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Packetery\ApiCarrier\ApiCarrierRepository;
use Packetery\Exceptions\DatabaseException;
use Packetery\Log\LogRepository;
use Packetery\PacketTracking\PacketTrackingRepository;
use Packetery\Product\ProductAttributeRepository;
use Packetery\Returns\ReturnItemRepository;
use Packetery\Returns\ReturnRepository;
use Packetery\Tools\ConfigHelper;
use Packetery\Tools\DbTools;

class Installer
{
    /** @var \Packetery */
    private $module;

    /** @var DbTools */
    private $dbTools;

    public const TRANSLATED_LANGUAGES = ['cs', 'sk'];

    /**
     * @param DbTools $dbTools
     */
    public function __construct(DbTools $dbTools)
    {
        $this->dbTools = $dbTools;
    }

    /**
     * @param \Packetery $module
     *
     * @return bool
     */
    public function run(\Packetery $module)
    {
        $this->setModule($module);

        return
            $this->updateConfiguration()
            && $this->installDatabase()
            && $this->module->registerHook($this->module->getModuleHooksList())
            && $this->insertMenuItems()
        ;
    }

    /**
     * @param \Packetery $module
     */
    public function setModule(\Packetery $module)
    {
        $this->module = $module;
    }

    /**
     * Creates packetery menu items
     *
     * @return bool
     */
    public function insertMenuItems()
    {
        try {
            $result = true;
            foreach ($this->getMenuItems() as $menuItem) {
                $result = $this->addTab($menuItem['parentClass'], $menuItem['class'], $menuItem['name']);
                if ($result === false) {
                    return false;
                }
            }

            return $result;
        } catch (\PrestaShopException $exception) {
            \PrestaShopLogger::addLog($this->getExceptionRaisedText() . ' ' .
                $exception->getMessage(), 3, null, null, null, true);

            return false;
        }
    }

    /**
     * Refreshes already-registered menu tabs: per-language names (older installs reused the admin's
     * current language) and the intended order of the Packeta submenu (a tab added on upgrade would
     * otherwise land last). Missing tabs are skipped.
     *
     * @return bool
     */
    public function refreshMenuItems()
    {
        try {
            $childPosition = 0;
            foreach ($this->getMenuItems() as $menuItem) {
                $idTab = (int) \Tab::getIdFromClassName($menuItem['class']);
                if ($idTab <= 0) {
                    continue;
                }
                $tab = new \Tab($idTab);
                $tab->name = $this->createMultiLangField($menuItem['name']);
                if ($menuItem['parentClass'] === 'Packetery') {
                    $tab->position = $childPosition;
                    ++$childPosition;
                }
                if ($tab->update() === false) {
                    return false;
                }
            }

            return true;
        } catch (\PrestaShopException $exception) {
            \PrestaShopLogger::addLog($this->getExceptionRaisedText() . ' ' .
                $exception->getMessage(), 3, null, null, null, true);

            return false;
        }
    }

    /**
     * @return array<int, array{parentClass: string, class: string, name: string, translatedName: string}>
     */
    private function getMenuItems()
    {
        // https://devdocs.prestashop.com/1.7/modules/concepts/controllers/admin-controllers/tabs/#which-parent-to-choose
        // translatedName is only here so the translation extractor registers these strings (the l() source
        // cannot be a variable); the actual per-language tab name is built by createMultiLangField from 'name'
        return [
            [
                'parentClass' => 'SELL',
                'class' => 'Packetery',
                'name' => 'Packeta',
                'translatedName' => $this->module->l('Packeta', 'installer'),
            ],
            [
                'parentClass' => 'Packetery',
                'class' => 'PacketeryOrderGrid',
                'name' => 'Packeta Orders',
                'translatedName' => $this->module->l('Packeta Orders', 'installer'),
            ],
            [
                'parentClass' => 'Packetery',
                'class' => 'PacketeryReturnGrid',
                'name' => 'Returns',
                'translatedName' => $this->module->l('Returns', 'installer'),
            ],
            [
                'parentClass' => 'Packetery',
                'class' => 'PacketeryCarrierGrid',
                'name' => 'Carrier settings',
                'translatedName' => $this->module->l('Carrier settings', 'installer'),
            ],
            [
                'parentClass' => 'Packetery',
                'class' => 'PacketerySetting',
                'name' => 'Configuration',
                'translatedName' => $this->module->l('Configuration', 'installer'),
            ],
            [
                'parentClass' => 'Packetery',
                'class' => 'PacketeryLogGrid',
                'name' => 'Log',
                'translatedName' => $this->module->l('Log', 'installer'),
            ],
        ];
    }

    /**
     * @param string $translationKey
     *
     * @return array
     *
     * @throws DatabaseException
     */
    private function createMultiLangField($translationKey)
    {
        $multiLangField = [];
        $languages = \Language::getLanguages();
        foreach ($languages as $language) {
            // Translate per language via the locale (e.g. sk-SK); language_code (sk-sk) does not match
            // and would fall back to the current admin language. Untranslated languages keep the English key.
            $haveTranslation = in_array($language['iso_code'], self::TRANSLATED_LANGUAGES);
            $multiLangField[$language['id_lang']] = $haveTranslation ? $this->module->l($translationKey, 'installer', $language['locale']) : $translationKey;
        }

        return $multiLangField;
    }

    /**
     * @return bool
     *
     * @throws \ReflectionException
     */
    private function installDatabase()
    {
        $sql = [];

        $sql[] = 'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'packetery_order`';
        $sql[] = 'CREATE TABLE `' . _DB_PREFIX_ . 'packetery_order` (
            `id_order` int,
            `id_cart` int,
            `id_branch` int NULL,
            `name_branch` varchar(255) NULL,
            `currency_branch` char(3) NULL,
            `is_cod` tinyint(1) NOT NULL DEFAULT 0,
            `exported` tinyint(1) NOT NULL DEFAULT 0,
            `tracking_number` varchar(15) NULL,
            `id_carrier` int DEFAULT 0,
            `is_ad` int DEFAULT 0,
            `is_carrier` tinyint(1) NOT NULL DEFAULT 0,
            `carrier_pickup_point` varchar(40) NULL,
            `weight` decimal(20,6) NULL,
            `length` int NULL,
            `width` int NULL,
            `height` int NULL,
            `country` varchar(2) NULL,
            `county` varchar(255) NULL,
            `zip` varchar(255) NULL,
            `city` varchar(255) NULL,
            `street` varchar(255) NULL,
            `house_number` varchar(255) NULL,
            `latitude` varchar(255) NULL,
            `longitude` varchar(255) NULL,
            `carrier_number` varchar(255) NULL,
            `last_update_tracking_status` datetime NULL,
            `price_total` decimal(20,6) NULL,
            `price_cod` decimal(20,6) NULL,
            `age_verification_required` tinyint(1) unsigned NULL,
            `point_place` varchar(70) NULL,
            `point_street` varchar(120) NULL,
            `point_zip` varchar(10) NULL,
            `point_city` varchar(70) NULL,
            `consign_password` varchar(10) NULL,
            `consign_password_processed` datetime NULL,
            UNIQUE(`id_order`),
            UNIQUE(`id_cart`),
            KEY `idx_consign_tracking` (`tracking_number`, `consign_password`),
            KEY `idx_consign_processed` (`consign_password_processed`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;';

        $sql[] = 'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'packetery_payment`';
        $sql[] = 'CREATE TABLE `' . _DB_PREFIX_ . 'packetery_payment` (
            `module_name` varchar(255) NOT NULL PRIMARY KEY,
            `is_cod` tinyint(1) NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT charset=utf8;';

        $sql[] = 'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'packetery_address_delivery`';
        $sql[] = 'CREATE TABLE `' . _DB_PREFIX_ . 'packetery_address_delivery` (
            `id_carrier` int NOT NULL PRIMARY KEY,
            `id_branch` varchar(255) NOT NULL,
            `name_branch` varchar(255) NULL,
            `currency_branch` char(3) NULL,
            `is_cod` tinyint(1) NOT NULL DEFAULT 0,
            `pickup_point_type` varchar(40) NULL,
            `address_validation` varchar(40) NULL,
            `allowed_vendors` text NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;';

        $productAttributeRepository = $this->module->diContainer->get(ProductAttributeRepository::class);
        $sql[] = $productAttributeRepository->getDropTableSql();
        $sql[] = $productAttributeRepository->getCreateTableSql();

        $apiCarrierRepository = $this->module->diContainer->get(ApiCarrierRepository::class);
        $sql[] = $apiCarrierRepository->getDropTableSql();
        $sql[] = $apiCarrierRepository->getCreateTableSql();

        $logRepository = $this->module->diContainer->get(LogRepository::class);
        $sql[] = $logRepository->getDropTableSql();
        $sql[] = $logRepository->getCreateTableSql();

        $packetTrackingRepository = $this->module->diContainer->get(PacketTrackingRepository::class);
        $sql[] = $packetTrackingRepository->getDropTableSql();
        $sql[] = $packetTrackingRepository->getCreateTableSql();

        $returnRepository = $this->module->diContainer->get(ReturnRepository::class);
        $sql[] = $returnRepository->getDropTableSql();
        $sql[] = $returnRepository->getCreateTableSql();

        $returnItemRepository = $this->module->diContainer->get(ReturnItemRepository::class);
        $sql[] = $returnItemRepository->getDropTableSql();
        $sql[] = $returnItemRepository->getCreateTableSql();

        if (!$this->dbTools->executeQueries($sql, $this->getExceptionRaisedText(), true)) {
            return false;
        }

        return true;
    }

    /**
     * @return bool
     */
    private function updateConfiguration()
    {
        return
            ConfigHelper::update('PACKETERY_LABEL_FORMAT', 'A6 on A4')
            && ConfigHelper::update('PACKETERY_CARRIER_LABEL_FORMAT', 'A6 on A4')
            && ConfigHelper::update('PACKETERY_WIDGET_AUTOOPEN', 0)
            && ConfigHelper::update(ConfigHelper::KEY_WIDGET_VALIDATION_MODE, 0)
            && ConfigHelper::update('PACKETERY_CRON_TOKEN', \Tools::passwdGen(32))
            && ConfigHelper::update(ConfigHelper::KEY_ID_PREFERENCE, \Packetery::ID_PREF_ID)
            && ConfigHelper::update('PACKETERY_DEFAULT_PACKAGE_PRICE', 0)
            && ConfigHelper::update('PACKETERY_DEFAULT_PACKAGE_WEIGHT', 0)
            && ConfigHelper::update('PACKETERY_DEFAULT_PACKAGING_WEIGHT', 0)
            && ConfigHelper::update(ConfigHelper::KEY_LAST_VERSION_CHECK_TIMESTAMP, time())
            && ConfigHelper::update(ConfigHelper::KEY_LAST_VERSION, $this->module->version)
            && ConfigHelper::update(ConfigHelper::KEY_LAST_VERSION_URL, '')
            && ConfigHelper::update(ConfigHelper::KEY_USE_PS_CURRENCY_CONVERSION, 0)
            && ConfigHelper::update(ConfigHelper::KEY_SHOW_CONSIGN_PASSWORD, 0)
            && ConfigHelper::update(ConfigHelper::KEY_CONSIGN_PASSWORD_RETRIEVAL, \Packetery\Order\ConsignPasswordSettings::MODE_IMMEDIATE)
            && ConfigHelper::update(ConfigHelper::KEY_RETURNS_ENABLED, 0)
            && ConfigHelper::update(ConfigHelper::KEY_RETURNS_ALLOW_UNREGISTERED, 0)
            && ConfigHelper::update(ConfigHelper::KEY_RETURNS_WINDOW_DAYS, \Packetery\Returns\ReturnSettingsFactory::DEFAULT_WINDOW_DAYS)
            && ConfigHelper::update(ConfigHelper::KEY_RETURNS_EXCLUDE_VIRTUAL, (int) \Packetery\Returns\ReturnSettingsFactory::DEFAULT_EXCLUDE_VIRTUAL)
        ;
    }

    /**
     * @return string
     */
    private function getExceptionRaisedText()
    {
        return $this->module->l('Exception raised during Packetery module install:', 'installer');
    }

    /**
     * @param string $parentClassName
     * @param string $className
     * @param string $name
     *
     * @return bool
     *
     * @throws \PrestaShopException
     * @throws \PrestaShopDatabaseException
     * @throws DatabaseException
     */
    private function addTab($parentClassName, $className, $name)
    {
        // idempotent: on upgrade the tab may already exist, so adding a new menu item (e.g. Returns
        // in 3.5.0) must not duplicate the tabs that are already registered
        if ((int) \Tab::getIdFromClassName($className) > 0) {
            return true;
        }

        $tab = new \Tab();
        $parentId = \Tab::getIdFromClassName($parentClassName);
        // PrestaShop 1.6 without the SELL tab group.
        if ($parentId === false) {
            $parentId = 0;
        }
        $tab->id_parent = $parentId;
        $tab->module = \Packetery::MODULE_SLUG;
        $tab->class_name = $className;
        $tab->name = $this->createMultiLangField($name);
        $tab->position = \Tab::getNewLastPosition($parentId);
        if ($parentClassName === 'SELL') {
            $tab->icon = 'local_shipping';
        }

        return $tab->add();
    }
}
