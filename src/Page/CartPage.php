<?php

namespace Atwx\Checkout\Page;

use Page;
use SilverStripe\ORM\DB;

/**
 * The full cart page (quantities, removal, totals, link to the checkout).
 * The drawer shows the same cart; this page is its no-JS and mobile fallback.
 *
 * One CartPage is created on dev/build unless create_default_page is false.
 */
class CartPage extends Page
{
    private static string $table_name = 'Atwx_Checkout_CartPage';

    private static string $singular_name = 'Warenkorb';

    private static string $plural_name = 'Warenkörbe';

    private static string $class_description = 'Warenkorb des Shops';

    private static string $cms_icon_class = 'font-icon-p-cart';

    private static bool $create_default_page = true;

    /** After a no-JS "add to cart", go to the cart page instead of back. */
    private static bool $redirect_after_add = false;

    private static array $defaults = [
        'ShowInMenus' => false,
        'ShowInSearch' => false,
    ];

    /**
     * Link to the next step after the cart (the checkout). Null hides the
     * button; set it with the updateCheckoutLink(&$link) extension hook.
     */
    public function CheckoutLink(): ?string
    {
        $link = null;
        $this->extend('updateCheckoutLink', $link);
        return $link;
    }

    public static function find(): ?self
    {
        return self::get()->first();
    }

    public function requireDefaultRecords()
    {
        parent::requireDefaultRecords();
        if (!static::config()->get('create_default_page') || self::get()->exists()) {
            return;
        }
        $page = self::create();
        $page->Title = _t(self::class . '.DefaultTitle', 'Warenkorb');
        $page->URLSegment = _t(self::class . '.DefaultURLSegment', 'warenkorb');
        $page->write();
        $page->publishSingle();
        DB::alteration_message('Cart page created', 'created');
    }
}
