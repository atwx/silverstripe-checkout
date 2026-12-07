<?php

namespace Atwx\Checkout\Service;

use Atwx\Checkout\Control\CartController;
use Atwx\Checkout\Page\CartPage;
use SilverStripe\Core\Extensible;
use SilverStripe\Core\Injector\Injectable;

/**
 * Where the cart and the next step live. The single place that knows whether
 * the CMS (and with it the CartPage page type) is installed:
 *
 * - cartLink(): the CartPage if the CMS is installed and one exists,
 *   otherwise the module's own cart page at /checkout/cart.
 * - checkoutLink(): the next step after the cart; null hides the button.
 *
 * Projects change either with an extension:
 *   public function updateCartLink(?string &$link): void
 *   public function updateCheckoutLink(?string &$link): void
 */
class CheckoutLinks
{
    use Injectable;
    use Extensible;

    public function cartLink(): string
    {
        $link = $this->cartPage()?->Link() ?: CartController::singleton()->Link();
        $this->extend('updateCartLink', $link);
        return $link;
    }

    public function checkoutLink(): ?string
    {
        $link = null;
        $this->extend('updateCheckoutLink', $link);
        return $link;
    }

    /**
     * The CartPage, or null without the CMS (the class is only declared when
     * silverstripe/cms is installed, see CartPage.php).
     */
    public function cartPage(): ?CartPage
    {
        if (!class_exists(CartPage::class)) {
            return null;
        }
        return CartPage::get()->first();
    }
}
