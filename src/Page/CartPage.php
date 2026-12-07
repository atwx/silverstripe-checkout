<?php

namespace Atwx\Checkout\Page;

use Page;
use SilverStripe\ORM\DB;

// Optional CMS integration: without silverstripe/cms (and the project's Page
// class) this class is not declared at all, so the config system, which loads
// every class in the manifest, does not fail on the missing parent.
if (!class_exists(\SilverStripe\CMS\Model\SiteTree::class) || !class_exists(\Page::class)) {
    return;
}

/**
 * The cart page as a CMS page type (only with silverstripe/cms): the full cart
 * in the site's page layout, with an editable intro. Without it the module
 * serves the same cart at /checkout/cart (CartController).
 *
 * One CartPage is created on dev/build unless create_default_page is false.
 * Do not reference this class unless the CMS is installed (it extends Page);
 * use CheckoutLinks::cartPage() instead.
 */
class CartPage extends Page
{
    private static string $table_name = 'Atwx_Checkout_CartPage';

    private static string $singular_name = 'Warenkorb';

    private static string $plural_name = 'Warenkörbe';

    private static string $class_description = 'Warenkorb des Shops';

    private static string $cms_icon_class = 'font-icon-p-cart';

    private static bool $create_default_page = true;

    private static array $defaults = [
        'ShowInMenus' => false,
        'ShowInSearch' => false,
    ];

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
