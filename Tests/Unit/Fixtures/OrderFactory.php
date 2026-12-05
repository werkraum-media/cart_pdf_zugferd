<?php

declare(strict_types=1);

namespace WerkraumMedia\CartPdfZugferd\Tests\Unit\Fixtures;

use DateTime;
use Extcode\Cart\Domain\Model\Order\BillingAddress;
use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Model\Order\Payment;
use Extcode\Cart\Domain\Model\Order\Product;
use Extcode\Cart\Domain\Model\Order\Shipping;
use Extcode\Cart\Domain\Model\Order\Tax;
use Extcode\Cart\Domain\Model\Order\TaxClass;
use WerkraumMedia\CartPdfZugferd\Configuration\Settings;

/**
 * Orders as cart stores them: gross prices, net and tax per position, tax
 * totals per tax class.
 */
final class OrderFactory
{
    public static function taxClass(string $value): TaxClass
    {
        $taxClass = new TaxClass();
        $taxClass->setValue($value);
        $taxClass->setCalc((float) $value / 100);

        return $taxClass;
    }

    /**
     * A book (7 %), two cups (19 %) and shipping (19 %), paid by the given
     * provider (null: prepayment, open).
     */
    public static function order(?string $paymentProvider = null): Item
    {
        $normal = self::taxClass('19');
        $reduced = self::taxClass('7');

        $order = new Item();
        $order->setInvoiceNumber('202610001');
        $order->setInvoiceDate(new DateTime('2026-12-05'));
        $order->setOrderNumber('202620001');
        $order->setOrderDate(new DateTime('2026-12-04'));
        $order->setCurrencyCode('EUR');

        $order->addProduct(self::product('Book', '9783000000001', $reduced, 1, 21.40, 1.40));
        $order->addProduct(self::product('Cup', 'CUP-1', $normal, 2, 23.80, 3.80));
        $order->setShipping(self::service(new Shipping(), 'Standard', $normal, 4.00, 0.64, 'open'));
        $order->setPayment(self::service(
            new Payment(),
            $paymentProvider === null ? 'Prepayment' : 'Online',
            $normal,
            0.0,
            0.0,
            $paymentProvider === null ? 'open' : 'paid',
            $paymentProvider,
        ));
        $order->addTotalTax(new Tax(4.44, $normal));
        $order->addTotalTax(new Tax(1.40, $reduced));

        $address = new BillingAddress();
        $address->setFirstName('Erika');
        $address->setLastName('Mustermann');
        $address->setStreet('Hauptstraße 1');
        $address->setZip('99084');
        $address->setCity('Erfurt');
        $address->setCountry('de');
        $address->setEmail('erika@example.org');
        $order->setBillingAddress($address);

        return $order;
    }

    public static function product(string $title, string $sku, TaxClass $taxClass, int $count, float $gross, float $tax): Product
    {
        $product = new Product();
        $product->setTitle($title);
        $product->setSku($sku);
        $product->setTaxClass($taxClass);
        $product->setCount($count);
        $product->setGross($gross);
        $product->setNet(round($gross - $tax, 2));
        $product->setTax($tax);

        return $product;
    }

    public static function settings(bool $enabled = true): Settings
    {
        return Settings::fromArray([
            'enable' => $enabled ? '1' : '0',
            'seller' => [
                'name' => 'Muster GmbH',
                'street' => 'Musterstraße 1',
                'zip' => '00000',
                'city' => 'Musterstadt',
                'country' => 'DE',
                'vatId' => 'DE123456789',
                'email' => 'shop@example.org',
                'iban' => 'DE02 1203 0000 0000 2020 51',
                'bic' => 'BYLADEM1001',
            ],
            'paymentMeans' => ['default' => '58', 'CREDITCARD' => '54', 'PAYPAL' => '68'],
            'dueDays' => '14',
        ]);
    }

    /**
     * @template T of Payment|Shipping
     *
     * @param T $service
     *
     * @return T
     */
    private static function service(Payment|Shipping $service, string $name, TaxClass $taxClass, float $gross, float $tax, string $status, ?string $provider = null): Payment|Shipping
    {
        $service->setName($name);
        $service->setTaxClass($taxClass);
        $service->setGross($gross);
        $service->setNet(round($gross - $tax, 2));
        $service->setTax($tax);
        $service->setStatus($status);
        if ($service instanceof Payment && $provider !== null) {
            $service->setProvider($provider);
        }

        return $service;
    }
}
