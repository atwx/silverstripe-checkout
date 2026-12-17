<?php

namespace Atwx\Checkout\Page;

use Page;
use SilverStripe\ORM\DB;

// Optional CMS integration, see CartPage.php.
if (!class_exists(\SilverStripe\CMS\Model\SiteTree::class) || !class_exists(\Page::class)) {
    return;
}

/**
 * The customer account as a CMS page type (only with silverstripe/cms); the
 * Content is shown above the login. Without it the module serves the account at
 * /checkout/account (AccountController). One AccountPage is created on
 * dev/build unless create_default_page is false.
 */
class AccountPage extends Page
{
    private static string $table_name = 'Atwx_Checkout_AccountPage';

    private static string $singular_name = 'Customer account';

    private static string $plural_name = 'Customer accounts';

    private static string $class_description = 'Login and customer account of the shop';

    private static string $cms_icon_class = 'font-icon-torso';

    private static bool $create_default_page = true;

    private static array $defaults = [
        'ShowInMenus' => false,
        'ShowInSearch' => false,
    ];

    public function requireDefaultRecords()
    {
        parent::requireDefaultRecords();
        if (!static::config()->get('create_default_page') || self::get()->exists()) {
            return;
        }
        $page = self::create();
        $page->Title = _t(self::class . '.DefaultTitle', 'Customer account');
        $page->URLSegment = _t(self::class . '.DefaultURLSegment', 'account');
        $page->write();
        $page->publishSingle();
        DB::alteration_message('Account page created', 'created');
    }
}
