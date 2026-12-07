<?php

namespace Atwx\Checkout\Tests\Unit;

use Atwx\Checkout\Model\Address;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;

class AddressTest extends SapphireTest
{
    public function testFromDataReadsPrefixedFieldsAndDefaultsCountry(): void
    {
        $address = Address::fromData([
            'BillingFirstName' => ' Erika ',
            'BillingSurname' => 'Muster',
            'BillingStreet' => 'Bismarckstr. 32',
            'BillingPostalCode' => '35037',
            'BillingCity' => 'Marburg',
            'ShippingCity' => 'Kassel',
        ], 'Billing');

        $this->assertSame('Erika', $address->FirstName);
        $this->assertSame('Marburg', $address->City);
        $this->assertSame('DE', $address->Country);
        $this->assertSame('Erika Muster', $address->getName());
    }

    public function testDomesticAddressOmitsCountry(): void
    {
        $address = Address::create(['FirstName' => 'Erika', 'Surname' => 'Muster', 'Street' => 'Weg 1', 'PostalCode' => '35037', 'City' => 'Marburg', 'Country' => 'DE']);
        $this->assertSame(['Erika Muster', 'Weg 1', '35037 Marburg'], $address->getLines());
    }

    public function testCountryIsShownWhenSeveralAreAllowed(): void
    {
        Config::modify()->set(Address::class, 'allowed_countries', ['DE', 'AT']);
        $address = Address::create(['FirstName' => 'Erika', 'Surname' => 'Muster', 'Street' => 'Weg 1', 'PostalCode' => '1010', 'City' => 'Wien', 'Country' => 'AT']);
        $lines = $address->getLines();
        $this->assertCount(4, $lines);
        $this->assertNotSame('', end($lines));
        $this->assertArrayHasKey('AT', Address::countryOptions());
    }

    public function testFormattedEscapesHtml(): void
    {
        $address = Address::create(['Company' => '<b>ACME</b>', 'FirstName' => 'A', 'Surname' => 'B']);
        $html = (string) $address->Formatted()->getValue();
        $this->assertStringContainsString('&lt;b&gt;ACME&lt;/b&gt;<br>A B', $html);
    }
}
