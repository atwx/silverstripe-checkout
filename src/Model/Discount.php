<?php

namespace Atwx\Checkout\Model;

use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\CheckboxSetField;
use SilverStripe\Forms\FieldList;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Group;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;

/**
 * A percentage discount on the goods (not on shipping). See DiscountCalculator.
 *
 * - With a Code: applies when the customer enters the code (e.g. one code per
 *   training course). Restricted to members of Groups if any are selected.
 * - Without a Code: applies automatically to signed-in members of Groups
 *   (customer group discount, e.g. "Buchhandel 25 %").
 *
 * ValidFrom / ValidUntil limit both kinds (dates inclusive). Of several
 * applicable discounts the highest one is applied; they do not add up.
 *
 * @property string $Title
 * @property string $Code
 * @property float  $Percent
 * @property string $ValidFrom
 * @property string $ValidUntil
 * @property bool   $Active
 * @method \SilverStripe\ORM\ManyManyList<Group> Groups()
 */
class Discount extends DataObject
{
    private static string $table_name = 'Atwx_Checkout_Discount';

    private static string $singular_name = 'Discount';

    private static string $plural_name = 'Discounts';

    private static array $db = [
        'Title' => 'Varchar(255)',
        'Code' => 'Varchar(64)',
        'Percent' => 'Decimal(5,2)',
        'ValidFrom' => 'Date',
        'ValidUntil' => 'Date',
        'Active' => 'Boolean(1)',
    ];

    private static array $many_many = [
        'Groups' => Group::class,
    ];

    private static array $defaults = [
        'Active' => true,
    ];

    private static array $indexes = [
        'Code' => true,
    ];

    // Labels from fieldLabels(), translatable (lang/).
    private static array $summary_fields = [
        'Title',
        'Code',
        'PercentLabel',
        'GroupNames',
        'ValidityLabel',
        'Active.Nice',
    ];

    public function fieldLabels($includerelations = true)
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['PercentLabel'] = _t(self::class . '.PercentLabel', 'Discount');
        $labels['GroupNames'] = _t(self::class . '.GroupNames', 'Groups');
        $labels['ValidityLabel'] = _t(self::class . '.ValidityLabel', 'Valid');
        $labels['Active.Nice'] = $labels['Active'];
        return $labels;
    }

    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();
        $fields->removeByName('Groups');
        $fields->dataFieldByName('Code')?->setDescription(_t(
            self::class . '.CodeDescription',
            'Leave empty for a customer group discount, given automatically to logged-in members of the groups.'
        ));
        $fields->addFieldToTab('Root.Main', CheckboxSetField::create(
            'Groups',
            $this->fieldLabel('Groups'),
            Group::get()->map('ID', 'Title')
        )->setDescription(_t(
            self::class . '.GroupsDescription',
            'With a code: only for members of these groups (empty = for everyone). Without a code: who gets the discount automatically.'
        )));
        return $fields;
    }

    public function validate(): ValidationResult
    {
        $result = parent::validate();
        $this->Code = trim((string) $this->Code);
        if ($this->Code !== '') {
            $duplicate = self::get()->filter('Code', $this->Code)->exclude('ID', (int) $this->ID)->exists();
            if ($duplicate) {
                $result->addFieldError('Code', _t(self::class . '.DuplicateCode', 'This discount code already exists.'));
            }
        }
        if ((float) $this->Percent <= 0 || (float) $this->Percent > 100) {
            $result->addFieldError('Percent', _t(self::class . '.InvalidPercent', 'Please enter a value between 0 and 100.'));
        }
        if ($this->ValidFrom && $this->ValidUntil && $this->ValidUntil < $this->ValidFrom) {
            $result->addFieldError('ValidUntil', _t(self::class . '.InvalidRange', '"Valid until" is before "Valid from".'));
        }
        return $result;
    }

    /** The active discount for a code, valid today, or null. Codes are matched case-insensitively. */
    public static function findByCode(string $code): ?self
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        $discount = self::get()->filter(['Code:nocase' => $code, 'Active' => true])->first();
        return $discount && $discount->isValidNow() ? $discount : null;
    }

    /**
     * Automatic (code-less) discounts valid today for the member's groups.
     *
     * @return self[]
     */
    public static function automaticFor(?Member $member): array
    {
        if (!$member) {
            return [];
        }
        $groupIds = $member->Groups()->column('ID');
        if (!$groupIds) {
            return [];
        }
        $list = self::get()
            ->filter(['Active' => true, 'Groups.ID' => $groupIds])
            ->filterAny(['Code' => null, 'Code:ExactMatch' => '']);
        return array_values(array_filter($list->toArray(), fn (self $d) => $d->isValidNow()));
    }

    public function isValidNow(): bool
    {
        $today = DBDatetime::now()->Format('y-MM-dd');
        if ($this->ValidFrom && $today < $this->ValidFrom) {
            return false;
        }
        if ($this->ValidUntil && $today > $this->ValidUntil) {
            return false;
        }
        return (bool) $this->Active;
    }

    /** Whether a (signed-in or guest) customer may use this discount. */
    public function appliesTo(?Member $member): bool
    {
        if (!$this->Groups()->exists()) {
            return $this->Code !== '' && $this->Code !== null;
        }
        if (!$member) {
            return false;
        }
        return $member->inGroups($this->Groups()->toArray());
    }

    public function getPercentLabel(): string
    {
        return rtrim(rtrim(number_format((float) $this->Percent, 2, ',', ''), '0'), ',') . ' %';
    }

    public function getGroupNames(): string
    {
        return implode(', ', $this->Groups()->column('Title'));
    }

    public function getValidityLabel(): string
    {
        $from = $this->dbObject('ValidFrom')->Nice();
        $until = $this->dbObject('ValidUntil')->Nice();
        if ($from && $until) {
            return $from . ' – ' . $until;
        }
        if ($from) {
            return _t(self::class . '.From', 'from {date}', ['date' => $from]);
        }
        if ($until) {
            return _t(self::class . '.Until', 'until {date}', ['date' => $until]);
        }
        return _t(self::class . '.Always', 'unlimited');
    }

    public function canView($member = null)
    {
        return Permission::check('CMS_ACCESS_Atwx\Checkout\Admin\CheckoutAdmin', 'any', $member);
    }

    public function canEdit($member = null)
    {
        return $this->canView($member);
    }

    public function canCreate($member = null, $context = [])
    {
        return $this->canView($member);
    }

    public function canDelete($member = null)
    {
        return $this->canView($member);
    }
}
