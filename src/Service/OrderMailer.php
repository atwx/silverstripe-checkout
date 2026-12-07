<?php

namespace Atwx\Checkout\Service;

use Atwx\Checkout\Model\Order;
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
 *   Atwx\Checkout\Service\OrderMailer:
 *     from: 'shop@example.com'          # default: Email.admin_email
 *     shop_email: 'orders@example.com'  # string or list; empty: no notification
 *     send_customer_confirmation: true
 *
 * Projects can take the addresses from elsewhere (e.g. the SiteConfig) with an
 * extension: updateShopEmail(string|array &$to), updateFromAddress(string &$from).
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
        return $this->send($order, $order->CustomerEmail, $subject, 'Atwx/Checkout/Email/OrderConfirmation');
    }

    public function sendNotification(Order $order): bool
    {
        $to = static::config()->get('shop_email');
        $this->extend('updateShopEmail', $to);
        if (!$to) {
            return false;
        }
        $subject = _t(
            self::class . '.NotificationSubject',
            'Neue Bestellung {number} von {name}',
            ['number' => $order->OrderNumber, 'name' => $order->CustomerName]
        );
        return $this->send($order, $to, $subject, 'Atwx/Checkout/Email/OrderNotification', $order->CustomerEmail);
    }

    private function send(Order $order, string|array $to, string $subject, string $template, ?string $replyTo = null): bool
    {
        try {
            $email = Email::create()
                ->setTo($to)
                ->setSubject($subject)
                ->setHTMLTemplate($template)
                ->setData([
                    'Order' => $order,
                    'SiteConfig' => class_exists(SiteConfig::class) ? SiteConfig::current_site_config() : null,
                ]);
            $from = (string) static::config()->get('from');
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
                'Order mail failed for ' . $order->OrderNumber . ': ' . $e->getMessage()
            );
            return false;
        }
    }
}
