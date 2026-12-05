<?php

declare(strict_types=1);

namespace WerkraumMedia\CartPdfZugferd\Tests\Unit\Service;

use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\CartPdf\Service\DocumentRenderServiceInterface;
use horstoeko\zugferd\ZugferdDocumentPdfReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use TCPDF;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use WerkraumMedia\CartPdfZugferd\Builder\InvoiceDocumentBuilder;
use WerkraumMedia\CartPdfZugferd\Configuration\SettingsProvider;
use WerkraumMedia\CartPdfZugferd\Event\ModifyDocumentEvent;
use WerkraumMedia\CartPdfZugferd\Service\ZugferdDocumentRenderService;
use WerkraumMedia\CartPdfZugferd\Tests\Unit\Fixtures\OrderFactory;

#[CoversClass(ZugferdDocumentRenderService::class)]
#[CoversClass(SettingsProvider::class)]
final class ZugferdDocumentRenderServiceTest extends TestCase
{
    #[Test]
    public function invoiceGetsTheEInvoiceData(): void
    {
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects(self::once())->method('dispatch')->with(self::isInstanceOf(ModifyDocumentEvent::class));

        $pdf = $this->service(self::pdf(), eventDispatcher: $eventDispatcher)->renderDocument(OrderFactory::order(), 'invoice');

        self::assertStringContainsString('<rsm:CrossIndustryInvoice', ZugferdDocumentPdfReader::getXmlFromContent($pdf));
        self::assertStringContainsString('pdfaid:part', $pdf, 'PDF/A identification in the metadata');
    }

    #[Test]
    public function orderWithPositionAtZeroPercentKeepsThePlainPdf(): void
    {
        $order = OrderFactory::order();
        $order->addProduct(OrderFactory::product('Voucher', 'VOUCHER', OrderFactory::taxClass('0'), 1, 50.00, 0.0));
        $plainPdf = self::pdf();

        self::assertSame($plainPdf, $this->service($plainPdf)->renderDocument($order, 'invoice'));
    }

    #[Test]
    public function otherDocumentTypesAndDisabledSettingsKeepThePlainPdf(): void
    {
        $plainPdf = self::pdf();

        self::assertSame($plainPdf, $this->service($plainPdf)->renderDocument(OrderFactory::order(), 'delivery'));
        self::assertSame($plainPdf, $this->service($plainPdf, enabled: false)->renderDocument(OrderFactory::order(), 'invoice'));
    }

    #[Test]
    public function failureKeepsThePlainPdfAndIsLogged(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        self::assertSame('no pdf', $this->service('no pdf', logger: $logger)->renderDocument(OrderFactory::order(), 'invoice'));
    }

    private function service(
        string $innerPdf,
        bool $enabled = true,
        ?EventDispatcherInterface $eventDispatcher = null,
        ?LoggerInterface $logger = null,
    ): ZugferdDocumentRenderService {
        $inner = $this->createStub(DocumentRenderServiceInterface::class);
        $inner->method('renderDocument')->willReturnCallback(
            static fn(Item $orderItem, string $pdfType): string => $innerPdf,
        );

        $settings = OrderFactory::settings($enabled);
        $configurationManager = $this->createStub(ConfigurationManagerInterface::class);
        $configurationManager->method('getConfiguration')->willReturn([
            'invoicePdf' => [
                'zugferd' => [
                    'enable' => $settings->enabled ? '1' : '0',
                    'seller' => $settings->seller,
                    'paymentMeans' => $settings->paymentMeans,
                ],
            ],
        ]);

        return new ZugferdDocumentRenderService(
            $inner,
            new SettingsProvider($configurationManager),
            new InvoiceDocumentBuilder(),
            $eventDispatcher ?? $this->createStub(EventDispatcherInterface::class),
            $logger ?? $this->createStub(LoggerInterface::class),
        );
    }

    private static function pdf(): string
    {
        $pdf = new TCPDF();
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->setFont('pdfahelvetica', '', 10);
        $pdf->AddPage();
        $pdf->writeHTML('Invoice 202610001');

        return $pdf->Output('', 'S');
    }
}
