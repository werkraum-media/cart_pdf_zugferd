<?php

declare(strict_types=1);

namespace WerkraumMedia\CartPdfZugferd\Event;

use Extcode\Cart\Domain\Model\Order\Item;
use horstoeko\zugferd\ZugferdDocumentBuilder;
use WerkraumMedia\CartPdfZugferd\Configuration\Settings;

/**
 * Dispatched after the e-invoice data of an order was built and before it is
 * embedded into the PDF. Listeners may add data (e.g. a buyer reference).
 */
final readonly class ModifyDocumentEvent
{
    public function __construct(
        public Item $orderItem,
        public ZugferdDocumentBuilder $document,
        public Settings $settings,
    ) {}
}
