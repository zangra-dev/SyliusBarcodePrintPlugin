<p align="center">
    <img src="docs/images/label-example.png" alt="Example of a printed product label: EAN-13 barcode, product code and company details" width="420">
</p>

# Sylius Barcode Print Plugin

Sylius plugin (`zangra/sylius-barcode-print-plugin`) that prints product labels with barcodes from the Sylius admin, on any printer that understands ZPL.

## Table of contents

- [Overview](#overview)
- [Installation](#installation)
- [HowTo](#howto)
- [Customization](#customization)
- [Test](#test)
- [License](#license)

## Overview

The plugin turns Sylius product data (variant code, EAN, quantity, free text, icons) into [ZPL](https://en.wikipedia.org/wiki/Zebra_Programming_Language) and sends it to a label printer. It is not tied to one printer model: any thermal printer that accepts ZPL on raw TCP (port 9100) works, such as Zebra, TSC and others. It was developed and tested against a TSC TTP-2410MU (203 dpi, 50.8 x 25.4 mm labels).

### What it does

- **Label templates**: a ZPL file with `{{variable}}` tokens plus a table of variable definitions (key, label, type `text` / `ean13` / `icons`, default, required). Managed in the admin under Configuration > Label templates.
- **Printers**: host, port, transport and agent URL, managed in the admin under Configuration > Label printers.
- **Print button**: a hookable Twig component (`zangra_barcode_print:print_button`) that opens a modal with the template list (only when more than one template is enabled), the printer, the variable fields and the quantity. On the order page it lists the printable order items instead.
- **Print agent**: a small Go program (`agent/`) that runs on each PC and forwards the ZPL to the printer.

### Previewing a template

Since the output is plain ZPL, you can check a label without printing it by pasting the ZPL into any ZPL viewer, for example [labelixa.com](https://labelixa.com) (one of many online viewers; Labelary and others work as well).

### How a label gets printed

Sylius usually runs remotely and cannot reach the printer, and a browser cannot open raw TCP. So:

```mermaid
sequenceDiagram
    participant B as Browser
    participant S as Sylius
    participant A as Agent (PC)
    participant P as Printer
    B->>S: 1. XHR POST /admin/barcode-print/render
    S-->>B: 2. ZPL (validated and rendered)
    B->>A: 3. POST http://127.0.0.1:9101/print
    A->>P: 4. TCP 9100
```

- Transport `local_agent`: the endpoint `POST /admin/barcode-print/render` returns `{zpl, agentUrl, host, port}` and the browser sends it to the agent.
- Transport `server_tcp`: Sylius opens the TCP connection to the printer itself and returns `{status: sent}`. Use it only when Sylius can reach the printer (dev, VPN).

See [agent/README.md](agent/README.md) for the agent (build, `agent.json`, running it as a service).

## Installation

Requirements: PHP ^8.2, Sylius ^2.0 (tested with ^2.2).

1. Install the package. While it is not on Packagist, add a repository to the `composer.json` of your Sylius project, for example a path repository:

    ```json
    "repositories": [
        {"type": "path", "url": "../sylius-barcode-print-plugin", "options": {"symlink": true}}
    ]
    ```

    ```bash
    composer require zangra/sylius-barcode-print-plugin:@dev
    ```

2. Register the plugin in `config/bundles.php`:

    ```php
    Zangra\SyliusBarcodePrintPlugin\ZangraSyliusBarcodePrintPlugin::class => ['all' => true],
    ```

3. Import the plugin configuration in `config/packages/_sylius.yaml`:

    ```yaml
    imports:
        - { resource: "@ZangraSyliusBarcodePrintPlugin/config/config.yaml" }
    ```

4. Import the admin routes in `config/routes/admin/barcode_print.yaml` (or any routes file loaded under the admin prefix):

    ```yaml
    zangra_barcode_print_admin:
        resource: "@ZangraSyliusBarcodePrintPlugin/config/routes/admin.yaml"
    ```

5. Set the templates directory in `config/packages/zangra_barcode_print.yaml` (default `%kernel.project_dir%/labels`), and copy `resources/labels/cable-label.zpl` into it:

    ```yaml
    zangra_sylius_barcode_print:
        templates_path: '%kernel.project_dir%/labels'
    ```

6. Run the migrations (create and update the `zangra_barcode_*` tables):

    ```bash
    bin/console doctrine:migrations:migrate
    ```

7. Seed the example `cable` template and the `tsc-atelier` printer (safe to run twice):

    ```bash
    bin/console zangra:barcode-print:install-example
    # options: --printer-host=172.16.0.22 --printer-port=9100 --transport=local_agent|server_tcp
    ```

8. Build and load the admin assets, see [Assets](#assets).

9. For `local_agent` printers, build and install the agent on each PC. See [agent/README.md](agent/README.md).

## HowTo

### Print a label from a product variant

Open a product variant in the admin and click the print button. In the modal pick the label template (when there is more than one), the printer, fill in the variable fields and set the quantity. The product variant page is already wired in `zangra-sylius`; elsewhere, see [Add the print button to a page](#add-the-print-button-to-a-page).

### Print the products of an order

The order show page has a "Print label" button (hook `sylius_admin.order.show.content.header.title_block.actions`). It is only shown when the order has printable items: order items whose variant has a non-empty EAN. Its modal is a pure pick list: one row per printable item with a checkbox, the variant code and a quantity field (the ordered quantity by default), a tri-state select/deselect all checkbox, and the printer and label template selects. The label template variables are not shown as fields.

- One `/render` request is sent per checked row; it stops at the first failure and prefixes the error with the item code.
- `code` is the variant code, the `ean13` variable (the template variable of type `ean13`) is the variant EAN, the quantity is the row quantity.
- Every other template variable (`footer`, `madeIn`, ...) uses the default value configured on the label template.

### Add the print button to a page

```twig
{# the product variant page is already wired in zangra-sylius #}
{{ component('zangra_barcode_print:print_button', {
    defaults: {code: resource.code, ean13: resource.ean.code},
    templateCode: 'cable'
}) }}
```

`defaults` (variable key => value) prefills the form and `templateCode` (optional) limits the choice to one template. In Sylius admin, hook it into a twig hook such as `sylius_admin.product_variant.update.content.header.title_block.actions`.

The order dialog is available anywhere with `order`, or with explicit `items` (`variables` is optional):

```twig
{{ component('zangra_barcode_print:print_button', {order: order}) }}
{{ component('zangra_barcode_print:print_button', {
    items: [{code: 'abc.001', ean: '5415249002848', quantity: 4, variables: {madeIn: 'Belgium'}}]
}) }}
```

### Manage printers and label templates

In the admin, go to Configuration > Label printers and Configuration > Label templates.

A printer and a label template can each be flagged as "default" in their admin forms (visible in the grids). At most one of each is the default: saving a new default clears the flag on the others. The print dialog preselects the default printer and label template when it is enabled, otherwise the first one.

### Set up a printer

- `local_agent`: the browser sends the ZPL to the agent running on the PC of the person printing. Fill in the printer host and port and the agent URL (default `http://127.0.0.1:9101`). Build, configure and install the agent as described in [agent/README.md](agent/README.md).
- `server_tcp`: Sylius connects to the printer itself. Only use it when the Sylius server can reach the printer (dev, VPN).

## Customization

### Label template format

A label template is a ZPL file with tokens, for example `resources/labels/cable-label.zpl`:

```
^FO15,8
^A0N,18,18
^FD{{code}}^FS
...
^PQ{{quantity}},0,1,N
```

- `{{quantity}}` is built in (1 to 999). Every other token needs a variable definition, which is validated when the template is saved.
- `ean13` values must be 13 digits with a valid check digit.
- `^`, `~` and control characters are stripped from text values.
- `icons` accepts `ce` and `weee`. They are placed in slots starting at x=275.
- The template path is relative to the templates directory and cannot leave it.

Tip: paste the rendered ZPL in a ZPL viewer such as [labelixa.com](https://labelixa.com) to preview the layout.

### Configuration

```yaml
# config/packages/zangra_barcode_print.yaml
zangra_sylius_barcode_print:
    templates_path: '%kernel.project_dir%/labels'   # directory with the ZPL template files
    ean_property_path: ean                          # property path of the EAN on the product variant
```

Variants without a value at `ean_property_path` are not printable.

### Adding variable values from the host application

To supply other template variables per order item (for example `madeIn` from a product attribute), implement `PrintableItemVariablesProviderInterface`. Implementations are autoconfigured (tag `zangra_sylius_barcode_print.item_variables_provider`, optional `priority`); nothing in the plugin has to be overridden:

```php
use Sylius\Component\Core\Model\OrderItemInterface;
use Zangra\SyliusBarcodePrintPlugin\Label\PrintableItemVariablesProviderInterface;

final class MadeInProvider implements PrintableItemVariablesProviderInterface
{
    public function provide(OrderItemInterface $item): array
    {
        $country = /* the 'country' attribute of $item->getVariant()->getProduct() */ null;

        return null === $country ? [] : ['madeIn' => $country];
    }
}
```

- Values are `string` or `list<string>` (for `icons` variables); anything else is dropped. The values are sent to `/render` but are never shown as editable fields.
- `code` and `ean13` always come from the order item and cannot be overridden. When a provider returns nothing for an item, the template default stays in effect.
- With several providers the results are merged; for the same key the provider with the highest `priority` wins.
- Providers run once per order item when the page is rendered, so avoid per-item queries.

### Changing the listed rows from the host application

The print dialog depends on `PrintableOrderItemsInterface` (service `zangra_sylius_barcode_print.label.printable_order_items`, also aliased on the interface). To add or remove rows (for example the EANs of the parts of a composed product), decorate the service in the host application:

```yaml
App\Common\Barcode\Label\MyPrintableOrderItems:
    decorates: zangra_sylius_barcode_print.label.printable_order_items
    arguments: ['@.inner']
```

The decorator implements `PrintableOrderItemsInterface` and returns rows shaped `{code, ean, quantity, variables}`.

### Assets

The print modal is rendered by Twig (`templates/admin/print_button.html.twig`), driven by a Stimulus controller (`assets/admin/controllers/print-dialog_controller.js`) and styled by `assets/admin/scss/print-dialog.scss`. The plugin entrypoint `assets/admin/entrypoint.js` starts its own Stimulus application, registers the controller and imports the styles, so the host application only has to build and load it. With the Sylius test application this is `plugin-admin-entry` (already loaded by its admin templates). In your own Sylius admin Webpack Encore config add the entry and load it in the admin layout (needs `@hotwired/stimulus` and the Sass loader):

```js
// assets/admin/entrypoint.js

import '@vendor/zangra/sylius-barcode-print-plugin/assets/admin/entrypoint';
```

or

```js
Encore.addEntry('plugin-admin-entry', path.resolve(__dirname, 'vendor/zangra/sylius-barcode-print-plugin/assets/admin/entrypoint.js'))
```

```twig
{# templates/admin/javascripts.html.twig and templates/admin/stylesheets.html.twig #}
{{ encore_entry_script_tags('plugin-admin-entry', null, 'app.admin') }}
{{ encore_entry_link_tags('plugin-admin-entry', null, 'app.admin') }}
```

Then run `yarn build` and clear the cache.

## Test

### Setup

The tests use the Sylius test application from `sylius/test-application`.

```bash
composer install
```

With Docker instead of a local PHP (needs the `dom`, `xmlwriter`, `intl` and `pdo` extensions):

```bash
make init
```

Functional tests and Behat need a database. Set your credentials in `tests/TestApplication/.env` and `tests/TestApplication/.env.test`, then:

```bash
(cd vendor/sylius/test-application && yarn install && yarn build)
vendor/bin/console assets:install
vendor/bin/console doctrine:database:create
vendor/bin/console doctrine:migrations:migrate -n
```

or run `composer test-app-init`, or `make database-init` with Docker.

### Run the tests

- PHPUnit, unit tests only (renderer, icons, EAN13, transport, validators; no database needed):

    ```bash
    vendor/bin/phpunit --testsuite unit
    ```

- PHPUnit, everything (adds the functional tests for the admin CRUD and the print endpoint):

    ```bash
    vendor/bin/phpunit
    ```

- Behat (non-JS scenarios):

    ```bash
    vendor/bin/behat --strict --tags="~@javascript&&~@mink:chromedriver"
    ```

- Static analysis and coding standard:

    ```bash
    vendor/bin/phpstan analyse -c phpstan.neon
    vendor/bin/ecs check
    ```

- Go agent (Go 1.21 or newer, standard library only):

    ```bash
    cd agent && go vet ./... && go test ./...
    ```

With Docker, prefix commands with `docker compose run --rm php`, for example `docker compose run --rm php vendor/bin/phpunit --testsuite unit`.

### Try it in the test application

```bash
APP_ENV=test vendor/bin/console sylius:fixtures:load -n
APP_ENV=test symfony server:start -d
```

Then open the admin, go to Configuration > Label templates and Label printers.

## License

MIT, see [LICENSE](LICENSE).
