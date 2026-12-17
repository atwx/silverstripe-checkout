<?php

namespace Atwx\Checkout\Model;

use Atwx\Checkout\Admin\CheckoutAdmin;
use SilverStripe\Forms\FieldList;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;

/**
 * A withdrawal ("Widerruf") declared with the withdrawal function, see
 * WithdrawalService. Name, Email, OrderNumber, Items and ReceivedAt are what
 * the customer sent and are kept as sent; Order and Member are matched where
 * possible. Staff mark it as processed and add notes.
 *
 * @property string $Name
 * @property string $Email
 * @property string $OrderNumber
 * @property string $Items
 * @property string $ReceivedAt
 * @property bool   $ReceiptSent
 * @property bool   $Processed
 * @property string $InternalNote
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
        $fields = parent::getCMSFields();
        // The declaration stays as the customer sent it.
        $fields->makeFieldReadonly(['Name', 'Email', 'OrderNumber', 'Items', 'ReceivedAt', 'ReceiptSent', 'OrderID', 'MemberID']);
        return $fields;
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
