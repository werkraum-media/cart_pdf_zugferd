# cart_pdf_zugferd

ZUGFeRD e-invoices for [extcode/cart](https://github.com/extcode/cart) shops: the extension adds the invoice data as XML (ZUGFeRD 2 / Factur-X, profile EN 16931) to the invoice PDFs of [extcode/cart-pdf](https://github.com/extcode/cart_pdf) and turns them into PDF/A-3. Layout and workflow of the invoices stay as they are.

It builds on [horstoeko/zugferd](https://github.com/horstoeko/zugferd).

## Requirements

- TYPO3 14.3, PHP 8.2–8.5
- extcode/cart ^12.8, extcode/cart-pdf ^9.0
- An embedded font for the PDF (PDF/A). The site set uses `pdfahelvetica`, shipped with TCPDF. cart-pdf must use this font in header and footer as well (https://github.com/extcode/cart_pdf/pull/78).

## Installation

```
composer require werkraummedia/cart-pdf-zugferd
```

Add the site set "Shopping Cart - Cart Pdf - ZUGFeRD e-invoice" (`werkraummedia/cart-pdf-zugferd`) to the site, after the sets of cart-pdf.

## Configuration

TypoScript in `plugin.tx_cartpdf.invoicePdf.zugferd`:

| Setting | Default | Meaning |
|---|---|---|
| `enable` | `1` | Add the e-invoice data to invoices |
| `skipWhenZeroRate` | `1` | Keep the plain PDF if a product, the shipping, the payment or a discount has a tax rate of 0 % (see below) |
| `seller.name`, `street`, `zip`, `city`, `country` | – / `DE` | Seller (mandatory) |
| `seller.vatId`, `taxNumber` | – | VAT identification number (`VA`) and tax number (`FC`) |
| `seller.registration` | – | Legal registration, e.g. `HRB 12345` |
| `seller.contactName`, `phone`, `email` | – | Contact; the e-mail is also the electronic address of the seller |
| `seller.iban`, `bic` | – | Bank account for payments by credit transfer |
| `paymentMeans.<provider>` | see below | UNTDID 4461 payment means code per payment provider of cart, `default` for payments without provider |
| `dueDays` | `14` | Due date of unpaid invoices: invoice date plus days |
| `paymentTerms` | – | Text of the payment terms |

Payment means: `default = 58` (SEPA credit transfer, with the IBAN of the seller), `GIROSOLUTION_CREDITCARD = 54` (credit card), `GIROSOLUTION_PAYPAL = 68` (online payment service). Paid orders get the total as prepaid amount and an amount due of 0.

## What the e-invoice contains

- Invoice number and date, order number, delivery date = invoice date
- Seller from the settings, buyer from the billing address (company or name, address, e-mail, VAT ID)
- One line per order product (title, SKU, quantity, net price), VAT category `S` with its rate
- Shipping and payment costs as charges, discounts as allowances on document level
- VAT breakdown per rate: net amounts from the order, tax from the tax totals stored with the order, so the XML matches the visible invoice
- Payment means and, for unpaid orders, the due date

## Limits

- **Positions at 0 % VAT**: multi-purpose vouchers and similar positions are not subject to VAT (category `O`), and EN 16931 does not allow `O` next to other VAT categories. With `skipWhenZeroRate` such orders keep the plain PDF.
- No XRechnung (buyer reference / Leitweg-ID), no credit notes or cancellations.
- If building the e-invoice fails, the plain PDF is used and the error is logged, so the order is not affected.

## Extending

`WerkraumMedia\CartPdfZugferd\Event\ModifyDocumentEvent` is dispatched after the data was built and before it is embedded; listeners get the order, the `ZugferdDocumentBuilder` and the settings, e.g. to add a buyer reference.

## Development

QA runs in Docker, e.g. with the TYPO3 testing image:

```
docker run --rm -v "$PWD":/app -w /app ghcr.io/typo3/core-testing-php85:latest composer update
docker run --rm -v "$PWD":/app -w /app ghcr.io/typo3/core-testing-php85:latest composer qa
```

`composer qa` runs php-cs-fixer (dry run), PHPStan (level max) and the unit tests. The tests build e-invoices from sample orders, validate them against the schema and check amounts, payment means and the 0 % rule.

Validate a generated PDF (PDF/A-3 and EN 16931) with the [Mustang](https://github.com/ZUGFeRD/mustangproject) CLI:

```
docker run --rm -v "$PWD":/w -w /w eclipse-temurin:21-jre java -jar Mustang-CLI-<version>.jar --action validate --source invoice.pdf
```

## License

GPL-2.0-or-later
