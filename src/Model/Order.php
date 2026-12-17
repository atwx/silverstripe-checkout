<?php

namespace Atwx\Checkout\Model;

use Atwx\Checkout\Admin\CheckoutAdmin;
use Atwx\Checkout\Service\OrderService;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\DataList;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/**
 * What was bought, by whom, at what price, in which state.
 * An Order has many Payments because retries are first-class.
 *
 * A cart is an Order in Status 'cart': items are added to it, their prices
 * follow the purchasables until the cart is placed (OrderService::placeCart),
 * which freezes the snapshots, assigns the order number and moves it to 'pending'.
 *
 * Two independent states:
 * - Status: the lifecycle owned by the module (cart → pending → completed /
 *   cancelled / refunded). Payment reconciliation and the onOrderCompleted hook
 *   depend on it, so it is not editable in the CMS.
 * - ProcessingStatus: the fulfilment state for the shop staff (e.g. new,
 *   processing, shipped). The list is configurable per project, see
 *   getProcessingStatuses(). It is set to default_processing_status when the
 *   order completes.
 *
 * @property string $OrderNumber
 * @property string $CustomerEmail
 * @property string $CustomerName
 * @property string $Status
 * @property string $ProcessingStatus
 * @property float  $TotalAmount
 * @property string $Currency
 * @property string $AccessToken
 * @property string $CustomerPhone
 * @property string $CustomerNote
 * @property int    $MemberID
 * @property int    $BillingAddressID
 * @property int    $ShippingAddressID
 * @method Member Member()
 * @method Address BillingAddress()
 * @method Address ShippingAddress()
 * @property string $DiscountCode
 * @property string $DeliveryCountry
 * @method \SilverStripe\ORM\HasManyList<OrderItem> Items()
 * @method \SilverStripe\ORM\HasManyList<OrderAdjustment> Adjustments()
 * @method \SilverStripe\ORM\HasManyList<Payment> Payments()
 * @method \SilverStripe\ORM\HasManyList<Withdrawal> Withdrawals()
 */
class Order extends DataObject
{
    public const STATUS_CART = 'cart';

    private static string $table_name = 'Atwx_Checkout_Order';

    private static array $db = [
        'OrderNumber' => 'Varchar(32)',
        'CustomerEmail' => 'Varchar(255)',
        'CustomerName' => 'Varchar(255)',
        'CustomerPhone' => 'Varchar(64)',
        'CustomerNote' => 'Text',
        'Status' => "Enum('cart,pending,completed,cancelled,refunded','pending')",
        'ProcessingStatus' => 'Varchar(64)',
        'TotalAmount' => 'Currency',
        'Currency' => 'Varchar(3)',
        'PlacedAt' => 'Datetime',
        'CompletedAt' => 'Datetime',
        // Optional app-supplied return targets; the checkout return handler
        // redirects here instead of the module's own thanks/cancelled templates.
        'SuccessUrl' => 'Varchar(255)',
        'CancelUrl' => 'Varchar(255)',
        // Unguessable key for customer-facing URLs (return, thanks, cancelled),
        // so orders cannot be enumerated via their sequential ID.
        'AccessToken' => 'Varchar(64)',
        // Discount code entered in the cart, see DiscountCalculator.
        'DiscountCode' => 'Varchar(64)',
        // Country the cart is shipped to, with shipping regions (ShippingZone): chosen
        // at the checkout, see getDeliveryCountryCode().
        'DeliveryCountry' => 'Varchar(2)',
    ];

    private static array $indexes = [
        'AccessToken' => ['type' => 'unique', 'columns' => ['AccessToken']],
        'Status' => true,
        'ProcessingStatus' => true,
    ];

    private static array $has_one = [
        'Member' => Member::class,
        // Copies taken at checkout; ShippingAddress is empty when it equals the billing address.
        'BillingAddress' => Address::class,
        'ShippingAddress' => Address::class,
    ];

    private static array $has_many = [
        'Items' => OrderItem::class,
        'Adjustments' => OrderAdjustment::class,
        'Payments' => Payment::class,
        'Withdrawals' => Withdrawal::class,
    ];

