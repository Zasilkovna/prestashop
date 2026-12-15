<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
declare(strict_types=1);

namespace Packetery\Returns;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Packetery\Exceptions\DatabaseException;
use Packetery\Tools\DbTools;

/**
 * Order lines and quantities selected for a customer return. A return without rows covers the whole order.
 */
class ReturnItemRepository
{
    /** @var string */
    public static $tableName = 'packetery_return_item';

    private const CLAIMING_STATUSES = [ReturnEntity::STATUS_CREATED, ReturnEntity::STATUS_PENDING];

    /** @var DbTools */
    private $dbTools;

    public function __construct(DbTools $dbTools)
    {
        $this->dbTools = $dbTools;
    }

    /**
     * @param array<int, int> $quantities keyed by id_order_detail
     *
     * @throws DatabaseException
     */
    public function insertItems(int $idReturn, array $quantities): void
    {
        $rows = [];
        foreach ($quantities as $orderDetailId => $quantity) {
            $rows[] = [
                'id_return' => $idReturn,
                'id_order_detail' => (int) $orderDetailId,
                'quantity' => (int) $quantity,
            ];
        }

        if ($rows !== []) {
            $this->dbTools->insert(self::$tableName, $rows);
        }
    }

    /**
     * @return array<int, int> quantities keyed by id_order_detail
     *
     * @throws DatabaseException
     */
    public function getQuantitiesByReturnId(int $idReturn): array
    {
        return $this->toQuantities($this->dbTools->getRows('
            SELECT `id_order_detail`, `quantity`
            FROM `' . _DB_PREFIX_ . self::$tableName . '`
            WHERE `id_return` = ' . $idReturn));
    }

    /**
     * Items of all returns of the order, keyed by id_return; a return without items covers the whole order.
     *
     * @return array<int, ReturnItem[]>
     *
     * @throws DatabaseException
     */
    public function getItemsByOrderId(int $idOrder): array
    {
        $rows = $this->dbTools->getRows('
            SELECT `ri`.`id_return`, `od`.`product_name`, `ri`.`quantity`
            FROM `' . _DB_PREFIX_ . self::$tableName . '` `ri`
            JOIN `' . _DB_PREFIX_ . ReturnRepository::$tableName . '` `r` ON `r`.`id_return` = `ri`.`id_return`
            JOIN `' . _DB_PREFIX_ . 'order_detail` `od` ON `od`.`id_order_detail` = `ri`.`id_order_detail`
            WHERE `r`.`id_order` = ' . $idOrder . '
            ORDER BY `ri`.`id_return`, `od`.`id_order_detail`');

        $items = [];
        if (!is_array($rows)) {
            return $items;
        }
        foreach ($rows as $row) {
            $items[(int) $row['id_return']][] = new ReturnItem((string) $row['product_name'], (int) $row['quantity']);
        }

        return $items;
    }

    /**
     * Quantities already claimed by the order's created or pending returns.
     *
     * @return array<int, int> quantities keyed by id_order_detail
     *
     * @throws DatabaseException
     */
    public function getClaimedQuantities(int $idOrder): array
    {
        return $this->toQuantities($this->dbTools->getRows('
            SELECT `ri`.`id_order_detail`, SUM(`ri`.`quantity`) AS `quantity`
            FROM `' . _DB_PREFIX_ . self::$tableName . '` `ri`
            JOIN `' . _DB_PREFIX_ . ReturnRepository::$tableName . '` `r` ON `r`.`id_return` = `ri`.`id_return`
            WHERE `r`.`id_order` = ' . $idOrder . '
              AND `r`.`status` IN (' . $this->claimingStatusesSql() . ')
            GROUP BY `ri`.`id_order_detail`'));
    }

    /**
     * Whether a created or pending return without item rows (e.g. created by the e-shop) claims the whole order.
     *
     * @throws DatabaseException
     */
    public function hasClaimedWholeOrder(int $idOrder): bool
    {
        $count = $this->dbTools->getValue('
            SELECT COUNT(*)
            FROM `' . _DB_PREFIX_ . ReturnRepository::$tableName . '` `r`
            LEFT JOIN `' . _DB_PREFIX_ . self::$tableName . '` `ri` ON `ri`.`id_return` = `r`.`id_return`
            WHERE `r`.`id_order` = ' . $idOrder . '
              AND `r`.`status` IN (' . $this->claimingStatusesSql() . ')
              AND `ri`.`id_return` IS NULL');

        return (int) $count > 0;
    }

    public function getDropTableSql(): string
    {
        return 'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . self::$tableName . '`;';
    }

    public function getCreateTableSql(): string
    {
        return 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::$tableName . '` (
            `id_return` int NOT NULL,
            `id_order_detail` int NOT NULL,
            `quantity` int NOT NULL,
            PRIMARY KEY (`id_return`, `id_order_detail`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;';
    }

    /**
     * @param mixed $rows result of DbTools::getRows()
     *
     * @return array<int, int>
     */
    private function toQuantities($rows): array
    {
        if (!is_array($rows)) {
            return [];
        }

        $quantities = [];
        foreach ($rows as $row) {
            $quantities[(int) $row['id_order_detail']] = (int) $row['quantity'];
        }

        return $quantities;
    }

    private function claimingStatusesSql(): string
    {
        return implode(', ', array_map(function (string $status): string {
            return '"' . $this->dbTools->db->escape($status) . '"';
        }, self::CLAIMING_STATUSES));
    }
}
