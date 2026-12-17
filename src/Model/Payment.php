<?php

namespace Atwx\Checkout\Model;

use Atwx\Checkout\Admin\CheckoutAdmin;
use Atwx\Checkout\Payment\GatewayRegistry;
use Atwx\Checkout\Payment\PaymentStatus;
use Atwx\Checkout\Service\OrderService;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\ORM\DataObject;
use Throwable;

/**
 * A single payment transaction. An Order can have several Payments
 * (failed attempts plus the successful one).
 *
 * @property string $GatewayCode
 * @property string $GatewayPaymentID
 * @property string $Status
 * @property float  $Amount
 * @property string $Currency
 * @property string $RawResponse
 * @method Order Order()
 */
class Payment extends DataObject
{
    private static string $table_name = 'Atwx_Checkout_Payment';

    private static array $db = [
        'GatewayCode' => 'Varchar(32)',
        'GatewayPaymentID' => 'Varchar(128)',
        'Status' => "Enum('pending,open,authorized,paid,failed,cancelled,refunded','pending')",
        // Provider checkout page, so an open payment can be resumed.
        'CheckoutUrl' => 'Varchar(1000)',
        'Amount' => 'Currency',
        'Currency' => 'Varchar(3)',
        'RawResponse' => 'Text',
        'InitiatedAt' => 'Datetime',
        'CompletedAt' => 'Datetime',
    ];

    private static array $has_one = [
        'Order' => Order::class,
    ];

    private static string $default_sort = 'Created DESC';

    // Labels from fieldLabels(), translatable (lang/).
    private static array $summary_fields = [
        'Created',
        'GatewayLabel',
        'GatewayPaymentID',
        'StatusLabel',
        'AmountFormatted',
    ];

    private static array $searchable_fields = [
        'GatewayPaymentID',
        'Status',
    ];

    private static array $indexes = [
        'GatewayPaymentID' => true,
    ];

    public function fieldLabels($includerelations = true)
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Created'] = _t(self::class . '.Created', 'Date');
        $labels['GatewayLabel'] = $labels['GatewayCode'];
        $labels['StatusLabel'] = $labels['Status'];
        $labels['AmountFormatted'] = $labels['Amount'];
        return $labels;
    }

    public function searchableFields()
    {
        $fields = parent::searchableFields();
        if (isset($fields['Status'])) {
            $fields['Status']['field'] = DropdownField::create('Status', $this->fieldLabel('Status'), PaymentStatus::labels())
                ->setEmptyString(_t(Order::class . '.Any', 'Any'));
        }
        return $fields;
    }

    public function getCMSFields(): FieldList
    {
        $this->beforeUpdateCMSFields(function (FieldList $fields) {
            $fields->replaceField('GatewayCode', ReadonlyField::create('GatewayLabel', $this->fieldLabel('GatewayCode'), $this->getGatewayLabel()));
            $fields->replaceField('Status', ReadonlyField::create('StatusLabel', $this->fieldLabel('Status'), $this->getStatusLabel()));
        });
        return parent::getCMSFields();
    }

    public function getStatusLabel(): string
    {
        return PaymentStatus::tryFrom((string) $this->Status)?->label() ?? (string) $this->Status;
    }

    /** Name of the payment method instead of its code, e.g. "Kauf auf Rechnung". */
    public function getGatewayLabel(): string
    {
        $code = (string) $this->GatewayCode;
        if ($code === '') {
            return '';
        }
        try {
            return GatewayRegistry::get($code)->getLabel();
        } catch (Throwable) {
            return $code;
        }
    }

    public function AmountFormatted(): string
    {
        return OrderService::formatAmount((float) $this->Amount, $this->Currency ?: null);
    }

    /** Short human-readable description handed to the provider. */
    public function getPaymentDescription(): string
    {
        $order = $this->Order();
        if ($order && $order->exists()) {
            return $order->OrderNumber ?: ('Order #' . $order->ID);
        }
        return 'Payment #' . $this->ID;
    }

    /** Shop staff (access to CheckoutAdmin) see and edit it; adding and deleting stays with admins. */
    public function canView($member = null)
    {
        return CheckoutAdmin::canManage($member) || parent::canView($member);
    }

    public function canEdit($member = null)
    {
        return CheckoutAdmin::canManage($member) || parent::canEdit($member);
    }
}
