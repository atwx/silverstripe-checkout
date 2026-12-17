<?php

namespace Atwx\Checkout\Admin;

use Atwx\Checkout\Model\CheckoutSettings;
use Atwx\Checkout\Model\Discount;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\Payment;
use Atwx\Checkout\Model\ShippingRate;
use Atwx\Checkout\Model\ShippingZone;
use Atwx\Checkout\Model\Withdrawal;
use Atwx\Checkout\Service\CustomerService;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Admin\ModelAdmin;
use SilverStripe\Control\Director;
use SilverStripe\ORM\DataObject;
use Throwable;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\FormAction;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\HiddenField;
use SilverStripe\Forms\GridField\GridFieldDetailForm;
use SilverStripe\ORM\DataList;

/**
 * CMS section listing orders and payments, with the shipping rates, discounts
 * and the customer accounts (members of the customer group; put them into
 * groups here for customer group discounts). Carts (orders in status 'cart')
 * are not orders yet and stay out of the list.
 */
class CheckoutAdmin extends ModelAdmin
{
    private static array $managed_models = [
        Order::class,
        Payment::class,
        ShippingRate::class,
        Discount::class,
        Withdrawal::class,
        'customers' => [
            'dataClass' => Member::class,
            // Translated in getManagedModels() (CheckoutAdmin.Customers)
            'title' => 'Customers',
        ],
    ];

    /** Tab "Settings" with the shop settings (CheckoutSettings), as a form. */
    private static bool $show_settings = false;

    private static string $url_segment = 'checkout';

    private static string $menu_title = 'Orders';

    private static string $menu_icon_class = 'font-icon-list';

    /**
     * Absolute link to a record of this section (order, withdrawal, ...), for
     * the notification mails; null for unsaved records or unmanaged classes.
     */
    /** Whoever may open this CMS section manages the shop: orders, payments, customers etc. */
    public static function canManage(?Member $member = null): bool
    {
        return Permission::check('CMS_ACCESS_' . self::class, 'any', $member);
    }

    public static function absoluteEditLink(DataObject $record): ?string
    {
        if (!$record->isInDB()) {
            return null;
        }
        try {
            $link = static::singleton()->getCMSEditLinkForManagedDataObject($record);
        } catch (Throwable) {
            return null;
        }
        return $link ? Director::absoluteURL($link) : null;
    }

    /** The customers tab is not a class of its own: its title is translated here. */
    public function getManagedModels(): array
    {
        $models = parent::getManagedModels();
        if (isset($models['customers'])) {
            $models['customers']['title'] = _t(self::class . '.Customers', 'Customers');
        }
        // With shipping regions the shipping costs are edited per region, the weight steps below each.
        if (ShippingZone::isEnabled()) {
            $replaced = [];
            foreach ($models as $key => $options) {
                if (($options['dataClass'] ?? null) === ShippingRate::class) {
                    $replaced[ShippingZone::class] = [
                        'dataClass' => ShippingZone::class,
                        'title' => _t(self::class . '.ShippingCosts', 'Shipping costs'),
                    ];
                } else {
                    $replaced[$key] = $options;
                }
            }
            $models = $replaced;
        }
        if (static::config()->get('show_settings')) {
            $models['settings'] = [
                'dataClass' => CheckoutSettings::class,
                'title' => _t(self::class . '.Settings', 'Settings'),
            ];
        }
        return $models;
    }

    public function getList(): DataList
    {
        $list = parent::getList();
        if ($this->modelClass === Order::class) {
            $list = $list->exclude('Status', Order::STATUS_CART);
        }
        if ($this->modelTab === 'customers') {
            // Only shop customers, not the editors.
            $list = $list->filter('Groups.ID', CustomerService::singleton()->customerGroup()->ID);
        }
        return $list;
    }

    public function getEditForm($id = null, $fields = null)
    {
        $form = parent::getEditForm($id, $fields);
        if ($this->modelTab === 'settings') {
            return $this->settingsForm($form);
        }
        if ($this->modelTab !== 'customers') {
            return $form;
        }
        $config = $form->Fields()->dataFieldByName($this->sanitiseClassName($this->modelTab))?->getConfig();
        if (!$config) {
            return $form;
        }
        $customerGroup = CustomerService::singleton()->customerGroup();

        $config->getComponentByType(GridFieldDataColumns::class)?->setDisplayFields([
            'FirstName' => _t(self::class . '.FirstName', 'First name'),
            'Surname' => _t(self::class . '.Surname', 'Surname'),
            'Email' => _t(self::class . '.Email', 'Email'),
            'CustomerGroups' => _t(self::class . '.CustomerGroups', 'Customer groups'),
            'Created.Nice' => _t(self::class . '.Registered', 'Registered'),
        ])->setFieldFormatting([
            // Groups besides the customer group, e.g. a discount group.
            'CustomerGroups' => fn ($value, Member $member) => implode(
                ', ',
                $member->DirectGroups()->exclude('ID', $customerGroup->ID)->column('Title')
            ),
        ]);

        // Accounts created here are customers too.
        $config->getComponentByType(GridFieldDetailForm::class)?->setItemEditFormCallback(
            function ($form) use ($customerGroup) {
                $groups = $form->Fields()->dataFieldByName('DirectGroups');
                if ($groups && !$form->getRecord()?->isInDB()) {
                    $groups->setValue([$customerGroup->ID]);
                }
            }
        );

        return $form;
    }

    /**
     * The settings tab as a form instead of a list. Saving goes through
     * LeftAndMain::save(), which writes the record of the tab's class by the submitted ID.
     */
    private function settingsForm(Form $form): Form
    {
        $settings = CheckoutSettings::current();
        if (!$settings->canView()) {
            $form->setFields(FieldList::create());
            $form->setActions(FieldList::create());
            return $form;
        }
        $fields = $settings->getSettingsFields();
        $fields->push(HiddenField::create('ID'));
        $form->setFields($fields);

        $actions = FieldList::create();
        if ($settings->canEdit()) {
            $actions->push(
                FormAction::create('save', _t(self::class . '.Save', 'Save'))
                    ->addExtraClass('btn btn-primary')
                    ->setIcon('save')
            );
        } else {
            $form->makeReadonly();
        }
        $form->setActions($actions);
        $form->loadDataFrom($settings);
        return $form;
    }
}
