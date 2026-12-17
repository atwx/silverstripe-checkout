<?php

namespace Atwx\Checkout\Service;

use Atwx\Checkout\Model\CheckoutSettings;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\Withdrawal;
use Psr\Log\LoggerInterface;
use SilverStripe\Control\Email\Email;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Extensible;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\SiteConfig\SiteConfig;
use Throwable;

/**
 * Order mails, sent when an order completes (OrderMailExtension):
 * - confirmation to the customer (Atwx/Checkout/Email/OrderConfirmation)
 * - notification to the shop (Atwx/Checkout/Email/OrderNotification)
 *
 * and for a withdrawal (WithdrawalService):
 * - acknowledgment of receipt to the customer (Atwx/Checkout/Email/WithdrawalReceipt)
 * - notification to the shop (Atwx/Checkout/Email/WithdrawalNotification)
 *
 *   Atwx\Checkout\Service\OrderMailer:
 *     from: 'shop@example.com'          # default: Email.admin_email
 *     shop_email: 'orders@example.com'  # string or list; empty: no notification
 *     send_customer_confirmation: true
 *
 * The addresses set in the CMS (CheckoutSettings: ShopEmail, ShopEmailFrom) come
 * before the config. Projects can take them from elsewhere with an extension:
 * updateShopEmail(string|array &$to), updateFromAddress(string &$from).
 *
 * Failures are logged, never thrown: a mail problem must not break the checkout.
 */
class OrderMailer
{
    use Injectable;
    use Configurable;
    use Extensible;

    private static string $from = '';

    private static string|array $shop_email = '';

    private static bool $send_customer_confirmation = true;

    public function sendConfirmation(Order $order): bool
    {
        if (!static::config()->get('send_customer_confirmation') || !$order->CustomerEmail) {
            return false;
        }
        $subject = _t(self::class . '.ConfirmationSubject', 'Ihre Bestellung {number}', ['number' => $order->OrderNumber]);
        return $this->send((string) $order->OrderNumber, $order->CustomerEmail, $subject, 'Atwx/Checkout/Email/OrderConfirmation', ['Order' => $order]);
    }

    public function sendNotification(Order $order): bool
    {
        $to = $this->shopEmail();
        if (!$to) {
            return false;
        }
        $subject = _t(
            self::class . '.NotificationSubject',
            'Neue Bestellung {number} von {name}',
            ['number' => $order->OrderNumber, 'name' => $order->CustomerName]
        );
        return $this->send((string) $order->OrderNumber, $to, $subject, 'Atwx/Checkout/Email/OrderNotification', ['Order' => $order], $order->CustomerEmail);
    }

    /** Acknowledgment of receipt on a durable medium, required for the withdrawal function. */
    public function sendWithdrawalReceipt(Withdrawal $withdrawal): bool
    {
        if (!$withdrawal->Email) {
            return false;
        }
        $subject = _t(self::class . '.WithdrawalReceiptSubject', 'Eingangsbestätigung Ihres Widerrufs ({number})', ['number' => $withdrawal->OrderNumber]);
        return $this->send('withdrawal ' . $withdrawal->ID, $withdrawal->Email, $subject, 'Atwx/Checkout/Email/WithdrawalReceipt', ['Withdrawal' => $withdrawal]);
    }

    public function sendWithdrawalNotification(Withdrawal $withdrawal): bool
    {
        $to = $this->shopEmail();
        if (!$to) {
            return false;
        }
        $subject = _t(self::class . '.WithdrawalNotificationSubject', 'Widerruf zu {number} von {name}', ['number' => $withdrawal->OrderNumber, 'name' => $withdrawal->Name]);
        return $this->send('withdrawal ' . $withdrawal->ID, $to, $subject, 'Atwx/Checkout/Email/WithdrawalNotification', ['Withdrawal' => $withdrawal], $withdrawal->Email);
    }

    private function shopEmail(): string|array
    {
        $to = CheckoutSettings::current()->getShopEmails() ?: static::config()->get('shop_email');
        $this->extend('updateShopEmail', $to);
        return $to ?: '';
    }

    private function send(string $label, string|array $to, string $subject, string $template, array $data, ?string $replyTo = null): bool
    {
        try {
            $email = Email::create()
                ->setTo($to)
                ->setSubject($subject)
                ->setHTMLTemplate($template)
                ->setData($data + [
                    'SiteConfig' => class_exists(SiteConfig::class) ? SiteConfig::current_site_config() : null,
                ]);
            $from = (string) (CheckoutSettings::current()->ShopEmailFrom ?: static::config()->get('from'));
            $this->extend('updateFromAddress', $from);
            if ($from) {
                $email->setFrom($from);
            }
            if ($replyTo) {
                $email->setReplyTo($replyTo);
            }
            $email->send();
            return true;
        } catch (Throwable $e) {
            Injector::inst()->get(LoggerInterface::class)->error(
                'Shop mail failed for ' . $label . ': ' . $e->getMessage()
            );
            return false;
        }
    }
}
