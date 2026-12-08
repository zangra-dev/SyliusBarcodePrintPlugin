<?php

declare(strict_types=1);

namespace Zangra\SyliusBarcodePrintPlugin\Label;

use Sylius\Component\Core\Model\OrderInterface;

/**
 * Provides the printable rows of the batch print dialog for an order. Decorate the
 * `zangra_sylius_barcode_print.label.printable_order_items` service to change which rows are listed.
 */
interface PrintableOrderItemsInterface
{
    /** @return list<array{code: string, ean: string, quantity: int, variables: array<string, string|list<string>>}> */
    public function forOrder(OrderInterface $order): array;
}
