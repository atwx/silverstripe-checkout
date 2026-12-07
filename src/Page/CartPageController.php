<?php

namespace Atwx\Checkout\Page;

use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Service\CartService;
use PageController;

/**
 * @property CartPage $dataRecord
 * @method CartPage data()
 */
class CartPageController extends PageController
{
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
        $message = $session->get('Atwx\Checkout.CartMessage');
        if ($message) {
            $session->clear('Atwx\Checkout.CartMessage');
        }
        return $message ?: null;
    }
}
