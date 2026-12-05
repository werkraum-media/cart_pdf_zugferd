<?php

declare(strict_types=1);

namespace WerkraumMedia\CartPdfZugferd\Builder;

use DateInterval;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use Extcode\Cart\Domain\Model\Order\AbstractService;
use Extcode\Cart\Domain\Model\Order\BillingAddress;
use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Model\Order\TaxClass;
use horstoeko\zugferd\ZugferdDocumentBuilder;
use horstoeko\zugferd\ZugferdProfiles;
use WerkraumMedia\CartPdfZugferd\Configuration\Settings;

/**
 * Builds the e-invoice data (ZUGFeRD, profile EN 16931) of an order.
 *
 * All amounts are taken from the stored order, so the XML matches the visible
 * invoice: line amounts from the order products, shipping and payment as
 * charges and discounts as allowances on document level, the tax per rate
 * from the tax totals cart stored with the order. All positions use the VAT
 * category "S" (standard rate); orders with positions at 0 % are not handled,
 * see hasZeroRatePosition().
 */
final class InvoiceDocumentBuilder
{
    private const VAT = 'VAT';

    private const STANDARD_RATE = 'S';

    private const UNIT_ONE = 'C62';

    private const INVOICE = '380';

    private const CREDIT_TRANSFER = '58';

    /**
     * True if a product, the shipping, the payment or a discount with an
     * amount has a tax rate of 0 %. Such positions (e.g. multi-purpose
     * vouchers) are not subject to VAT, which EN 16931 does not allow next to
     * other VAT categories in one invoice.
     */
    public function hasZeroRatePosition(Item $orderItem): bool
    {
        foreach ($this->positions($orderItem) as [$taxClass, $amount]) {
            if ($amount !== 0.0 && $this->rate($taxClass) === 0.0) {
                return true;
            }
        }

        return false;
    }

    public function build(Item $orderItem, Settings $settings): ZugferdDocumentBuilder
    {
        $document = ZugferdDocumentBuilder::createNew(ZugferdProfiles::PROFILE_EN16931);
        $invoiceDate = $this->date($orderItem->getInvoiceDate()) ?? new DateTimeImmutable();

        $document->setDocumentInformation(
            (string) $orderItem->getInvoiceNumber(),
            self::INVOICE,
            $invoiceDate,
            $orderItem->getCurrencyCode() !== '' ? $orderItem->getCurrencyCode() : 'EUR',
        );
        $document->setDocumentSupplyChainEvent($invoiceDate);
        if ((string) $orderItem->getOrderNumber() !== '') {
            $document->setDocumentSellerOrderReferencedDocument(
                (string) $orderItem->getOrderNumber(),
                $this->date($orderItem->getOrderDate()),
            );
        }

        $this->addSeller($document, $settings);
        $this->addBuyer($document, $orderItem->getBillingAddress());

        $totals = new Totals();
        $this->addLines($document, $orderItem, $totals);
        $this->addCharges($document, $orderItem, $totals);
        $this->addAllowances($document, $orderItem, $totals);
        foreach ($orderItem->getTotalTax() as $tax) {
            $totals->addTax($this->rate($tax->getTaxClass()), $tax->getTax());
        }

        foreach ($totals->rates() as $rate) {
            $document->addDocumentTaxSimple(self::STANDARD_RATE, self::VAT, $totals->basis($rate), $totals->tax($rate), $rate);
        }

        $paid = $orderItem->getPayment()?->isPaid() ?? false;
        $grandTotal = $totals->grandTotal();
        $document->setDocumentSummation(
            $grandTotal,
            $paid ? 0.0 : $grandTotal,
            $totals->lineTotal(),
            $totals->chargeTotal(),
            $totals->allowanceTotal(),
            $totals->basisTotal(),
            $totals->taxTotal(),
            null,
            $paid ? $grandTotal : null,
        );

        $this->addPayment($document, $orderItem, $settings, $invoiceDate, $paid);

        return $document;
    }

    private function addSeller(ZugferdDocumentBuilder $document, Settings $settings): void
    {
        $document->setDocumentSeller($settings->seller('name'));
        if ($settings->seller('vatId') !== '') {
            $document->addDocumentSellerTaxRegistration('VA', $settings->seller('vatId'));
        }
        if ($settings->seller('taxNumber') !== '') {
            $document->addDocumentSellerTaxRegistration('FC', $settings->seller('taxNumber'));
        }
        $document->setDocumentSellerAddress(
            $settings->seller('street'),
            null,
            null,
            $settings->seller('zip'),
            $settings->seller('city'),
            $settings->seller('country') !== '' ? strtoupper($settings->seller('country')) : 'DE',
        );
        if ($settings->seller('registration') !== '') {
            $document->setDocumentSellerLegalOrganisation($settings->seller('registration'), null, $settings->seller('name'));
        }
        $document->setDocumentSellerContact(
            $this->nullIfEmpty($settings->seller('contactName')),
            null,
            $this->nullIfEmpty($settings->seller('phone')),
            null,
            $this->nullIfEmpty($settings->seller('email')),
        );
        if ($settings->seller('email') !== '') {
            $document->setDocumentSellerCommunication('EM', $settings->seller('email'));
        }
    }

