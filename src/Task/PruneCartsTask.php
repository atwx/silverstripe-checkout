<?php

namespace Atwx\Checkout\Task;

use Atwx\Checkout\Model\Order;
use SilverStripe\Dev\BuildTask;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\PolyExecution\PolyOutput;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;

/**
 * Deletes abandoned carts: guest carts after guest_cart_lifetime_days, carts of
 * logged-in members after member_cart_lifetime_days (both counted from the last
 * change). Run it daily, e.g. via cron: sake tasks:checkout-prune-carts
 */
class PruneCartsTask extends BuildTask
{
    protected static string $commandName = 'checkout-prune-carts';

    protected string $title = 'Checkout: prune abandoned carts';

    protected static string $description = 'Delete guest and member carts that have not changed for a configurable number of days.';

    private static int $guest_cart_lifetime_days = 30;

    private static int $member_cart_lifetime_days = 180;

    protected function execute(InputInterface $input, PolyOutput $output): int
    {
        $now = DBDatetime::now()->getTimestamp();
        $deleted = 0;
        $rules = [
            ['MemberID' => 0, 'days' => (int) static::config()->get('guest_cart_lifetime_days')],
            ['MemberID:GreaterThan' => 0, 'days' => (int) static::config()->get('member_cart_lifetime_days')],
        ];
        foreach ($rules as $rule) {
            $days = $rule['days'];
            unset($rule['days']);
            $cutoff = date('Y-m-d H:i:s', $now - $days * 86400);
            $carts = Order::get()->filter($rule + [
                'Status' => Order::STATUS_CART,
                'LastEdited:LessThan' => $cutoff,
            ]);
            foreach ($carts as $cart) {
                $cart->delete();
                $deleted++;
            }
        }
        $output->writeln("Deleted {$deleted} abandoned cart(s).");
        return Command::SUCCESS;
    }
}