    private static array $cascade_deletes = [
        'Items',
        'Adjustments',
        'BillingAddress',
        'ShippingAddress',
    ];

    private static string $default_sort = 'Created DESC';

    // Labels from fieldLabels(), translatable (lang/).
    private static array $summary_fields = [
        'OrderNumber',
        'PlacedAt',
        'CustomerName',
        'CustomerEmail',
        'StatusLabel',
        'ProcessingStatusLabel',
        // Formatted for the locale; DBCurrency's Nice() is always "$1,000.00".
        'TotalFormatted',
    ];

    /**
     * Shops without online payment (e.g. only on account): the payment driven
     * status, the completion date and the payments are left out of the CMS,
     * staff go by the processing status.
     */
    private static bool $hide_payments = false;

    /** Lifecycle states, see getStatuses(). */
    public const STATUSES = [
        'cart' => 'Cart',
        'pending' => 'Pending',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'refunded' => 'Refunded',
    ];

    private static array $searchable_fields = [
        'OrderNumber',
        'CustomerEmail',
        'Status',
        'ProcessingStatus',
    ];

    /**
     * Fulfilment states as key => label. Replace the whole list in your project:
     *
     *   Atwx\Checkout\Model\Order:
     *     processing_statuses:
     *       new: 'Neu'
     *       processing: 'In Bearbeitung'
     *       shipped: 'Versandt'
     *
     * Empty means the module default (see DEFAULT_PROCESSING_STATUSES). Config
     * arrays merge, so a project list is added to — not replacing — a non-empty
     * module list; that is why the default lives in code.
     */
    private static array $processing_statuses = [];

    /** Key the processing status is set to when an order completes. */
    private static string $default_processing_status = 'new';

    public const DEFAULT_PROCESSING_STATUSES = [
        'new' => 'New',
        'processing' => 'Processing',
        'shipped' => 'Shipped',
        'cancelled' => 'Cancelled',
    ];

    /** Processing status before the current write, for onProcessingStatusChange. */
    private ?string $processingStatusBeforeWrite = null;

    private bool $processingStatusChanged = false;

    /**
     * @return array<string, string> key => (translated) label
     */
    public static function getProcessingStatuses(): array
    {
        $statuses = static::config()->get('processing_statuses') ?: self::DEFAULT_PROCESSING_STATUSES;
        $result = [];
        foreach ($statuses as $key => $label) {
            $result[$key] = _t(self::class . '.ProcessingStatus_' . $key, (string) $label);
        }
        return $result;
    }

    /**
     * @return array<string, string> lifecycle status => translated label
     */
    public static function getStatuses(): array
    {
        $result = [];
        foreach (self::STATUSES as $key => $label) {
            $result[$key] = _t(self::class . '.Status_' . $key, $label);
        }
        return $result;
    }

    public function getStatusLabel(): string
    {
        return static::getStatuses()[$this->Status] ?? (string) $this->Status;
    }

    public static function paymentsHidden(): bool
    {
        return (bool) static::config()->get('hide_payments');
    }

