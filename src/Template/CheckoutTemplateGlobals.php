<?php

namespace Atwx\Checkout\Template;

use Atwx\Checkout\Control\CartController;
use Atwx\Checkout\Page\CartPage;
use Atwx\Checkout\Service\CartService;
use SilverStripe\View\TemplateGlobalProvider;

/**
 * Context-free values for templates:
 *   $CheckoutCartEndpoint   base URL of the cart endpoints (for the drawer script)
 *   $CheckoutCartPageLink   link to the cart page
 *   $CheckoutCartCookie     name of the cookie holding the item count
 *   $CheckoutMaxQuantity    upper bound for quantity fields
 */
class CheckoutTemplateGlobals implements TemplateGlobalProvider
{
    public static function get_template_global_variables(): array
    {
        return [
            'CheckoutCartEndpoint' => 'cartEndpoint',
            'CheckoutCartPageLink' => 'cartPageLink',
            'CheckoutCartCookie' => 'cartCookie',
            'CheckoutMaxQuantity' => 'maxQuantity',
        ];
    }

    public static function cartEndpoint(): string
    {
        return CartController::singleton()->Link();
    }

    public static function cartPageLink(): ?string
    {
        return CartPage::find()?->Link();
    }

    public static function cartCookie(): string
    {
        return (string) CartService::config()->get('cookie_name');
    }

    public static function maxQuantity(): int
    {
        return CartService::singleton()->maxQuantity();
    }
}
