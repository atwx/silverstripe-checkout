<?php

namespace Atwx\Checkout\Model;

use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\DateField;
use SilverStripe\Forms\EmailField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\HeaderField;
use SilverStripe\Forms\NumericField;
use SilverStripe\Forms\TextareaField;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\ORM\FieldType\DBText;
use SilverStripe\Security\Permission;

/**
 * Shop settings edited in the CMS: one record for the whole site, see current().
 * The tab "Settings" in CheckoutAdmin is opt-in:
 *
 *   Atwx\Checkout\Admin\CheckoutAdmin:
 *     show_settings: true
 *
 * Empty values keep the module's behaviour:
 * - ShopEmail / ShopEmailFrom: addresses of the order mails, else OrderMailer.shop_email / .from
 * - PackagingWeightGrams: added once to the weight of every shipment (WeightShippingCalculator)
 * - Shipping pause: a notice from ShippingPauseFrom (or right away) until the day
 *   before ShippingResumesOn, as $CheckoutShippingNotice for the shop pages and in
 *   the order confirmation (see ShippingNotice())
 *
 * Projects add fields with an extension: db fields, updateSettingsFields(FieldList $fields),
 * updateValidate(). A project with several shops (e.g. subsites) can choose the record in
 * updateCurrentSettings(?CheckoutSettings &$settings).
 *
 * @property ?string $ShopEmail
 * @property ?string $ShopEmailFrom
 * @property int $PackagingWeightGrams
 * @property ?string $ShippingPauseFrom
 * @property ?string $ShippingResumesOn
 * @property ?string $ShippingPauseMessage
 */
class CheckoutSettings extends DataObject
{
    private static string $table_name = 'Atwx_Checkout_Settings';

    private static string $singular_name = 'Shop settings';

    private static string $plural_name = 'Shop settings';

    private static array $db = [
        'ShopEmail' => 'Varchar(255)',
        'ShopEmailFrom' => 'Varchar(255)',
        'PackagingWeightGrams' => 'Int',
        'ShippingPauseFrom' => 'Date',
        'ShippingResumesOn' => 'Date',
        'ShippingPauseMessage' => 'Text',
    ];

    private static ?self $current = null;

    /** The settings of the shop, created on first use. */
    public static function current(): static
    {
        if (self::$current === null || !self::$current->isInDB()) {
            $settings = null;
            static::singleton()->extend('updateCurrentSettings', $settings);
            if (!$settings) {
                $settings = static::get()->sort('ID')->first();
            }
            if (!$settings) {
                $settings = static::create();
                $settings->write();
            }
            self::$current = $settings;
        }
        /** @var static */
        return self::$current;
    }

    /** Forget the cached record (after writing another one, and in tests). */
    public static function reset(): void
    {
        self::$current = null;
    }

