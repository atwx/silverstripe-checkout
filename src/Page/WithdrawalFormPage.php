<?php

namespace Atwx\Checkout\Page;

use Page;
use SilverStripe\ORM\DB;

// Optional CMS integration, see CartPage.php.
if (!class_exists(\SilverStripe\CMS\Model\SiteTree::class) || !class_exists(\Page::class)) {
    return;
}

/**
 * The withdrawal function ("Vertrag widerrufen") as a CMS page type (only with
 * silverstripe/cms); the Content is shown above the form. Without it the module
 * serves it at /checkout/withdraw (WithdrawalController). Not to be confused
 * with the withdrawal policy (CheckoutPage.WithdrawalPage), an ordinary page.
 *
 * One WithdrawalFormPage is created on dev/build unless create_default_page is
 * false. Link it prominently (e.g. in the footer): it must be easy to find
 * during the whole withdrawal period.
 */
class WithdrawalFormPage extends Page
{
    private static string $table_name = 'Atwx_Checkout_WithdrawalFormPage';

    private static string $singular_name = 'Withdrawal form';

    private static string $plural_name = 'Withdrawal forms';

    private static string $class_description = 'Withdrawal function of the shop ("Withdraw from contract")';

    private static string $cms_icon_class = 'font-icon-back-in-time';

    private static bool $create_default_page = true;

    private static array $defaults = [
        'ShowInMenus' => false,
    ];

    public function requireDefaultRecords()
    {
        parent::requireDefaultRecords();
        if (!static::config()->get('create_default_page') || self::get()->exists()) {
            return;
        }
        $page = self::create();
        $page->Title = _t(self::class . '.DefaultTitle', 'Withdraw from contract');
        $page->URLSegment = _t(self::class . '.DefaultURLSegment', 'withdraw-from-contract');
        $page->write();
        $page->publishSingle();
        DB::alteration_message('Withdrawal form page created', 'created');
    }
}
