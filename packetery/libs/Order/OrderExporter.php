<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */

namespace Packetery\Order;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Packetery;
use Packetery\Address\AddressTools;
use Packetery\Carrier\CarrierTools;
use Packetery\Exceptions\DatabaseException;
use Packetery\Exceptions\ExportException;
use Packetery\Payment\PaymentRepository;
use Packetery\Tools\ConfigHelper;

class OrderExporter
{
    /** @var \Packetery */
    private $module;

    /** @var Packetery\Weight\Calculator */
    private $weightCalculator;

    public function __construct(\Packetery $module, Packetery\Weight\Calculator $weightCalculator)
    {
        $this->module = $module;
        $this->weightCalculator = $weightCalculator;
    }

    /**
     * @param \Order $order
     *
     * @return array
     *
     * @throws ExportException
     * @throws DatabaseException
     * @throws \ReflectionException
     */
    public function prepareData(\Order $order)
    {
        /** @var OrderRepository $orderRepository */
        $orderRepository = $this->module->diContainer->get(OrderRepository::class);
        $packeteryOrder = $orderRepository->getWithShopById($order->id);

        if (empty($packeteryOrder) || empty($packeteryOrder['id_branch'])) {
            throw new ExportException($this->module->l('Unable to load information required to export order', 'orderexporter') . ' ' . $order->id);
        }

        [$exportCurrency, $total] = $this->getCurrencyAndTotalValue($order, $packeteryOrder);

        /** @var CodResolver $codResolver */
        $codResolver = $this->module->diContainer->get(CodResolver::class);
        $codValue = $codResolver->roundCodByCurrency(
            $codResolver->resolveCodValue($packeteryOrder, (float) $total),
            $exportCurrency
        );

        $address = new \Address($order->id_address_delivery);
        $phone = '';
        if (\Tools::strlen($address->phone)) {
            $phone = trim($address->phone);
        }
        if (\Tools::strlen($address->phone_mobile)) {
            $phone = trim($address->phone_mobile);
        }

        $weight = $this->weightCalculator->getFinalWeight($packeteryOrder);
        $weight = (!$weight ? '' : $weight);

        /** @var OrderNumberResolver $orderNumberResolver */
        $orderNumberResolver = $this->module->diContainer->get(OrderNumberResolver::class);
        $number = $orderNumberResolver->getPreferredOrderNumber($order);
        $idShop = ((string) $packeteryOrder['id_shop'] !== '') ? $packeteryOrder['id_shop'] : '';
        $senderLabel = (string) ConfigHelper::get('PACKETERY_ESHOP_ID', $packeteryOrder['id_shop_group'], $idShop);
        $customer = $order->getCustomer();

        $size = [];
        $dimensions = ['length', 'height', 'width'];
        foreach ($dimensions as $dimension) {
            if (isset($packeteryOrder[$dimension])) {
                $size[$dimension] = (int) $packeteryOrder[$dimension];
            }
        }

        if ($packeteryOrder['age_verification_required'] === null) {
            $adultContent = $orderRepository->isOrderForAdults($order->id);
        } else {
            $adultContent = (bool) $packeteryOrder['age_verification_required'];
        }
        if ($adultContent === true && CarrierTools::orderSupportsAgeVerification($packeteryOrder) === false) {
            throw new ExportException(sprintf($this->module->l('Order %s contains product only for adults, but the carrier does not support age verification.', 'orderexporter'), $order->id));
        }

        $company = ($address->company === '') ? $customer->company : $address->company;

        $note = strtr(
            (string) ConfigHelper::get('PACKETERY_LABEL_NOTE'),
            [
                '{{order-id}}' => (string) $order->id,
                '{{order-reference}}' => $order->reference,
            ]
        );

        $data = [
            'number' => $number,
            'currency' => $exportCurrency,
            'value' => $total,
            'codValue' => $codValue,
            'weight' => $weight,
            'size' => $size,

            'senderLabel' => $senderLabel,
            'pickupPointOrCarrier' => $packeteryOrder['id_branch'],
            'carrierPickupPoint' => $packeteryOrder['carrier_pickup_point'],

            'firstName' => $address->firstname === '' ? $customer->firstname : $address->firstname,
            'lastName' => $address->lastname === '' ? $customer->lastname : $address->lastname,
            'company' => ($company ?? ''),
            'phone' => $phone,
            'email' => $customer->email,
            'adultContent' => $adultContent,
            'note' => $note,
        ];

        if ($packeteryOrder['is_ad']) {
            if (AddressTools::hasValidatedAddress($packeteryOrder)) {
                $data['zip'] = $packeteryOrder['zip'];
                $data['city'] = $packeteryOrder['city'];
                $data['street'] = $packeteryOrder['street'];
                $data['houseNumber'] = $packeteryOrder['house_number'];
            } else {
                $data['zip'] = str_replace(' ', '', $address->postcode);
                $data['city'] = $address->city;
                $data['street'] = $address->address1;
            }
        }

        return $data;
    }