    /**
     * "a@x.de, b@y.de" → ["a@x.de", "b@y.de"]; also accepts semicolons.
     *
     * @return string[]
     */
    public static function splitEmails(?string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,;]/', (string) $value))));
    }

    /** @return string[] addresses for the order notifications */
    public function getShopEmails(): array
    {
        return static::splitEmails($this->ShopEmail);
    }

    public static function defaultShippingPauseMessage(): string
    {
        return _t(
            self::class . '.ShippingPauseDefault',
            'We will ship orders again from {date}. You can still order as usual.'
        );
    }

    /**
     * The shipping pause notice, or null when shipping is not paused today:
     * from ShippingPauseFrom (or right away) until the day before ShippingResumesOn.
     * {date} in the message is replaced by ShippingResumesOn.
     */
    public function ShippingNotice(): ?DBText
    {
        if (!$this->ShippingResumesOn) {
            return null;
        }
        $today = DBDatetime::now()->Format('y-MM-dd');
        if ($today >= $this->ShippingResumesOn) {
            return null;
        }
        if ($this->ShippingPauseFrom && $today < $this->ShippingPauseFrom) {
            return null;
        }
        $date = $this->dbObject('ShippingResumesOn')->Format(_t(self::class . '.DateFormat', 'dd.MM.y'));
        $message = trim((string) $this->ShippingPauseMessage) ?: static::defaultShippingPauseMessage();
        return DBField::create_field('Text', str_replace('{date}', $date, $message));
    }

    public function fieldLabels($includerelations = true)
    {
        $labels = parent::fieldLabels($includerelations);
        return array_merge($labels, [
            'ShopEmail' => _t(self::class . '.ShopEmail', 'Email for order processing'),
            'ShopEmailFrom' => _t(self::class . '.ShopEmailFrom', 'Sender of the order mails'),
            'PackagingWeightGrams' => _t(self::class . '.PackagingWeightGrams', 'Weight of the packaging in grams'),
            'ShippingPauseFrom' => _t(self::class . '.ShippingPauseFrom', 'Show notice from'),
            'ShippingResumesOn' => _t(self::class . '.ShippingResumesOn', 'Shipping again from'),
            'ShippingPauseMessage' => _t(self::class . '.ShippingPauseMessage', 'Own notice'),
        ]);
    }

    /** The fields of the settings form in CheckoutAdmin. */
    public function getSettingsFields(): FieldList
    {
        $fields = FieldList::create([
            TextField::create('ShopEmail', $this->fieldLabel('ShopEmail'))
                ->setDescription(_t(
                    self::class . '.ShopEmailDescription',
                    'Receives every new order and withdrawal. Separate several addresses with commas.'
                )),
            EmailField::create('ShopEmailFrom', $this->fieldLabel('ShopEmailFrom'))
                ->setDescription(_t(self::class . '.ShopEmailFromDescription', 'Empty: the default sender of the website.')),
            NumericField::create('PackagingWeightGrams', $this->fieldLabel('PackagingWeightGrams'))
                ->setDescription(_t(
                    self::class . '.PackagingWeightGramsDescription',
                    'Added once per shipment to the weight of the items for the shipping costs. 0: only the weight of the items.'
                )),
            HeaderField::create('ShippingPauseHeader', _t(self::class . '.ShippingPauseHeader', 'Shipping pause (e.g. holidays)'), 3),
            DateField::create('ShippingPauseFrom', $this->fieldLabel('ShippingPauseFrom'))
                ->setDescription(_t(
                    self::class . '.ShippingPauseFromDescription',
                    'If set, the notice is shown from this day on. Empty: show the notice right away.'
                )),
            DateField::create('ShippingResumesOn', $this->fieldLabel('ShippingResumesOn'))
                ->setDescription(_t(
                    self::class . '.ShippingResumesOnDescription',
                    'Until this day visitors see a notice in the shop, in the cart and at the checkout, and the order confirmation mentions it. From this day on it disappears by itself. Empty: no shipping pause.'
                )),
            TextareaField::create('ShippingPauseMessage', $this->fieldLabel('ShippingPauseMessage'))
                ->setRows(3)
                ->setDescription(_t(
                    self::class . '.ShippingPauseMessageDescription',
                    '{placeholder} is replaced by "{resumes}". Empty: "{default}"',
                    [
                        'placeholder' => '{date}',
                        'resumes' => $this->fieldLabel('ShippingResumesOn'),
                        'default' => static::defaultShippingPauseMessage(),
                    ]
                )),
        ]);
        $this->extend('updateSettingsFields', $fields);
        return $fields;
    }

    public function getCMSFields(): FieldList
    {
        $fields = $this->getSettingsFields();
        $this->extend('updateCMSFields', $fields);
        return $fields;
    }

    public function validate(): ValidationResult
    {
        $result = parent::validate();
        foreach ($this->getShopEmails() as $email) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $result->addFieldError('ShopEmail', _t(
                    self::class . '.InvalidEmail',
                    '"{email}" is not a valid email address.',
                    ['email' => $email]
                ));
            }
        }
        if ((int) $this->PackagingWeightGrams < 0) {
            $result->addFieldError('PackagingWeightGrams', _t(
                self::class . '.InvalidPackagingWeight',
                'Please enter a weight of 0 grams or more.'
            ));
        }
        if ($this->ShippingPauseFrom && $this->ShippingResumesOn && $this->ShippingResumesOn <= $this->ShippingPauseFrom) {
            $result->addFieldError('ShippingResumesOn', _t(
                self::class . '.InvalidPause',
                '"{resumes}" must be after "{from}".',
                ['resumes' => $this->fieldLabel('ShippingResumesOn'), 'from' => $this->fieldLabel('ShippingPauseFrom')]
            ));
        }
        return $result;
    }

    protected function onAfterWrite()
    {
        parent::onAfterWrite();
        if (self::$current && self::$current->ID === $this->ID) {
            self::$current = $this;
        }
    }

    public function getTitle(): string
    {
        return $this->i18n_singular_name();
    }

    public function canView($member = null)
    {
        return Permission::check('CMS_ACCESS_Atwx\\Checkout\\Admin\\CheckoutAdmin', 'any', $member);
    }

    public function canEdit($member = null)
    {
        return $this->canView($member);
    }

    /** One record, created by current(). */
    public function canCreate($member = null, $context = [])
    {
        return false;
    }

    public function canDelete($member = null)
    {
        return false;
    }
}
