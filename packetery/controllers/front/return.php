<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

use Packetery\Address\AddressTools;
use Packetery\Order\ClaimSubmitter;
use Packetery\Order\ReturnSubmissionResult;
use Packetery\Returns\CustomerReturnSectionProvider;
use Packetery\Returns\ReturnConsentProvider;
use Packetery\Returns\ReturnEligibility;
use Packetery\Returns\ReturnEntity;
use Packetery\Returns\ReturnItemOption;
use Packetery\Returns\ReturnItemSelectionParser;
use Packetery\Returns\ReturnSettingsFactory;

/**
 * Customer return front controller.
 * Registered customer (C1): the return UI is inline in the account order detail; this controller
 * only processes the create POST and redirects back (PRG). Guest (C2): a standalone page where an
 * order number + matching e-mail unlock the same create action.
 */
class PacketeryReturnModuleFrontController extends ModuleFrontController
{
    /** @var bool guests reach the same controller, so authentication is handled per action */
    public $auth = false;

    /** @var string lookup|confirm|created|pending */
    private $guestView = 'lookup';
    /** @var string */
    private $guestError = '';

    /** @var string warning-level notice (e.g. the order cannot be returned), shown with the lookup form */
    private $guestNotice = '';
    /** @var string */
    private $guestReference = '';
    /** @var string */
    private $guestEmail = '';
    /** @var string */
    private $guestPhone = '';
    /** @var list<array{claimId: string, claimPassword: string|null, status: string, trackingUrl: string, dateAdd: string, items: Packetery\Returns\ReturnItem[]}> all returns of the looked-up order, newest first */
    private $guestHistory = [];
    /** @var ReturnItemOption[] order lines offered in the confirm form */
    private $guestItems = [];
    /** @var string */
    private $guestFormState = '';

    /** @var bool */
    private $guestJustCreated = false;

    /** @var bool the just created return waits for the e-shop's approval */
    private $guestJustCreatedPending = false;

    /** @var bool */
    private $guestCreateAttempted = false;

    /**
     * @throws PrestaShopException
     */
    public function postProcess(): void
    {
        if (Tools::isSubmit('submitPacketeryReturn')) {
            $this->processRegisteredCreate();

            return;
        }

        if (Tools::isSubmit('submitPacketeryReturnLookup') || Tools::isSubmit('submitPacketeryReturnGuestCreate')) {
            $this->processGuest();
        }
    }

    /**
     * @throws PrestaShopException
     */
    public function initContent(): void
    {
        // registered customers use the inline section in the account order detail, not a standalone page
        if ($this->context->customer->isLogged()) {
            $orderId = (int) Tools::getValue('id_order');
            if ($orderId > 0) {
                $this->redirectToOrderDetail($orderId, null);
            }

            Tools::redirect($this->context->link->getPageLink('history', true));
        }

        parent::initContent();
        $this->assignGuestView();
        $this->setTemplate('module:packetery/views/templates/front/return/guest.tpl');
    }

    /**
     * Registered inline-box create: verify ownership, create, and redirect back to the order detail.
     *
     * @throws PrestaShopException
     */
    private function processRegisteredCreate(): void
    {
        $orderId = (int) Tools::getValue('id_order');
        if (Tools::getValue('token') !== Tools::getToken(false) || $this->resolveOwnedOrder($orderId) === null) {
            $this->redirectToOrderDetail($orderId, 'error');

            return;
        }

        try {
            // STATE_FORM = eligible with items left to return; the form state below guards a duplicate on re-POST
            $section = $this->buildSection($orderId);
            $state = $section['returnState'];
            if ($state !== CustomerReturnSectionProvider::STATE_FORM) {
                $existing = in_array($state, [CustomerReturnSectionProvider::STATE_CREATED, CustomerReturnSectionProvider::STATE_PENDING], true);
                $this->redirectToOrderDetail($orderId, $existing ? 'exists' : 'error');

                return;
            }

            // legal consent is mandatory: without it no return is created, not even a pending one
            if (!$this->isConsentGiven()) {
                $this->redirectToOrderDetail($orderId, 'consent');

                return;
            }

            if (!$this->isFormCurrent($section['returnFormState'])) {
                $this->redirectToOrderDetail($orderId, 'stale');

                return;
            }

            $selection = $this->parseItemSelection($section['returnItems']);
            if ($selection === []) {
                $this->redirectToOrderDetail($orderId, 'items');

                return;
            }

            if ($selection === null) {
                $this->redirectToOrderDetail($orderId, 'selection');

                return;
            }

            if (!$this->isSelectionWithinCaps($section['returnItems'], $selection)) {
                $this->redirectToOrderDetail($orderId, 'limit');

                return;
            }

            $result = $this->createReturn($orderId, $selection);
        } catch (Exception $exception) {
            $this->redirectToOrderDetail($orderId, 'error');

            return;
        }

        $this->redirectToOrderDetail($orderId, $this->flashForResult($result));
    }

