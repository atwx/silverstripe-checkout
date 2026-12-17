<?php

namespace Atwx\Checkout\Service;

use Atwx\Checkout\Control\AccountController;
use Atwx\Checkout\Control\CartController;
use Atwx\Checkout\Control\CheckoutController;
use Atwx\Checkout\Control\WithdrawalController;
use Atwx\Checkout\Page\AccountPage;
use Atwx\Checkout\Page\CartPage;
use Atwx\Checkout\Page\CheckoutPage;
use Atwx\Checkout\Page\ShippingCostsPage;
use Atwx\Checkout\Page\WithdrawalFormPage;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Extensible;
use SilverStripe\Core\Injector\Injectable;

/**
 * Where things live. The single place that knows whether the CMS (and with it
 * the CartPage / CheckoutPage page types) is installed:
 *
 * - cartLink(): the CartPage, otherwise the module's cart page /checkout/cart
 * - checkoutLink(): the CheckoutPage, otherwise the module's checkout /checkout
 * - accountLink(): the AccountPage, otherwise the module's account /checkout/account
 *   (null switches the customer account off)
 * - withdrawalFormLink(): the withdrawal function ("Vertrag widerrufen"), the
 *   WithdrawalFormPage, otherwise /checkout/withdraw
 * - termsLink(), withdrawalLink(), privacyLink(): legal pages linked from the
 *   checkout; the CheckoutPage's page selections, otherwise terms_url /
 *   withdrawal_url / privacy_url
 *
 * Projects change any of them with an extension:
 *   public function updateCartLink(?string &$link): void
 *   public function updateCheckoutLink(?string &$link): void   (null hides "Zur Kasse")
 *   public function updateAccountLink(?string &$link): void
 *   public function updateWithdrawalFormLink(?string &$link): void
 *   public function updateTermsLink(?string &$link): void
 *   public function updateWithdrawalLink(?string &$link): void
 *   public function updatePrivacyLink(?string &$link): void
 *   public function updateShippingCostsLink(?string &$link): void
 */
class CheckoutLinks
{
    use Injectable;
    use Configurable;
    use Extensible;

    private static string $terms_url = '';

    private static string $withdrawal_url = '';

    private static string $privacy_url = '';

    public function cartLink(): string
    {
        $link = $this->cartPage()?->Link() ?: CartController::singleton()->Link();
        $this->extend('updateCartLink', $link);
        return $link;
    }

    public function checkoutLink(): ?string
    {
        $link = $this->checkoutPage()?->Link() ?: CheckoutController::singleton()->Link();
        $this->extend('updateCheckoutLink', $link);
        return $link;
    }

    public function accountLink(): ?string
    {
        $link = $this->accountPage()?->Link() ?: AccountController::singleton()->Link();
        $this->extend('updateAccountLink', $link);
        return $link;
    }

    /** The withdrawal function; ?order=<number> prefills the order. */
    public function withdrawalFormLink(?string $orderNumber = null): ?string
    {
        $link = $this->withdrawalFormPage()?->Link() ?: WithdrawalController::singleton()->Link();
        $this->extend('updateWithdrawalFormLink', $link);
        return $link && $orderNumber ? $link . (str_contains($link, '?') ? '&' : '?') . 'order=' . urlencode($orderNumber) : $link;
    }

    public function termsLink(): ?string
    {
        $page = $this->checkoutPage()?->TermsPage();
        $link = $page && $page->exists() ? $page->Link() : (static::config()->get('terms_url') ?: null);
        $this->extend('updateTermsLink', $link);
        return $link;
    }

    public function withdrawalLink(): ?string
    {
        $page = $this->checkoutPage()?->WithdrawalPage();
        $link = $page && $page->exists() ? $page->Link() : (static::config()->get('withdrawal_url') ?: null);
        $this->extend('updateWithdrawalLink', $link);
        return $link;
    }

    public function privacyLink(): ?string
    {
        $page = $this->checkoutPage()?->PrivacyPage();
        $link = $page && $page->exists() ? $page->Link() : (static::config()->get('privacy_url') ?: null);
        $this->extend('updatePrivacyLink', $link);
        return $link;
    }

    /** The shipping costs page (ShippingCostsPage), or null. */
    public function shippingCostsLink(): ?string
    {
        $page = class_exists(ShippingCostsPage::class) ? ShippingCostsPage::get()->first() : null;
        $link = $page && $page->exists() ? $page->Link() : null;
        $this->extend('updateShippingCostsLink', $link);
        return $link;
    }

    /**
     * The CartPage, or null without the CMS (the page classes are only declared
     * when silverstripe/cms is installed, see CartPage.php).
     */
    public function cartPage(): ?CartPage
    {
        return class_exists(CartPage::class) ? CartPage::get()->first() : null;
    }

    public function accountPage(): ?AccountPage
    {
        return class_exists(AccountPage::class) ? AccountPage::get()->first() : null;
    }

    public function withdrawalFormPage(): ?WithdrawalFormPage
    {
        return class_exists(WithdrawalFormPage::class) ? WithdrawalFormPage::get()->first() : null;
    }

    public function checkoutPage(): ?CheckoutPage
    {
        return class_exists(CheckoutPage::class) ? CheckoutPage::get()->first() : null;
    }
}
