<?php

namespace Atwx\Checkout\Extension;

use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Service\CartService;
use Atwx\Checkout\Service\CheckoutLinks;
use SilverStripe\Core\Extension;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\Model\ArrayData;

/**
 * Cart helpers on every page controller.
 *
 *   $CartLink                 cart icon with item count for the navigation
 *   $CartDrawer               cart drawer, opened by $CartLink (content loaded by
 *                             script, so the page itself stays cacheable)
 *   $CartDrawer('floating')   the same plus a floating button at the right edge
 *   $AccountLink              "Anmelden" / "Mein Konto" (depends on the session)
 *   $WithdrawalButton         "Vertrag widerrufen", the withdrawal function (e.g. footer)
 *   $WithdrawalFormLink       its URL
 *   $CurrentCart       the visitor's cart or null (makes the page session-dependent)
 */
class CheckoutControllerExtension extends Extension
{
    public function CartDrawer(string $variant = ''): DBHTMLText
    {
        return ArrayData::create(['Floating' => $variant === 'floating'])
            ->renderWith('Atwx/Checkout/Includes/CartDrawer');
    }

    public function CartLink(): DBHTMLText
    {
        return ArrayData::create([])->renderWith('Atwx/Checkout/Includes/CartLink');
    }

    public function AccountLink(): DBHTMLText
    {
        return ArrayData::create([])->renderWith('Atwx/Checkout/Includes/AccountLink');
    }

    public function WithdrawalButton(): DBHTMLText
    {
        return ArrayData::create(['Link' => $this->WithdrawalFormLink()])
            ->renderWith('Atwx/Checkout/Includes/WithdrawalButton');
    }

    public function WithdrawalFormLink(): ?string
    {
        return CheckoutLinks::singleton()->withdrawalFormLink();
    }

    public function CurrentCart(): ?Order
    {
        return CartService::singleton()->current();
    }
}