    /**
     * Maps a submission outcome to the order-detail flash key.
     */
    private function flashForResult(ReturnSubmissionResult $result): string
    {
        if ($result->isCreated()) {
            return 'created';
        }

        if ($result->isPending()) {
            return 'pending';
        }

        return 'error';
    }

    /**
     * Guest lookup and create on the standalone page: an order number + matching e-mail are the credential.
     */
    private function processGuest(): void
    {
        $this->guestReference = trim((string) Tools::getValue('packetery_order_reference'));
        $this->guestEmail = trim((string) Tools::getValue('packetery_email'));
        $this->guestCreateAttempted = Tools::isSubmit('submitPacketeryReturnGuestCreate');

        if (Tools::getValue('token') !== Tools::getToken(false)) {
            $this->guestError = $this->getModule()->l('Invalid security token.', 'return');

            return;
        }

        $order = $this->findOrderByReferenceAndEmail($this->guestReference, $this->guestEmail);
        if ($order === null) {
            $this->guestError = $this->getModule()->l('No order matches this number and e-mail address.', 'return');

            return;
        }

        $orderId = (int) $order->id;

        // Prefill the phone in the confirm form: what the customer just typed, else the order address.
        $postedPhone = trim((string) Tools::getValue('packetery_phone'));
        if ($postedPhone !== '') {
            $this->guestPhone = $postedPhone;
        } else {
            $address = new Address((int) $order->id_address_delivery);
            if (Validate::isLoadedObject($address)) {
                $this->guestPhone = AddressTools::resolveContactPhone($address);
            }
        }

        try {
            $section = $this->buildSection($orderId);

            // create only from the form state (eligible, items left to return); isFormCurrent() guards a duplicate on re-POST
            if ($this->guestCreateAttempted && $section['returnState'] === CustomerReturnSectionProvider::STATE_FORM) {
                // legal consent is mandatory: without it no return is created, not even a pending one
                $selection = $this->parseItemSelection($section['returnItems']);
                if (!$this->isConsentGiven()) {
                    $this->guestError = $this->getModule()->l('You must agree to the Terms of Service and the Privacy Policy to create a return.', 'return');
                } elseif (!$this->isFormCurrent($section['returnFormState'])) {
                    $this->guestError = $this->getModule()->l('The returns of this order have changed in the meantime. Check the form and submit it again.', 'return');
                } elseif ($selection === []) {
                    $this->guestError = $this->getModule()->l('Select at least one item to return.', 'return');
                } elseif ($selection === null) {
                    $this->guestError = $this->getModule()->l('The selected goods can no longer be returned. Check your selection.', 'return');
                } elseif (!$this->isSelectionWithinCaps($section['returnItems'], $selection)) {
                    $this->guestError = $this->getModule()->l('The selected goods exceed the maximum value or weight of a return. Select fewer items.', 'return');
                } else {
                    $result = $this->createReturn($orderId, $selection);
                    if ($result->isError()) {
                        $this->guestError = $this->getModule()->l('The return could not be created. Please check your e-mail and phone number and try again, or contact the e-shop.', 'return');
                    } else {
                        $this->guestJustCreated = true;
                        $this->guestJustCreatedPending = $result->isPending();
                    }
                }
                $section = $this->buildSection($orderId);
            }

            $this->applyGuestView($section);
        } catch (Exception $exception) {
            $this->guestError = $this->getModule()->l('The return could not be prepared.', 'return');
        }
    }

    /**
     * @param array{returnState: string, returnHistory: list<array{claimId: string, claimPassword: string|null, status: string, trackingUrl: string, dateAdd: string, items: Packetery\Returns\ReturnItem[]}>, returnItems: ReturnItemOption[], returnFormState: string} $section
     */
    private function applyGuestView(array $section): void
    {
        $this->guestHistory = $section['returnHistory'];
        $this->guestItems = $section['returnItems'];
        $this->guestFormState = $section['returnFormState'];

        if ($section['returnState'] === CustomerReturnSectionProvider::STATE_CREATED) {
            $this->guestView = 'created';

            return;
        }

        if ($section['returnState'] === CustomerReturnSectionProvider::STATE_PENDING) {
            $this->guestView = 'pending';

            return;
        }

        if ($section['returnState'] === CustomerReturnSectionProvider::STATE_FORM) {
            $this->guestView = 'confirm';

            return;
        }

        // the order exists but cannot be returned; keep the lookup form (guestView stays 'lookup') so the
        // customer can try another order number without going back. This is a notice (not a data error like
        // an unmatched lookup), so it uses the warning style.
        $this->guestNotice = $this->getModule()->l('This order is not eligible for a return.', 'return');
    }