    /**
     * @param \Order $order
     * @param array<string, mixed> $packeteryOrder data from database
     *
     * @return PriceConversionParameters
     */
    private function getDataForTotalPriceConversion(\Order $order, array $packeteryOrder): PriceConversionParameters
    {
        if ($packeteryOrder['price_total'] === null) {
            $totalPrice = $order->total_paid;
            $defaultPackagePrice = ConfigHelper::get('PACKETERY_DEFAULT_PACKAGE_PRICE');
            if ($defaultPackagePrice > 0 && $totalPrice <= 0) {
                $totalPrice = $defaultPackagePrice;
            }
        } else {
            $totalPrice = $packeteryOrder['price_total'];
        }

        $orderCurrency = new \Currency($order->id_currency);

        return new PriceConversionParameters(
            $packeteryOrder['currency_branch'],
            (float) $totalPrice,
            $orderCurrency
        );
    }

    /**
     * @param array<string, mixed> $packeteryOrder data from database
     *
     * @return array<int, string|float>
     *
     * @throws ExportException
     */
    private function getCurrencyAndTotalValue(\Order $order, array $packeteryOrder): array
    {
        $priceConversionParameters = $this->getDataForTotalPriceConversion($order, $packeteryOrder);
        $packeteryCurrency = $priceConversionParameters->getPacketeryCurrency();
        $orderCurrency = $priceConversionParameters->getOrderCurrency();
        $exportCurrency = $orderCurrency->iso_code;
        $totalPrice = $priceConversionParameters->getTotalPrice();

        if ($packeteryCurrency === null) {
            throw new ExportException($this->module->l('Can\'t find currency of pickup point, order', 'orderexporter') . ' - ' . $order->id);
        }
        if (
            $orderCurrency->iso_code !== $packeteryCurrency
            && (bool) ConfigHelper::get(ConfigHelper::KEY_USE_PS_CURRENCY_CONVERSION) === true
        ) {
            $exportCurrency = $packeteryCurrency;

            if ($packeteryOrder['price_total'] === null) {
                $paymentRepository = $this->module->diContainer->get(PaymentRepository::class);
                $totalPrice = $paymentRepository->getRateTotal(
                    $orderCurrency->iso_code,
                    $packeteryCurrency,
                    $totalPrice
                );
                if ($totalPrice === null) {
                    throw new ExportException($this->module->l('Unable to find the exchange rate in the PrestaShop currency settings for the destination country of the order', 'orderexporter') . ': ' . $order->id);
                }
            }
        }

        return [$exportCurrency, $totalPrice];
    }

    /**
     * Can return currency loaded from PS order instead of from packetery order. Total value is not converted in this case.
     *
     * @param array<string, mixed> $packeteryOrder data from database
     *
     * @return array{0: string, 1: float|int|null} value is null when the exchange rate is missing
     */
    public function findCurrencyAndTotalValue(\Order $order, array $packeteryOrder): array
    {
        $priceConversionParameters = $this->getDataForTotalPriceConversion($order, $packeteryOrder);
        $packeteryCurrency = $priceConversionParameters->getPacketeryCurrency();
        $orderCurrency = $priceConversionParameters->getOrderCurrency();
        $exportCurrency = $orderCurrency->iso_code;
        $totalPrice = $priceConversionParameters->getTotalPrice();

        if ($this->convertsToPacketeryCurrency($orderCurrency, $packeteryCurrency)) {
            $exportCurrency = $packeteryCurrency;
            if ($packeteryOrder['price_total'] === null) {
                $paymentRepository = $this->module->diContainer->get(PaymentRepository::class);
                $totalPrice = $paymentRepository->getRateTotal(
                    $orderCurrency->iso_code,
                    $packeteryCurrency,
                    $totalPrice
                );
            }
        }

        return [$exportCurrency, $totalPrice];
    }

    /**
     * Value of a part of the order (e.g. the returned items), in the currency the packet is exported in.
     *
     * @param array<string, mixed> $packeteryOrder data from database
     *
     * @return array{0: string, 1: float|null} value is null when the exchange rate is missing
     */
    public function findCurrencyAndValue(\Order $order, array $packeteryOrder, float $value): array
    {
        $orderCurrency = new \Currency($order->id_currency);
        $packeteryCurrency = $packeteryOrder['currency_branch'];
        if (!$this->convertsToPacketeryCurrency($orderCurrency, $packeteryCurrency)) {
            return [$orderCurrency->iso_code, $value];
        }

        $paymentRepository = $this->module->diContainer->get(PaymentRepository::class);

        return [$packeteryCurrency, $paymentRepository->getRateTotal($orderCurrency->iso_code, $packeteryCurrency, $value)];
    }

    /**
     * @param string|null $packeteryCurrency
     */
    private function convertsToPacketeryCurrency(\Currency $orderCurrency, $packeteryCurrency): bool
    {
        return $packeteryCurrency !== null
            && $orderCurrency->iso_code !== $packeteryCurrency
            && (bool) ConfigHelper::get(ConfigHelper::KEY_USE_PS_CURRENCY_CONVERSION) === true;
    }
}
