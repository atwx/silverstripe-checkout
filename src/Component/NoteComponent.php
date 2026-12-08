<?php

namespace Atwx\Checkout\Component;

use Atwx\Checkout\Model\Order;
use SilverStripe\Forms\TextareaField;

/** Free-text note on the order. */
class NoteComponent extends CheckoutComponent
{
    protected function getFields(CheckoutContext $context): array
    {
        return [TextareaField::create('Note', _t(self::class . '.Note', 'Anmerkungen zur Bestellung (optional)'))->setRows(3)];
    }

    protected function applyData(Order $cart, array $data, CheckoutContext $context): void
    {
        $cart->CustomerNote = self::value($data, 'Note');
    }
}
