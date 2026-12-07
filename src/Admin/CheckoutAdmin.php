<?php

namespace Atwx\Checkout\Admin;

use Atwx\Checkout\Model\Discount;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\Payment;
use Atwx\Checkout\Model\ShippingRate;
use Atwx\Checkout\Service\CustomerService;
use SilverStripe\Security\Member;
use SilverStripe\Admin\ModelAdmin;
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
        'customers' => [
            'dataClass' => Member::class,
            'title' => 'Kunden',
        ],
    ];

    private static string $url_segment = 'checkout';

    private static string $menu_title = 'Bestellungen';

    private static string $menu_icon_class = 'font-icon-list';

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
}