    private function assignGuestView(): void
    {
        /** @var ReturnConsentProvider $consentProvider */
        $consentProvider = $this->getModule()->diContainer->get(ReturnConsentProvider::class);
        $iso = $this->currentLanguageIso();

        $this->context->smarty->assign([
            'guestView' => $this->guestView,
            'guestError' => $this->guestError,
            'guestNotice' => $this->guestNotice,
            'guestReference' => $this->guestReference,
            'guestEmail' => $this->guestEmail,
            'guestPhone' => $this->guestPhone,
            'guestHistory' => $this->guestHistory,
            'guestItems' => $this->guestItems,
            'guestFormState' => $this->guestFormState,
            'guestJustCreated' => $this->guestJustCreated,
            'guestJustCreatedPending' => $this->guestJustCreatedPending,
            'guestCreateAttempted' => $this->guestCreateAttempted,
            'returnActionUrl' => $this->context->link->getModuleLink(Packetery::MODULE_SLUG, 'return'),
            'returnToken' => Tools::getToken(false),
            'consentTermsTag' => $consentProvider->getTermsLinkOpenTag($iso),
            'consentPrivacyTag' => $consentProvider->getPrivacyPolicyLinkOpenTag($iso),
        ]);
    }

    /**
     * @return array{returnState: string, returnHistory: list<array{claimId: string, claimPassword: string|null, status: string, trackingUrl: string, dateAdd: string, items: Packetery\Returns\ReturnItem[]}>, returnItems: ReturnItemOption[], returnFormState: string}
     *
     * @throws Packetery\Exceptions\DatabaseException
     * @throws PrestaShopException
     */
    private function buildSection(int $orderId): array
    {
        return $this->getModule()->diContainer->get(CustomerReturnSectionProvider::class)->build($orderId);
    }

    /**
     * Creates the return with the contact entered in the form: the customer may
     * edit the e-mail and add/change the phone. Values are passed through as entered (trimmed): a blank
     * e-mail is rejected, a blank phone is dropped. The factory falls back to the order contact only on
     * a null override, which happens on the approval path (pending rows store a blank contact as NULL).
     *
     * @param array<int, int> $selection quantities keyed by id_order_detail
     *
     * @throws Packetery\Exceptions\DatabaseException
     */
    private function createReturn(int $orderId, array $selection): ReturnSubmissionResult
    {
        $email = trim((string) Tools::getValue('packetery_email'));
        $phone = trim((string) Tools::getValue('packetery_phone'));
        // captured here, at consent time: creating the return can lag (Packeta API call, or e-shop approval)
        $consentGivenAt = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');

        return $this->getModule()->diContainer->get(ClaimSubmitter::class)
            ->submit($orderId, ReturnEntity::SOURCE_CUSTOMER, $email, $phone, $consentGivenAt, $this->currentLanguageIso(), $selection);
    }

    /**
     * @param ReturnItemOption[] $options
     *
     * @return array<int, int>|null
     */
    private function parseItemSelection(array $options): ?array
    {
        return $this->getModule()->diContainer->get(ReturnItemSelectionParser::class)
            ->parse($options, Tools::getValue('packetery_return_items'));
    }

    /**
     * @param ReturnItemOption[] $options
     * @param array<int, int> $selection
     */
    private function isSelectionWithinCaps(array $options, array $selection): bool
    {
        $settings = $this->getModule()->diContainer->get(ReturnSettingsFactory::class)->fromConfig();

        return $this->getModule()->diContainer->get(ReturnEligibility::class)->isSelectionWithinCaps($settings, $options, $selection);
    }

    private function isFormCurrent(string $formState): bool
    {
        return (string) Tools::getValue('packetery_return_state') === $formState;
    }

    private function isConsentGiven(): bool
    {
        return (bool) Tools::getValue('packetery_return_consent');
    }

    private function currentLanguageIso(): string
    {
        /** @var Language $language */
        $language = $this->context->language;

        return (string) $language->iso_code;
    }

    /**
     * Loads the order only when it belongs to the logged-in customer (registered flow).
     */
    private function resolveOwnedOrder(int $orderId): ?Order
    {
        if ($orderId <= 0 || !$this->context->customer->isLogged()) {
            return null;
        }

        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order) || (int) $order->id_customer !== (int) $this->context->customer->id) {
            return null;
        }

        return $order;
    }

    /**
     * Finds the order whose reference matches and whose customer e-mail matches (guest credential).
     */
    private function findOrderByReferenceAndEmail(string $reference, string $email): ?Order
    {
        if ($reference === '' || $email === '') {
            return null;
        }

        foreach (Order::getByReference($reference) as $orderRow) {
            $order = new Order((int) $orderRow->id);
            if (!Validate::isLoadedObject($order)) {
                continue;
            }

            $customer = new Customer((int) $order->id_customer);
            if (Validate::isLoadedObject($customer) && strtolower($customer->email) === strtolower($email)) {
                return $order;
            }
        }

        return null;
    }

    /**
     * @param string|null $status 'created', 'pending', 'exists', 'consent', 'error', or null (shown as a flash in the order detail)
     *
     * @throws PrestaShopException
     */
    private function redirectToOrderDetail(int $orderId, ?string $status): void
    {
        $params = ['id_order' => $orderId];
        if ($status !== null) {
            $params['packetery_return'] = $status;
        }

        Tools::redirect($this->context->link->getPageLink('order-detail', true, null, $params));
    }

    private function getModule(): Packetery
    {
        /** @var Packetery $module */
        $module = $this->module;

        return $module;
    }
}
