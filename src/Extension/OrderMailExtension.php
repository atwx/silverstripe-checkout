<?php

namespace Atwx\Checkout\Extension;

use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Service\OrderMailer;
use SilverStripe\Core\Extension;

/**
 * Sends the order mails once the order completes. Remove the extension from
 * Order to send your own.
 *
 * @extends Extension<Order>
 */
class OrderMailExtension extends Extension
{
    public function onOrderCompleted(): void
    {
        $mailer = OrderMailer::singleton();
        $mailer->sendConfirmation($this->getOwner());
        $mailer->sendNotification($this->getOwner());
    }
}
