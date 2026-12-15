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

use Packetery\Module\Helper;

/**
 * Builds the display state for the customer return section in the account order detail:
 * the create form while the order has items left to return, otherwise the state of its latest
 * returns (created / pending). Keeps the order-detail hook thin.
 */
class CustomerReturnSectionProvider
{
    public const STATE_NONE = 'none';
    public const STATE_FORM = 'form';
    public const STATE_CREATED = 'created';
    public const STATE_PENDING = 'pending';

    /** @var ReturnRepository */
    private $returnRepository;
    /** @var ReturnCreationGate */
    private $creationGate;
    /** @var ReturnItemRepository */
    private $returnItemRepository;

    public function __construct(
        ReturnRepository $returnRepository,
        ReturnCreationGate $creationGate,
        ReturnItemRepository $returnItemRepository
    ) {
        $this->returnRepository = $returnRepository;
        $this->creationGate = $creationGate;
        $this->returnItemRepository = $returnItemRepository;
    }

    /**
     * `returnFormState` identifies the order's returns the form was rendered with: a form posted after they
     * changed (a page reload after submitting, a second tab) is stale and must not create another return.
     *
     * @return array{returnState: string, returnHistory: list<array{claimId: string, claimPassword: string|null, status: string, trackingUrl: string, dateAdd: string, items: ReturnItem[]}>, returnItems: ReturnItemOption[], returnFormState: string}
     *
     * @throws \Packetery\Exceptions\DatabaseException
     * @throws \PrestaShopException
     */
    public function build(int $orderId): array
    {
        $returns = $this->returnRepository->getByOrderId($orderId);
        $section = [
            'returnState' => self::STATE_NONE,
            'returnHistory' => $this->buildHistory($orderId, $returns),
            'returnItems' => [],
            'returnFormState' => $this->buildFormState($returns),
        ];

        // the form stays available next to running returns while some items are left to return
        $items = $this->creationGate->getCustomerItemOptions($orderId);
        foreach ($items as $item) {
            if ($item->isReturnable()) {
                $section['returnState'] = self::STATE_FORM;
                $section['returnItems'] = $items;

                return $section;
            }
        }

        $section['returnState'] = $this->resolveReturnsState($returns);

        return $section;
    }

    /**
     * @param ReturnEntity[] $returns
     */
    private function resolveReturnsState(array $returns): string
    {
        $state = self::STATE_NONE;
        foreach ($returns as $return) {
            if ($return->isCreated()) {
                return self::STATE_CREATED;
            }
            if ($return->isPending()) {
                $state = self::STATE_PENDING;
            }
        }

        return $state;
    }

    /**
     * @param ReturnEntity[] $returns
     */
    private function buildFormState(array $returns): string
    {
        $parts = [];
        foreach ($returns as $return) {
            $parts[] = $return->getIdReturn() . ':' . $return->getStatus();
        }

        return md5(implode(',', $parts));
    }

    /**
     * All returns of the order shown to the customer as history (newest first), each with its claim
     * number and tracking link when it has one (a pending/rejected return has none) and its items
     * (none = the whole order).
     *
     * @param ReturnEntity[] $returns
     *
     * @return list<array{claimId: string, claimPassword: string|null, status: string, trackingUrl: string, dateAdd: string, items: ReturnItem[]}>
     *
     * @throws \Packetery\Exceptions\DatabaseException
     */
    private function buildHistory(int $orderId, array $returns): array
    {
        $history = [];
        $itemsByReturn = $this->returnItemRepository->getItemsByOrderId($orderId);
        foreach (array_reverse($returns) as $return) {
            $claimId = $return->getClaimId();
            $history[] = [
                'claimId' => $claimId,
                'claimPassword' => $return->getClaimPassword(),
                'status' => $return->getStatus(),
                'trackingUrl' => $claimId !== '' ? Helper::getTrackingUrl($claimId) : '',
                'dateAdd' => $return->getDateAdd(),
                'items' => $itemsByReturn[$return->getIdReturn()] ?? [],
            ];
        }

        return $history;
    }
}
