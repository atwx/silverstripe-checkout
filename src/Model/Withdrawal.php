<?php

namespace Atwx\Checkout\Model;

use Atwx\Checkout\Admin\CheckoutAdmin;
use Atwx\Checkout\Service\StockService;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldConfig_Base;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldFilterHeader;
use SilverStripe\Forms\HiddenField;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\NumericField;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\Forms\SearchableDropdownField;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\ORM\DataObject;
use SilverStripe\View\Requirements;
use Symbiote\GridFieldExtensions\GridFieldEditableColumns;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;

/**
 * A withdrawal ("Widerruf") declared with the withdrawal function, see
 * WithdrawalService. Name, Email, OrderNumber, Items and ReceivedAt are what
 * the customer sent and are kept as sent; Order and Member are matched where
 * possible. Staff mark it as processed and add notes. While no order is
 * matched, staff can assign one by hand (e.g. the customer used another email
 * address); once assigned it stays read-only.
 *
 * Item cancellation (opt-in, Withdrawal.item_cancellation, needs
 * symbiote/silverstripe-gridfieldextensions): below the withdrawal the staff set
 * how many copies of each item of the order are cancelled
 * (OrderItem.CancelledQuantity; total and invoice stay as they are). The cancelled
 * copies go back into stock once the withdrawal is ticked "Processed", see
 * StockService::syncCancelled(). Until the withdrawal has been saved with its
 * items once (CancellationRecorded), the cancelled quantity is prefilled with the
 * ordered one; a warning shows when every item is cancelled completely although
 * the customer named single items.
 *
 * @property string $Name
 * @property string $Email
 * @property string $OrderNumber
 * @property string $Items
 * @property string $ReceivedAt
 * @property bool   $ReceiptSent
 * @property bool   $Processed
 * @property string $InternalNote
 * @property bool   $CancellationRecorded
 * @property int    $OrderID
 * @property int    $MemberID
 * @method Order Order()
 * @method Member Member()
 */
class Withdrawal extends DataObject
{
    private static string $table_name = 'Atwx_Checkout_Withdrawal';

    private static string $singular_name = 'Withdrawal';

    private static string $plural_name = 'Withdrawals';

    /** Cancel single items of the order on the withdrawal, with stock (see class doc). */
    private static bool $item_cancellation = false;

    private static array $db = [
        'Name' => 'Varchar(255)',
        'Email' => 'Varchar(255)',
        'OrderNumber' => 'Varchar(64)',
        // Optional: only some of the items; empty = the whole order.
        'Items' => 'Text',
        'ReceivedAt' => 'Datetime',
        'ReceiptSent' => 'Boolean',
        'Processed' => 'Boolean',
        'InternalNote' => 'Text',
        'CancellationRecorded' => 'Boolean',
    ];

    private static array $has_one = [
        'Order' => Order::class,
        'Member' => Member::class,
    ];

    private static string $default_sort = 'ReceivedAt DESC';

    // Labels from fieldLabels(), translatable (lang/).
    private static array $summary_fields = [
        'ReceivedAt.Nice',
        'OrderNumber',
        'Name',
        'Email',
        'ScopeLabel',
        'Processed.Nice',
    ];

    private static array $searchable_fields = [
        'OrderNumber',
        'Name',
        'Email',
        'Processed',
    ];

    public static function itemCancellationEnabled(): bool
    {
        return (bool) static::config()->get('item_cancellation');
    }

