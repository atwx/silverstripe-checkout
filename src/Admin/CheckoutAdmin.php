<?php

namespace Atwx\Checkout\Admin;

use Atwx\Checkout\Model\Discount;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\Payment;
use Atwx\Checkout\Model\ShippingRate;
use SilverStripe\Admin\ModelAdmin;
use SilverStripe\ORM\DataList;

/**
 * CMS section listing orders and payments, with the shipping rates and discounts. Carts (orders in status 'cart')
 * are not orders yet and stay out of the list.
 */
class CheckoutAdmin extends ModelAdmin
{
    private static array $managed_models = [
        Order::class,
        Payment::class,
        ShippingRate::class,
        Discount::class,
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
        return $list;
    }
}
