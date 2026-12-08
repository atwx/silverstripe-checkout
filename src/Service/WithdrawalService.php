<?php

namespace Atwx\Checkout\Service;

use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\Withdrawal;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Extensible;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Member;

/**
 * The withdrawal function ("Widerrufsbutton", § 356a BGB / Art. 11a of the
 * Consumer Rights Directive): records a withdrawal declaration and sends the
 * acknowledgment of receipt (content, date and time) to the customer and a
 * notification to the shop, see OrderMailer.
 *
 * Only name, contract identification (order number) and an email address for
 * the acknowledgment are required; a reason is never asked for. The
 * declaration is accepted as sent: it is matched to an order when the order
 * number and email (or the signed-in member) fit, but not refused when they do
 * not; whether the withdrawal is valid is for the staff to decide.
 *
 * Hook: onAfterWithdrawal(Withdrawal $withdrawal), e.g. to mark the order.
 */
class WithdrawalService
{
    use Injectable;
    use Configurable;
    use Extensible;

    /**
     * @param array{Name?:string, Email?:string, OrderNumber?:string, Items?:string} $data
     */
    public function declare(array $data, ?Member $member = null, ?ValidationResult &$result = null): ?Withdrawal
    {
        $result = ValidationResult::create();
        $values = [
            'Name' => trim((string) ($data['Name'] ?? '')),
            'Email' => trim((string) ($data['Email'] ?? '')),
            'OrderNumber' => trim((string) ($data['OrderNumber'] ?? '')),
            'Items' => trim((string) ($data['Items'] ?? '')),
        ];
        foreach (['Name', 'Email', 'OrderNumber'] as $field) {
            if ($values[$field] === '') {
                $result->addFieldError($field, _t(self::class . '.Required', 'Bitte ausfüllen.'));
            }
        }
        if ($values['Email'] !== '' && !filter_var($values['Email'], FILTER_VALIDATE_EMAIL)) {
            $result->addFieldError('Email', _t(self::class . '.InvalidEmail', 'Bitte geben Sie eine gültige E-Mail-Adresse an.'));
        }
        if (!$result->isValid()) {
            return null;
        }

        $withdrawal = Withdrawal::create($values);
        $withdrawal->ReceivedAt = DBDatetime::now()->getValue();
        $withdrawal->MemberID = $member?->ID ?: 0;
        $withdrawal->OrderID = $this->matchOrder($values['OrderNumber'], $values['Email'], $member)?->ID ?: 0;
        $withdrawal->write();

        $mailer = OrderMailer::singleton();
        $withdrawal->ReceiptSent = $mailer->sendWithdrawalReceipt($withdrawal);
        $mailer->sendWithdrawalNotification($withdrawal);
        $withdrawal->write();

        $this->extend('onAfterWithdrawal', $withdrawal);
        return $withdrawal;
    }

    /** The placed order with this number, if it belongs to the email or the member. */
    public function matchOrder(string $number, string $email, ?Member $member = null): ?Order
    {
        if ($number === '') {
            return null;
        }
        $order = Order::get()
            ->filter('OrderNumber', $number)
            ->exclude('Status', Order::STATUS_CART)
            ->first();
        if (!$order) {
            return null;
        }
        $ownedByMember = $member && $order->MemberID && (int) $order->MemberID === (int) $member->ID;
        $sameEmail = $email !== '' && strcasecmp(trim((string) $order->CustomerEmail), $email) === 0;
        return $ownedByMember || $sameEmail ? $order : null;
    }
}
