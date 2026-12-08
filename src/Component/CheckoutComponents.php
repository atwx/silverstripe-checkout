<?php

namespace Atwx\Checkout\Component;

use LogicException;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;

/**
 * The checkout's components, in order. Configured as name => class, or
 * name => {class, sort}; lower sort comes first, equal sort keeps the config
 * order. In a project:
 *
 *   Atwx\Checkout\Component\CheckoutComponents:
 *     components:
 *       shipping: null                                           # switch one off
 *       billing: App\Checkout\BillingWithVatIdComponent          # replace one (keeps its sort)
 *       delivery_date: { class: App\Checkout\DeliveryDateComponent, sort: 55 }  # add one
 *       note: { sort: 15 }                                       # move one
 */
class CheckoutComponents
{
    use Injectable;
    use Configurable;

    private static array $components = [
        'contact' => ['class' => ContactComponent::class, 'sort' => 10],
        'billing' => ['class' => BillingAddressComponent::class, 'sort' => 20],
        'shipping' => ['class' => ShippingAddressComponent::class, 'sort' => 30],
        'account' => ['class' => AccountComponent::class, 'sort' => 40],
        'payment' => ['class' => PaymentMethodComponent::class, 'sort' => 50],
        'note' => ['class' => NoteComponent::class, 'sort' => 60],
        'terms' => ['class' => TermsComponent::class, 'sort' => 70],
        'privacy' => ['class' => PrivacyComponent::class, 'sort' => 80],
    ];

    /** @var array<string, CheckoutComponent>|null */
    private ?array $instances = null;

    /** @return array<string, CheckoutComponent> all configured components, sorted */
    public function all(): array
    {
        if ($this->instances !== null) {
            return $this->instances;
        }
        $entries = [];
        $position = 0;
        foreach ((array) static::config()->get('components') as $key => $entry) {
            if (is_string($entry)) {
                $entry = ['class' => $entry];
            }
            if (!is_array($entry) || empty($entry['class'])) {
                continue;
            }
            $entries[$key] = [(int) ($entry['sort'] ?? 1000), $position++, $entry['class']];
        }
        uasort($entries, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        $this->instances = [];
        foreach ($entries as $key => [, , $class]) {
            $component = Injector::inst()->create($class);
            if (!$component instanceof CheckoutComponent) {
                throw new LogicException($class . ' is not a ' . CheckoutComponent::class);
            }
            $this->instances[$key] = $component->setKey((string) $key);
        }
        return $this->instances;
    }

    /** @return array<string, CheckoutComponent> the components taking part in this checkout */
    public function active(CheckoutContext $context): array
    {
        return array_filter($this->all(), fn (CheckoutComponent $c) => $c->isActive($context));
    }

    public function get(string $key): ?CheckoutComponent
    {
        return $this->all()[$key] ?? null;
    }

    /** Forget the built components, e.g. after a config change in tests. */
    public function reset(): void
    {
        $this->instances = null;
    }
}
