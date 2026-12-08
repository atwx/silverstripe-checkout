<?php

namespace Atwx\Checkout\Component;

use Atwx\Checkout\Service\CheckoutLinks;
use Atwx\Checkout\Service\CheckoutService;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\ORM\FieldType\DBField;

/** Required "I have read the privacy policy" (AcceptPrivacy), if CheckoutService.privacy_confirmation is on. */
class PrivacyComponent extends CheckoutComponent
{
    public function isActive(CheckoutContext $context): bool
    {
        return (bool) CheckoutService::config()->get('privacy_confirmation');
    }

    protected function getFields(CheckoutContext $context): array
    {
        $html = _t(
            self::class . '.Label',
            'Ich habe die {privacy} zur Kenntnis genommen.',
            ['privacy' => TermsComponent::link(CheckoutLinks::singleton()->privacyLink(), _t(self::class . '.Privacy', 'Datenschutzerklärung'))]
        );
        return [
            CheckboxField::create('AcceptPrivacy', DBField::create_field('HTMLFragment', $html))->setCustomValidationMessage(
                _t(self::class . '.Required', 'Bitte bestätigen Sie, dass Sie die Datenschutzerklärung gelesen haben.')
            ),
        ];
    }

    protected function getRequiredFields(CheckoutContext $context, array $data): array
    {
        return ['AcceptPrivacy'];
    }
}
