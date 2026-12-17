<?php

namespace Atwx\Checkout\Page;

use Page;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\HTMLEditor\HTMLEditorField;
use SilverStripe\Forms\TreeDropdownField;
use SilverStripe\ORM\DB;

// Optional CMS integration, see CartPage.php: without silverstripe/cms (and the
// project's Page class) this class is not declared at all.
if (!class_exists(\SilverStripe\CMS\Model\SiteTree::class) || !class_exists(\Page::class)) {
    return;
}

/**
 * The checkout as a CMS page type (only with silverstripe/cms): the checkout
 * form in the site's page layout, with an editable intro, an editable thanks
 * text and the legal pages linked from the terms checkbox. Without it the
 * module serves the checkout at /checkout (CheckoutController).
 *
 * One CheckoutPage is created on dev/build unless create_default_page is false.
 * Do not reference this class unless the CMS is installed (it extends Page);
 * use CheckoutLinks::checkoutPage() instead.
 *
 * @property string $ThanksContent
 * @property int $TermsPageID
 * @property int $WithdrawalPageID
 * @property int $PrivacyPageID
 * @method SiteTree TermsPage()
 * @method SiteTree WithdrawalPage()
 * @method SiteTree PrivacyPage()
 */
class CheckoutPage extends Page
{
    private static string $table_name = 'Atwx_Checkout_CheckoutPage';

    private static string $singular_name = 'Checkout';

    private static string $plural_name = 'Checkouts';

    private static string $class_description = 'Checkout of the shop (order form)';

    private static string $cms_icon_class = 'font-icon-p-cart';

    private static bool $create_default_page = true;

    private static array $db = [
        // Shown on the thanks page above the order summary.
        'ThanksContent' => 'HTMLText',
    ];

    private static array $has_one = [
        'TermsPage' => SiteTree::class,
        'WithdrawalPage' => SiteTree::class,
        'PrivacyPage' => SiteTree::class,
    ];

    private static array $defaults = [
        'ShowInMenus' => false,
        'ShowInSearch' => false,
    ];

    public static function find(): ?self
    {
        return self::get()->first();
    }

    public function getCMSFields()
    {
        $this->beforeUpdateCMSFields(function (FieldList $fields) {
            $fields->addFieldsToTab('Root.Main', [
                TreeDropdownField::create('TermsPageID', _t(self::class . '.TermsPage', 'Page with the terms and conditions'), SiteTree::class),
                TreeDropdownField::create('WithdrawalPageID', _t(self::class . '.WithdrawalPage', 'Page with the withdrawal policy'), SiteTree::class),
                TreeDropdownField::create('PrivacyPageID', _t(self::class . '.PrivacyPage', 'Page with the privacy policy'), SiteTree::class),
            ], 'Content');
            $fields->addFieldToTab(
                'Root.Thanks',
                HTMLEditorField::create('ThanksContent', _t(self::class . '.ThanksContent', 'Text on the thank-you page'))
            );
            $fields->fieldByName('Root.Thanks')?->setTitle(_t(self::class . '.ThanksTab', 'Thank-you page'));
        });
        return parent::getCMSFields();
    }

    public function requireDefaultRecords()
    {
        parent::requireDefaultRecords();
        if (!static::config()->get('create_default_page') || self::get()->exists()) {
            return;
        }
        $page = self::create();
        $page->Title = _t(self::class . '.DefaultTitle', 'Checkout');
        $page->URLSegment = _t(self::class . '.DefaultURLSegment', 'checkout');
        $page->write();
        $page->publishSingle();
        DB::alteration_message('Checkout page created', 'created');
    }
}