    public function fieldLabels($includerelations = true)
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['StatusLabel'] = $labels['Status'] ?? _t(self::class . '.db_Status', 'Status');
        $labels['ProcessingStatusLabel'] = _t(self::class . '.ProcessingStatusLabel', 'Processing');
        $labels['TotalFormatted'] = _t(self::class . '.TotalFormatted', 'Total');
        return $labels;
    }

    public function summaryFields()
    {
        $fields = parent::summaryFields();
        if (static::paymentsHidden()) {
            unset($fields['StatusLabel']);
        }
        return $fields;
    }

    public function searchableFields()
    {
        $fields = parent::searchableFields();
        $any = _t(self::class . '.Any', 'Any');
        if (static::paymentsHidden()) {
            unset($fields['Status']);
        } elseif (isset($fields['Status'])) {
            $fields['Status']['field'] = DropdownField::create('Status', $this->fieldLabel('Status'), static::getStatuses())
                ->setEmptyString($any);
        }
        if (isset($fields['ProcessingStatus'])) {
            $fields['ProcessingStatus']['field'] = DropdownField::create(
                'ProcessingStatus',
                $this->fieldLabel('ProcessingStatus'),
                static::getProcessingStatuses()
            )->setEmptyString($any);
        }
        return $fields;
    }

    public function getProcessingStatusLabel(): string
    {
        $statuses = static::getProcessingStatuses();
        return $statuses[$this->ProcessingStatus] ?? (string) $this->ProcessingStatus;
    }

    public function getCMSFields(): FieldList
    {
        // Before the extensions' updateCMSFields, so projects can change the result.
        $this->beforeUpdateCMSFields(function (FieldList $fields) {
            // The lifecycle status is driven by payments; staff only change the processing status.
            $fields->makeFieldReadonly(['OrderNumber', 'AccessToken', 'PlacedAt', 'CompletedAt', 'TotalAmount']);
            $fields->removeByName(['BillingAddressID', 'ShippingAddressID', 'SuccessUrl', 'CancelUrl']);
            $fields->makeFieldReadonly(['DiscountCode']);
            // Adjustments are computed; staff see them, but do not edit them.
            if ($grid = $fields->dataFieldByName('Adjustments')) {
                $grid->setConfig(\SilverStripe\Forms\GridField\GridFieldConfig_RecordViewer::create());
            }
            $fields->addFieldToTab('Root.Main', LiteralField::create(
                'Addresses',
                $this->renderWith('Atwx/Checkout/Includes/OrderAddressesCMS')
            ), 'Status');
            // For information: the country decides the shipping costs (ShippingZone).
            if (ShippingZone::isEnabled()) {
                $fields->replaceField('DeliveryCountry', ReadonlyField::create(
                    'DeliveryCountryName',
                    $this->fieldLabel('DeliveryCountry'),
                    $this->getDeliveryCountryName()
                ));
            } else {
                $fields->removeByName('DeliveryCountry');
            }
            if (static::paymentsHidden()) {
                $fields->removeByName(['Status', 'CompletedAt', 'Payments']);
            } else {
                $fields->replaceField('Status', ReadonlyField::create('StatusLabel', $this->fieldLabel('Status'), $this->getStatusLabel()));
            }
            $fields->replaceField(
                'ProcessingStatus',
                DropdownField::create('ProcessingStatus', $this->fieldLabel('ProcessingStatus'), static::getProcessingStatuses())
                    ->setHasEmptyDefault(true)
            );
        });
        return parent::getCMSFields();
    }

    /** Link to the order in the CMS (Bestellungen), absolute, e.g. for the notification mail. */
    public function AbsoluteCMSEditLink(): ?string
    {
        return CheckoutAdmin::absoluteEditLink($this);
    }

    protected function onBeforeWrite()
    {
        parent::onBeforeWrite();
        if (!$this->AccessToken) {
            $this->AccessToken = bin2hex(random_bytes(20));
        }
        // Only transitions between two set states count: the initial assignment
        // happens in markAsCompleted() and is announced by onOrderCompleted.
        $this->processingStatusChanged = false;
        if ($this->isInDB() && $this->isChanged('ProcessingStatus', self::CHANGE_VALUE)) {
            $before = (string) ($this->getChangedFields(['ProcessingStatus'], self::CHANGE_VALUE)['ProcessingStatus']['before'] ?? '');
            $this->processingStatusChanged = $before !== '';
            $this->processingStatusBeforeWrite = $before;
        }
    }

    protected function onAfterWrite()
    {
        parent::onAfterWrite();
        if ($this->processingStatusChanged) {
            $this->processingStatusChanged = false;
            $old = $this->processingStatusBeforeWrite;
            $new = (string) $this->ProcessingStatus;
            $this->extend('onProcessingStatusChange', $old, $new);
        }
    }

    public function getTitle(): string
    {
        return $this->OrderNumber ?: ('Order #' . $this->ID);
    }

    /** The withdrawal function with this order prefilled. */
    public function WithdrawalFormLink(): ?string
    {
        return \Atwx\Checkout\Service\CheckoutLinks::singleton()->withdrawalFormLink($this->OrderNumber);
    }

    public function AbsoluteWithdrawalFormLink(): ?string
    {
        $link = $this->WithdrawalFormLink();
        return $link ? \SilverStripe\Control\Director::absoluteURL($link) : null;
    }

    public function TotalFormatted(): string
    {
        return OrderService::formatAmount((float) $this->TotalAmount, $this->Currency ?: null);
    }

    public function isCart(): bool
    {
        return $this->Status === self::STATUS_CART;
    }

    public function isCompleted(): bool
    {
        return $this->Status === 'completed';
    }

    /** Where the goods go: the shipping address, or the billing address if there is none. */
    public function DeliveryAddress(): ?Address
    {
        $shipping = $this->ShippingAddress();
        if ($shipping && $shipping->exists()) {
            return $shipping;
        }
        $billing = $this->BillingAddress();
        return $billing && $billing->exists() ? $billing : null;
    }

    public function HasSeparateShippingAddress(): bool
    {
        return (bool) $this->ShippingAddressID;
    }

    /** Label of the payment method of the most recent payment, e.g. "Kauf auf Rechnung". */
    public function PaymentMethodLabel(): string
    {
        return (string) $this->Payments()->sort('Created DESC')->first()?->getGatewayLabel();
    }

    /** Sum of item quantities (not the number of lines). */
    public function getItemCount(): int
    {
        return (int) $this->Items()->sum('Quantity');
    }

    /** Sum of the item subtotals, before any adjustments. */
    public function getSubtotal(): float
    {
        $total = 0.0;
        foreach ($this->Items() as $item) {
            $total += $item->getSubtotal();
        }
        return $total;
    }

    /** Sum of the adjustments (shipping, discounts), signed. */
    public function getAdjustmentsTotal(): float
    {
        return round((float) $this->Adjustments()->sum('Amount'), 2);
    }

    /** Total weight of the items in grams, from the purchasables (meaningful while a cart). */
    public function getWeight(): int
    {
        $weight = 0;
        foreach ($this->Items() as $item) {
            $weight += $item->getWeight();
        }
        return $weight;
    }

    /**
     * The country the order is shipped to (ISO code): the delivery address of a
     * placed order; for a cart the country chosen at the checkout (DeliveryCountry),
     * else the customer's stored address, else Address.default_country.
     */
    public function getDeliveryCountryCode(): string
    {
        if (!$this->isCart() && ($address = $this->DeliveryAddress()) && $address->Country) {
            return $address->Country;
        }
        if ($this->DeliveryCountry) {
            return $this->DeliveryCountry;
        }
        $member = $this->MemberID ? $this->Member() : Security::getCurrentUser();
        if ($member && $member->hasMethod('ShippingAddress')) {
            foreach ([$member->ShippingAddress(), $member->BillingAddress()] as $address) {
                if ($address && $address->exists() && $address->Country) {
                    return $address->Country;
                }
            }
        }
        return (string) Address::config()->get('default_country');
    }

    public function getDeliveryCountryName(): string
    {
        return Address::countryName($this->getDeliveryCountryCode());
    }

    /** The shipping region of the delivery country (ShippingZone.enabled), or null. */
    public function ShippingZone(): ?ShippingZone
    {
        return ShippingZone::isEnabled() ? ShippingZone::forCountry($this->getDeliveryCountryCode()) : null;
    }

    /** Whether there are goods to ship (items with a weight). */
    public function NeedsShipping(): bool
    {
        return $this->getWeight() > 0;
    }

    /**
     * Whether the order can be shipped to its country: with shipping regions, the
     * region must have rates; without them, always.
     */
    public function IsDeliverable(): bool
    {
        if (!ShippingZone::isEnabled() || !$this->NeedsShipping()) {
            return true;
        }
        return (bool) $this->ShippingZone()?->Rates()->exists();
    }

    /**
     * Countries to choose from for the delivery: those with shipping rates, plus the
     * current one if it has none (to show it as chosen).
     *
     * @return ArrayList<ArrayData> Code, Title, Selected
     */
    public function DeliveryCountryOptions(): ArrayList
    {
        $current = $this->getDeliveryCountryCode();
        $options = ShippingZone::deliverableCountries();
        if (!isset($options[$current])) {
            $options = [$current => Address::countryName($current)] + $options;
        }
        $list = ArrayList::create();
        foreach ($options as $code => $title) {
            $list->push(ArrayData::create(['Code' => $code, 'Title' => $title, 'Selected' => $code === $current]));
        }
        return $list;
    }

    /** The adjustments without shipping (discounts), for a cart that notes the shipping costs only. */
    public function AdjustmentsWithoutShipping(): DataList
    {
        return $this->Adjustments()->exclude('Type', OrderAdjustment::TYPE_SHIPPING);
    }

    /** Total without the shipping costs (goods value after discounts), formatted. */
    public function TotalWithoutShippingFormatted(): string
    {
        $shipping = (float) $this->Adjustments()->filter('Type', OrderAdjustment::TYPE_SHIPPING)->sum('Amount');
        return OrderService::formatAmount(round((float) $this->TotalAmount - $shipping, 2), $this->Currency ?: null);
    }

    /**
     * Whether the cart shows the shipping costs only as a note: with shipping regions
     * they depend on the country, which is chosen at the checkout.
     */
    public function ShowsShippingEstimate(): bool
    {
        return ShippingZone::isEnabled();
    }

    public function SubtotalFormatted(): string
    {
        return OrderService::formatAmount($this->getSubtotal(), $this->Currency ?: null);
    }

    /**
     * Mark this order completed. Idempotent: the onOrderCompleted hook fires
     * exactly once, on the transition into 'completed' — also when the webhook
     * and the customer's return reconcile concurrently. The transition is claimed
     * with a conditional UPDATE, so only one request wins. An empty processing
     * status is set to the configured default in the same statement.
     */
    public function markAsCompleted(): void
    {
        if ($this->Status === 'completed' || !$this->isInDB()) {
            return;
        }
        $now = DBDatetime::now()->Rfc2822();
        $defaultProcessing = (string) static::config()->get('default_processing_status');
        $table = DataObject::getSchema()->tableName(self::class);
        DB::prepared_query(
            "UPDATE \"{$table}\" SET \"Status\" = 'completed', \"CompletedAt\" = ?, \"LastEdited\" = ?,"
            . " \"ProcessingStatus\" = CASE WHEN \"ProcessingStatus\" IS NULL OR \"ProcessingStatus\" = ''"
            . " THEN ? ELSE \"ProcessingStatus\" END"
            . " WHERE \"ID\" = ? AND \"Status\" <> 'completed'",
            [$now, $now, $defaultProcessing, $this->ID]
        );
        $claimed = DB::affected_rows() > 0;

        // Keep the in-memory record in sync; a later write() stores the same values.
        $this->Status = 'completed';
        $this->CompletedAt = $now;
        if (!$this->ProcessingStatus) {
            $this->ProcessingStatus = $defaultProcessing;
        }

        if ($claimed) {
            $this->extend('onOrderCompleted');
        }
    }

    public function markAsCancelled(): void
    {
        if (in_array($this->Status, ['cancelled', 'completed', 'refunded'], true)) {
            return;
        }
        $this->Status = 'cancelled';
        $this->write();
        $this->extend('onOrderCancelled');
    }

    public function markAsRefunded(): void
    {
        if ($this->Status === 'refunded') {
            return;
        }
        $this->Status = 'refunded';
        $this->write();
        $this->extend('onOrderRefunded');
    }

    /**
     * Shop staff (access to CheckoutAdmin) see and edit orders. Orders come from
     * the checkout only; deleting stays with admins, the records are kept.
     */
    public function canView($member = null)
    {
        return CheckoutAdmin::canManage($member) || parent::canView($member);
    }

    public function canEdit($member = null)
    {
        return CheckoutAdmin::canManage($member) || parent::canEdit($member);
    }

    public function canCreate($member = null, $context = [])
    {
        return false;
    }
}
