<?php

declare(strict_types=1);

namespace WerkraumMedia\CartPdfZugferd\Tests\Unit\Builder;

use DOMDocument;
use DOMNode;
use DOMXPath;
use horstoeko\zugferd\ZugferdDocumentBuilder;
use horstoeko\zugferd\ZugferdDocumentValidator;
use horstoeko\zugferd\ZugferdXsdValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WerkraumMedia\CartPdfZugferd\Builder\InvoiceDocumentBuilder;
use WerkraumMedia\CartPdfZugferd\Builder\Totals;
use WerkraumMedia\CartPdfZugferd\Tests\Unit\Fixtures\OrderFactory;

#[CoversClass(InvoiceDocumentBuilder::class)]
#[CoversClass(Totals::class)]
final class InvoiceDocumentBuilderTest extends TestCase
{
    #[Test]
    public function documentIsValid(): void
    {
        $document = (new InvoiceDocumentBuilder())->build(OrderFactory::order(), OrderFactory::settings());

        $xsdValidator = (new ZugferdXsdValidator($document))->validate();
        self::assertFalse($xsdValidator->validationFailed(), implode("\n", $xsdValidator->validationErrors()));
        self::assertCount(0, (new ZugferdDocumentValidator($document))->validateDocument());
    }

    #[Test]
    public function documentContainsHeaderSellerAndBuyer(): void
    {
        $xpath = $this->xpath((new InvoiceDocumentBuilder())->build(OrderFactory::order(), OrderFactory::settings()));

        self::assertSame('202610001', $this->value($xpath, '//rsm:ExchangedDocument/ram:ID'));
        self::assertSame('380', $this->value($xpath, '//rsm:ExchangedDocument/ram:TypeCode'));
        self::assertSame('20261205', $this->value($xpath, '//rsm:ExchangedDocument/ram:IssueDateTime/udt:DateTimeString'));
        self::assertSame('202620001', $this->value($xpath, '//ram:SellerOrderReferencedDocument/ram:IssuerAssignedID'));
        self::assertSame('Muster GmbH', $this->value($xpath, '//ram:SellerTradeParty/ram:Name'));
        self::assertSame('DE123456789', $this->value($xpath, '//ram:SellerTradeParty/ram:SpecifiedTaxRegistration/ram:ID[@schemeID="VA"]'));
        self::assertSame('Erika Mustermann', $this->value($xpath, '//ram:BuyerTradeParty/ram:Name'));
        self::assertSame('DE', $this->value($xpath, '//ram:BuyerTradeParty/ram:PostalTradeAddress/ram:CountryID'));
    }

    #[Test]
    public function linesShippingAndTaxAddUpToTheTotalOfTheOrder(): void
    {
        $xpath = $this->xpath((new InvoiceDocumentBuilder())->build(OrderFactory::order(), OrderFactory::settings()));

        self::assertSame(['20.00', '20.00'], $this->values($xpath, '//ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeSettlementLineMonetarySummation/ram:LineTotalAmount'));
        self::assertSame(['1.00', '2.00'], $this->values($xpath, '//ram:SpecifiedLineTradeDelivery/ram:BilledQuantity'));
        self::assertSame('3.36', $this->value($xpath, '//ram:SpecifiedTradeAllowanceCharge[ram:ChargeIndicator/udt:Indicator="true"]/ram:ActualAmount'));

        self::assertSame(['23.36', '20.00'], $this->values($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:BasisAmount'));
        self::assertSame(['4.44', '1.40'], $this->values($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:CalculatedAmount'));
        self::assertSame(['19.00', '7.00'], $this->values($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:RateApplicablePercent'));

        $summation = '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/';
        self::assertSame('40.00', $this->value($xpath, $summation . 'ram:LineTotalAmount'));
        self::assertSame('3.36', $this->value($xpath, $summation . 'ram:ChargeTotalAmount'));
        self::assertSame('43.36', $this->value($xpath, $summation . 'ram:TaxBasisTotalAmount'));
        self::assertSame('5.84', $this->value($xpath, $summation . 'ram:TaxTotalAmount'));
        self::assertSame('49.20', $this->value($xpath, $summation . 'ram:GrandTotalAmount'));
    }

    #[Test]
    public function prepaymentIsACreditTransferWithDueDate(): void
    {
        $xpath = $this->xpath((new InvoiceDocumentBuilder())->build(OrderFactory::order(), OrderFactory::settings()));

        self::assertSame('58', $this->value($xpath, '//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode'));
        self::assertSame('DE02120300000000202051', $this->value($xpath, '//ram:PayeePartyCreditorFinancialAccount/ram:IBANID'));
        self::assertSame('202610001', $this->value($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:PaymentReference'));
        self::assertSame('20261219', $this->value($xpath, '//ram:SpecifiedTradePaymentTerms/ram:DueDateDateTime/udt:DateTimeString'));
        self::assertSame('49.20', $this->value($xpath, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:DuePayableAmount'));
    }

    #[Test]
    public function paidOrderHasNoAmountDue(): void
    {
        $xpath = $this->xpath((new InvoiceDocumentBuilder())->build(OrderFactory::order('PAYPAL'), OrderFactory::settings()));

        self::assertSame('68', $this->value($xpath, '//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode'));
        self::assertSame('49.20', $this->value($xpath, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TotalPrepaidAmount'));
        self::assertSame('0.00', $this->value($xpath, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:DuePayableAmount'));
        self::assertSame([], $this->values($xpath, '//ram:SpecifiedTradePaymentTerms/ram:DueDateDateTime'));
    }

    #[Test]
    public function positionAtZeroPercentIsDetected(): void
    {
        $builder = new InvoiceDocumentBuilder();
        $order = OrderFactory::order();

        self::assertFalse($builder->hasZeroRatePosition($order), 'Payment without amount does not count.');

        $order->addProduct(OrderFactory::product('Voucher', 'VOUCHER', OrderFactory::taxClass('0'), 1, 50.00, 0.0));

        self::assertTrue($builder->hasZeroRatePosition($order));
    }

    private function xpath(ZugferdDocumentBuilder $document): DOMXPath
    {
        $dom = new DOMDocument();
        $dom->loadXML($document->getContent());

        return new DOMXPath($dom);
    }

    private function value(DOMXPath $xpath, string $query): string
    {
        $values = $this->values($xpath, $query);
        self::assertCount(1, $values, $query);

        return $values[0];
    }

    /**
     * @return list<string>
     */
    private function values(DOMXPath $xpath, string $query): array
    {
        $nodes = $xpath->query($query);
        self::assertNotFalse($nodes, $query);

        $values = [];
        foreach ($nodes as $node) {
            if ($node instanceof DOMNode) {
                $values[] = trim($node->textContent);
            }
        }

        return $values;
    }
}
