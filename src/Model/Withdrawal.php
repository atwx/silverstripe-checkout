<?php

namespace Atwx\Checkout\Model;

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

    private static string $singular_name = 'Widerruf';

    private static string $plural_name = 'Widerrufe';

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

    private static array $summary_fields = [
        'ReceivedAt.Nice' => 'Eingang',
        'OrderNumber' => 'Bestellung',
        'Name' => 'Name',
        'Email' => 'E-Mail',
        'ScopeLabel' => 'Umfang',
        'Processed.Nice' => 'Bearbeitet',
    ];

    private static array $searchable_fields = [
        'OrderNumber',
        'Name',
        'Email',
        'Processed',
    ];

    private static array $field_labels = [
        'Name' => 'Name',
        'Email' => 'E-Mail',
        'OrderNumber' => 'Bestellnummer (Angabe)',
        'Items' => 'Betroffene Artikel',
        'ReceivedAt' => 'Eingegangen am',
        'ReceiptSent' => 'Eingangsbestätigung versandt',
        'Processed' => 'Bearbeitet',
        'InternalNote' => 'Interne Notiz',
        'Order' => 'Bestellung',
        'Member' => 'Kundenkonto',
    ];

    public function getTitle(): string
    {
        return _t(self::class . '.Title', 'Widerruf {number} vom {date}', [
            'number' => $this->OrderNumber,
            'date' => $this->dbObject('ReceivedAt')->Format('dd.MM.yyyy HH:mm'),
        ]);
    }

    public function ScopeLabel(): string
    {
        return trim((string) $this->Items) !== ''
            ? _t(self::class . '.Partial', 'Teilweise')
            : _t(self::class . '.Whole', 'Ganze Bestellung');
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