    public function fieldLabels($includerelations = true)
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['ReceivedAt.Nice'] = _t(self::class . '.ReceivedAtColumn', 'Received');
        $labels['ScopeLabel'] = _t(self::class . '.ScopeLabel', 'Scope');
        $labels['Processed.Nice'] = $labels['Processed'];
        return $labels;
    }

    public function getTitle(): string
    {
        return _t(self::class . '.Title', 'Withdrawal {number} of {date}', [
            'number' => $this->OrderNumber,
            'date' => $this->dbObject('ReceivedAt')->Format('dd.MM.yyyy HH:mm'),
        ]);
    }

    public function ScopeLabel(): string
    {
        return trim((string) $this->Items) !== ''
            ? _t(self::class . '.Partial', 'Partial')
            : _t(self::class . '.Whole', 'Whole order');
    }

    /** Link to the withdrawal in the CMS (Bestellungen › Widerrufe), absolute, for the notification mail. */
    public function AbsoluteCMSEditLink(): ?string
    {
        return CheckoutAdmin::absoluteEditLink($this);
    }

    public function getCMSFields(): FieldList
    {
        $this->beforeUpdateCMSFields(function (FieldList $fields) {
            // The declaration stays as the customer sent it.
            $fields->makeFieldReadonly(['Name', 'Email', 'OrderNumber', 'Items', 'ReceivedAt', 'ReceiptSent', 'MemberID']);
            if ($this->OrderID) {
                $fields->makeFieldReadonly('OrderID');
            } else {
                $fields->replaceField('OrderID', $this->orderAssignField());
            }
            $fields->removeByName('CancellationRecorded');
            if (static::itemCancellationEnabled() && class_exists(GridFieldEditableColumns::class)) {
                $this->addCancellationFields($fields);
            }
        });
        return parent::getCMSFields();
    }

    /** An assigned order has to be a placed one, not a cart. */
    public function validate(): ValidationResult
    {
        $result = parent::validate();
        if ($this->OrderID && $this->isChanged('OrderID')) {
            $order = Order::get()->byID($this->OrderID);
            if (!$order || $order->isCart()) {
                $result->addFieldError('OrderID', _t(self::class . '.OrderInvalid', 'Please choose a placed order.'));
            }
        }
        return $result;
    }

    /**
     * Search for a placed order by its number, for a withdrawal without one. The
     * description tells whose order the stated number is, so staff only assign it
     * when it belongs to the declarant.
     */
    private function orderAssignField(): SearchableDropdownField
    {
        $field = SearchableDropdownField::create(
            'OrderID',
            $this->fieldLabel('Order'),
            Order::get()->exclude('Status', Order::STATUS_CART)->sort('PlacedAt', 'DESC'),
            null,
            'OrderNumber'
        )
            ->setIsLazyLoaded(true)
            ->setPlaceholder(_t(self::class . '.OrderSearch', 'Search by order number …'));

        $number = trim((string) $this->OrderNumber);
        $stated = $number === '' ? null : Order::get()
            ->filter('OrderNumber', $number)
            ->exclude('Status', Order::STATUS_CART)
            ->first();
        $hint = $stated
            ? _t(self::class . '.OrderStated', 'Order {number} was placed with {email}, the withdrawal was declared with {declared}.', [
                'number' => $stated->OrderNumber,
                'email' => $stated->CustomerEmail ?: '–',
                'declared' => $this->Email ?: '–',
            ])
            : _t(self::class . '.OrderNotFound', 'There is no order with the stated number.');

        return $field->setDescription($hint . ' ' . _t(
            self::class . '.OrderAssignHelp',
            'No order was assigned automatically, because order number and email address (or customer account) do not belong together. Assign one only if it belongs to the declarant; it cannot be changed afterwards.'
        ));
    }

    /** "Processed" decides whether the cancelled copies are back in stock. */
    protected function onAfterWrite()
    {
        parent::onAfterWrite();
        if (static::itemCancellationEnabled() && $this->OrderID) {
            foreach ($this->Order()->Items() as $item) {
                StockService::singleton()->syncCancelled($item);
            }
        }
    }

    /** Form::saveInto() calls this for the hidden marker field: the items were saved with the withdrawal. */
    public function saveCancellationRecordedMarker($value): void
    {
        $this->CancellationRecorded = true;
    }

    /** Every item of the order is cancelled completely, but the customer named single items. */
    public function isWholeOrderCancelledDespiteItems(): bool
    {
        $order = $this->OrderID ? $this->Order() : null;
        if (!$this->CancellationRecorded || trim((string) $this->Items) === '' || !$order || !$order->exists()) {
            return false;
        }
        $items = $order->Items();
        if (!$items->exists()) {
            return false;
        }
        foreach ($items as $item) {
            if ((int) $item->CancelledQuantity < (int) $item->Quantity) {
                return false;
            }
        }
        return true;
    }

    /** Name from the declaration, for the warning and the question before saving. */
    private function customerName(): string
    {
        $name = trim((string) $this->Name);
        return $name !== '' ? $name : _t(self::class . '.Customer', 'the customer');
    }

    private function warning(string $name, string $text): LiteralField
    {
        return LiteralField::create($name, sprintf('<p class="message warning">%s</p>', htmlspecialchars($text)));
    }

    private function addCancellationFields(FieldList $fields): void
    {
        $main = $fields->findOrMakeTab('Root.Main')->Fields();
        $order = $this->OrderID ? $this->Order() : null;
        if (!$order || !$order->exists()) {
            $main->unshift($this->warning('OrderItemsMissing', _t(
                self::class . '.NoOrder',
                'No order assigned: order number and email address of the withdrawal match no order. Assign the order below and save the withdrawal, then its items can be cancelled here.'
            )));
            return;
        }

        $columns = GridFieldEditableColumns::create()->setDisplayFields([
            'TitleSnapshot' => [
                'title' => _t(self::class . '.Item', 'Item'),
                'callback' => fn (OrderItem $item) => ReadonlyField::create('TitleSnapshot'),
            ],
            'Quantity' => [
                'title' => _t(self::class . '.Ordered', 'Ordered'),
                'callback' => fn (OrderItem $item) => ReadonlyField::create('Quantity'),
            ],
            'CancelledQuantity' => [
                'title' => OrderItem::singleton()->fieldLabel('CancelledQuantity'),
                'callback' => fn (OrderItem $item) => NumericField::create('CancelledQuantity')
                    ->setHTML5(true)
                    ->setAttribute('min', 0)
                    ->setAttribute('max', (int) $item->Quantity),
            ],
        ]);
        // Prefilled with the ordered quantity until the withdrawal is saved with its items.
        if (!$this->CancellationRecorded) {
            $columns->setFieldFormatting([
                'CancelledQuantity' => fn ($value, OrderItem $item) => (int) $item->Quantity,
            ]);
        }
        $config = GridFieldConfig_Base::create()
            ->removeComponentsByType([GridFieldDataColumns::class, GridFieldFilterHeader::class])
            ->addComponent($columns);

        // At the very top of the form, above the declaration.
        if ($this->isWholeOrderCancelledDespiteItems()) {
            $main->unshift($this->warning('OrderItemsWholeWarning', _t(
                self::class . '.WholeOrderWarning',
                'Every item is cancelled completely, but under "{field}" {name} named single items. Please check whether only those should be cancelled.',
                ['name' => $this->customerName(), 'field' => $this->fieldLabel('Items')]
            )));
        }

        $fields->addFieldToTab('Root.Main', HiddenField::create('CancellationRecordedMarker', null, 1));
        $grid = GridField::create(
            'OrderItemsCancellation',
            _t(self::class . '.ItemsTitle', 'Items of order {number}', ['number' => $order->OrderNumber]),
            $order->Items(),
            $config
        )->addExtraClass('withdrawal-cancellation');
        // Asked before saving (client/dist/withdrawal-cancellation.js) when every item is
        // cancelled completely although the customer named single items.
        $namedItems = trim((string) $this->Items);
        if ($namedItems !== '') {
            $grid->setAttribute('data-named-items', '1');
            $grid->setAttribute('data-confirm', _t(
                self::class . '.WholeOrderConfirm',
                "Every item will be cancelled completely.\n\nUnder \"{field}\" {name} named:\n{items}\n\nCancel every item anyway and save?",
                ['name' => $this->customerName(), 'field' => $this->fieldLabel('Items'), 'items' => mb_strimwidth($namedItems, 0, 300, '…')]
            ));
            Requirements::javascript('atwx/silverstripe-checkout: client/dist/withdrawal-cancellation.js');
        }
        $fields->addFieldToTab('Root.Main', $grid->setDescription(_t(
            self::class . '.CancellationHelp',
            'Enter for each item how many copies are cancelled and save the withdrawal. For items with stock tracking the cancelled copies go back into stock once "Processed" is ticked.'
        )));
    }

    public function canView($member = null): bool
    {
        return Permission::check('CMS_ACCESS_Atwx\\Checkout\\Admin\\CheckoutAdmin', 'any', $member);
    }

    public function canEdit($member = null): bool
    {
        return $this->canView($member);
    }

    /** Declarations come from the withdrawal function, not from the CMS. */
    public function canCreate($member = null, $context = []): bool
    {
        return false;
    }

    public function canDelete($member = null): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }
}