    private function addBuyer(ZugferdDocumentBuilder $document, ?BillingAddress $address): void
    {
        if ($address === null) {
            return;
        }

        $person = trim($address->getFirstName() . ' ' . $address->getLastName());
        $document->setDocumentBuyer($address->getCompany() !== '' ? $address->getCompany() : $person);
        $document->setDocumentBuyerAddress(
            trim($address->getStreet() . ' ' . $address->getStreetNumber()),
            $this->nullIfEmpty($address->getAddition()),
            null,
            $address->getZip(),
            $address->getCity(),
            $address->getCountry() !== '' ? strtoupper($address->getCountry()) : 'DE',
        );
        if ($address->getCompany() !== '' && $person !== '') {
            $document->setDocumentBuyerContact($person, null, $this->nullIfEmpty($address->getPhone()), null, $this->nullIfEmpty($address->getEmail()));
        }
        if ($address->getEmail() !== '') {
            $document->setDocumentBuyerCommunication('EM', $address->getEmail());
        }
        if ($address->getTaxIdentificationNumber() !== '') {
            $document->addDocumentBuyerTaxRegistration('VA', $address->getTaxIdentificationNumber());
        }
    }

    private function addLines(ZugferdDocumentBuilder $document, Item $orderItem, Totals $totals): void
    {
        $line = 0;
        foreach ($orderItem->getProducts() as $product) {
            $count = max(1, $product->getCount());
            $rate = $this->rate($product->getTaxClass());
            $net = round($product->getNet(), 2);

            $document->addNewPosition((string) ++$line);
            $document->setDocumentPositionProductDetails(
                $product->getTitle(),
                null,
                $this->nullIfEmpty($product->getSku()),
            );
            $document->setDocumentPositionNetPrice(round($net / $count, 4));
            $document->setDocumentPositionQuantity((float) $count, self::UNIT_ONE);
            $document->addDocumentPositionTax(self::STANDARD_RATE, self::VAT, $rate);
            $document->setDocumentPositionLineSummation($net);

            $totals->addLine($rate, $net);
        }
    }

    private function addCharges(ZugferdDocumentBuilder $document, Item $orderItem, Totals $totals): void
    {
        foreach ([$orderItem->getShipping(), $orderItem->getPayment()] as $service) {
            if (!$service instanceof AbstractService || round($service->getNet(), 2) === 0.0) {
                continue;
            }

            $rate = $this->rate($service->getTaxClass());
            $net = round($service->getNet(), 2);
            $document->addDocumentAllowanceCharge($net, true, self::STANDARD_RATE, self::VAT, $rate, null, null, null, null, null, null, $service->getName());
            $totals->addCharge($rate, $net);
        }
    }

    private function addAllowances(ZugferdDocumentBuilder $document, Item $orderItem, Totals $totals): void
    {
        foreach ($orderItem->getDiscounts() as $discount) {
            $net = round(abs($discount->getNet()), 2);
            if ($net === 0.0) {
                continue;
            }

            $rate = $this->rate($discount->getTaxClass());
            $document->addDocumentAllowanceCharge($net, false, self::STANDARD_RATE, self::VAT, $rate, null, null, null, null, null, null, $discount->getTitle());
            $totals->addAllowance($rate, $net);
        }
    }

    private function addPayment(ZugferdDocumentBuilder $document, Item $orderItem, Settings $settings, DateTimeInterface $invoiceDate, bool $paid): void
    {
        $payment = $orderItem->getPayment();
        $code = $settings->paymentMeansCode($payment?->getProvider());

        if ($code === self::CREDIT_TRANSFER && $settings->seller('iban') !== '') {
            $document->addDocumentPaymentMeanToCreditTransfer(
                str_replace(' ', '', $settings->seller('iban')),
                $this->nullIfEmpty($settings->seller('name')),
                null,
                $this->nullIfEmpty(str_replace(' ', '', $settings->seller('bic'))),
                (string) $orderItem->getInvoiceNumber(),
            );
        } else {
            $document->addDocumentPaymentMean($code, $payment?->getName());
        }

        if ($paid) {
            return;
        }

        $dueDate = DateTimeImmutable::createFromInterface($invoiceDate)->add(new DateInterval('P' . max(0, $settings->dueDays) . 'D'));
        $document->addDocumentPaymentTerm($this->nullIfEmpty($settings->paymentTerms), $dueDate);
    }

    /**
     * @return iterable<array{0: ?TaxClass, 1: float}> tax class and amount of each position
     */
    private function positions(Item $orderItem): iterable
    {
        foreach ($orderItem->getProducts() as $product) {
            yield [$product->getTaxClass(), round($product->getGross(), 2)];
        }
        foreach ([$orderItem->getShipping(), $orderItem->getPayment()] as $service) {
            if ($service instanceof AbstractService) {
                yield [$service->getTaxClass(), round($service->getGross(), 2)];
            }
        }
        foreach ($orderItem->getDiscounts() as $discount) {
            yield [$discount->getTaxClass(), round($discount->getGross(), 2)];
        }
    }

    private function rate(?TaxClass $taxClass): float
    {
        if ($taxClass === null) {
            return 0.0;
        }

        return is_numeric($taxClass->getValue()) ? (float) $taxClass->getValue() : round($taxClass->getCalc() * 100, 2);
    }

    private function date(?DateTime $date): ?DateTimeImmutable
    {
        return $date === null ? null : DateTimeImmutable::createFromMutable($date);
    }

    private function nullIfEmpty(string $value): ?string
    {
        return $value === '' ? null : $value;
    }
}
