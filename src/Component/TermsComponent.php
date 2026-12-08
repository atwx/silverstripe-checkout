<?php

namespace Atwx\Checkout\Component;

use Atwx\Checkout\Service\CheckoutLinks;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\ORM\FieldType\DBField;

/** Required "I accept the terms and the withdrawal policy" (AcceptTerms), linking the pages set up. */
class TermsComponent extends CheckoutComponent
{
    protected function getFields(CheckoutContext $context): array
    {
        return [
            CheckboxField::create('AcceptTerms', $this->label())->setCustomValidationMessage(
                _t(self::class . '.Required', 'Bitte bestätigen Sie die AGB und die Widerrufsbelehrung.')
            ),
        ];
    }

    protected function getRequiredFields(CheckoutContext $context, array $data): array
    {
        return ['AcceptTerms'];
    }

    protected function label(): DBField
    {
        $links = CheckoutLinks::singleton();
        $html = _t(
            self::class . '.Label',
            'Ich habe die {terms} und die {withdrawal} gelesen und akzeptiere sie.',
            [
                'terms' => self::link($links->termsLink(), _t(self::class . '.Terms', 'AGB')),
                'withdrawal' => self::link($links->withdrawalLink(), _t(self::class . '.Withdrawal', 'Widerrufsbelehrung')),
            ]
        );
        return DBField::create_field('HTMLFragment', $html);
    }

    /** A link opening in a new tab, or the plain text if the page is not set up. */
    public static function link(?string $href, string $text): string
    {
        return $href
            ? '<a href="' . htmlspecialchars($href, ENT_QUOTES) . '" target="_blank" rel="noopener">' . htmlspecialchars($text) . '</a>'
            : htmlspecialchars($text);
    }
}
