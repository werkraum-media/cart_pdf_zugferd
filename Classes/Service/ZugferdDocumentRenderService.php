<?php

declare(strict_types=1);

namespace WerkraumMedia\CartPdfZugferd\Service;

use Extcode\Cart\Domain\Model\Order\Item as OrderItem;
use Extcode\CartPdf\Service\DocumentRenderServiceInterface;
use horstoeko\zugferd\ZugferdDocumentPdfBuilder;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use WerkraumMedia\CartPdfZugferd\Builder\InvoiceDocumentBuilder;
use WerkraumMedia\CartPdfZugferd\Configuration\SettingsProvider;
use WerkraumMedia\CartPdfZugferd\Event\ModifyDocumentEvent;

/**
 * Decorates the document rendering of cart_pdf: embeds the e-invoice data
 * into the PDF (PDF/A-3) when it is enabled for the document type.
 *
 * If building the e-invoice fails, the plain PDF is returned and the error is
 * logged, so creating the invoice does not break the order.
 */
final readonly class ZugferdDocumentRenderService implements DocumentRenderServiceInterface
{
    public function __construct(
        private DocumentRenderServiceInterface $inner,
        private SettingsProvider $settingsProvider,
        private InvoiceDocumentBuilder $documentBuilder,
        private EventDispatcherInterface $eventDispatcher,
        private LoggerInterface $logger,
    ) {}

    public function renderDocument(OrderItem $orderItem, string $pdfType): string
    {
        $pdf = $this->inner->renderDocument($orderItem, $pdfType);

        $settings = $this->settingsProvider->forPdfType($pdfType);
        if (!$settings->enabled) {
            return $pdf;
        }
        if ($settings->skipWhenZeroRate && $this->documentBuilder->hasZeroRatePosition($orderItem)) {
            return $pdf;
        }

        try {
            $document = $this->documentBuilder->build($orderItem, $settings);
            $this->eventDispatcher->dispatch(new ModifyDocumentEvent($orderItem, $document, $settings));

            return (new ZugferdDocumentPdfBuilder($document, $pdf))
                ->generateDocument()
                ->downloadString();
        } catch (Throwable $exception) {
            $this->logger->error('Could not add the e-invoice data to the {type} PDF of order {order}: {message}', [
                'type' => $pdfType,
                'order' => $orderItem->getOrderNumber(),
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);

            return $pdf;
        }
    }
}
