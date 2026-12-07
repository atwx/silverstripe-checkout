<?php

namespace Atwx\Checkout\Control;

use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Service\CartService;
use Atwx\Checkout\Service\CheckoutLinks;

/**
 * Everything a controller needs to show the cart page. Mix it into any
 * controller whose template includes Atwx/Checkout/Includes/CartPageContent:
 * the module's CartController (standalone page at /checkout/cart), the
 * CartPage page type in CMS projects, or a controller of your own.
 */
trait CartPageControllerTrait
{
    /** The visitor's cart, refreshed against the live purchasables. */
    public function Cart(): ?Order
    {
        $cart = CartService::singleton()->current();
        if ($cart) {
            CartService::singleton()->recalculate($cart);
        }
        return $cart;
    }

    /** One-off message from a failed no-JS cart action. */
    public function CartMessage(): ?string
    {
        $session = $this->getRequest()->getSession();
        $message = $session->get(CartController::MESSAGE_SESSION_KEY);
        if ($message) {
            $session->clear(CartController::MESSAGE_SESSION_KEY);
        }
        return $message ?: null;
    }

    public function CheckoutLink(): ?string
    {
        return CheckoutLinks::singleton()->checkoutLink();
    }
}
