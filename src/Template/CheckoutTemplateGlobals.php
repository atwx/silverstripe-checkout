<?php

namespace Atwx\Checkout\Template;

use Atwx\Checkout\Control\CartController;
use Atwx\Checkout\Model\CheckoutSettings;
use Atwx\Checkout\Service\CartService;
use Atwx\Checkout\Service\CheckoutLinks;
use SilverStripe\ORM\FieldType\DBText;
use SilverStripe\View\TemplateGlobalProvider;

/**
 * Context-free values for templates:
 *   $CheckoutCartEndpoint   base URL of the cart endpoints (for the drawer script)
 *   $CheckoutCartPageLink   link to the cart page (CartPage or /checkout/cart)
 *   $CheckoutLink           link to the checkout (next step after the cart), or null
 *   $CheckoutTermsLink      terms and conditions page, or null
 *   $CheckoutWithdrawalLink cancellation policy page, or null
 *   $CheckoutPrivacyLink    privacy policy page, or null
 *   $CheckoutCartCookie     name of the cookie holding the item count
 *   $CheckoutMaxQuantity    upper bound for quantity fields
 *   $CheckoutShippingNotice notice of a shipping pause (CheckoutSettings), or null
 *   $CheckoutShippingCostsLink the shipping costs page (ShippingCostsPage), or null
 */
class CheckoutTemplateGlobals implements TemplateGlobalProvider
{
    public static function get_template_global_variables(): array
    {
        return [
            'CheckoutCartEndpoint' => 'cartEndpoint',
            'CheckoutCartPageLink' => 'cartPageLink',
            'CheckoutLink' => 'checkoutLink',
            'CheckoutTermsLink' => 'termsLink',
            'CheckoutWithdrawalLink' => 'withdrawalLink',
            'CheckoutPrivacyLink' => 'privacyLink',
            'CheckoutCartCookie' => 'cartCookie',
            'CheckoutMaxQuantity' => 'maxQuantity',
            'CheckoutDiscountCodes' => 'discountCodes',
            'CheckoutAccountLink' => 'accountLink',
            'CheckoutShippingNotice' => 'shippingNotice',
            'CheckoutShippingCostsLink' => 'shippingCostsLink',
        ];
    }

    public static function cartEndpoint(): string
    {
        return CartController::singleton()->Link();
    }

    public static function cartPageLink(): string
    {
        return CheckoutLinks::singleton()->cartLink();
    }

    public static function checkoutLink(): ?string
    {
        return CheckoutLinks::singleton()->checkoutLink();
    }

    public static function termsLink(): ?string
    {
        return CheckoutLinks::singleton()->termsLink();
    }

    public static function withdrawalLink(): ?string
    {
        return CheckoutLinks::singleton()->withdrawalLink();
    }

    public static function privacyLink(): ?string
    {
        return CheckoutLinks::singleton()->privacyLink();
    }

    public static function cartCookie(): string
    {
        return (string) CartService::config()->get('cookie_name');
    }

    public static function maxQuantity(): int
    {
        return CartService::singleton()->maxQuantity();
    }

    public static function shippingNotice(): ?DBText
    {
        return CheckoutSettings::current()->ShippingNotice();
    }

    public static function shippingCostsLink(): ?string
    {
        return CheckoutLinks::singleton()->shippingCostsLink();
    }

    public static function accountLink(): ?string
    {
        return CheckoutLinks::singleton()->accountLink();
    }

    /** Whether to show the discount code field (any active codes exist). */
    public static function discountCodes(): bool
    {
        return CartService::singleton()->discountCodesAvailable();
    }
}
