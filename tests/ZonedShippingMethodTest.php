<?php

namespace SilverShop\Shipping\Tests;

use SilverShop\Shipping\Model\ZonedShippingRate;
use SilverShop\Shipping\Model\ZonedShippingMethod;
use SilverShop\Model\Address;
use SilverShop\Shipping\Model\Zone;
use SilverShop\Shipping\Model\ZoneRegion;

class ZonedShippingMethodTest extends TableShippingMethodTest
{
    protected static $fixture_file = 'ZonedShippingMethod.yml';

    protected $fixtureclass = ZonedShippingMethod::class;

    public function testDefaultRate(): void
    {
        $type = 'address';
        $address = $this->internationaladdress;

        $defaultrate = ZonedShippingRate::create([
            "Rate" => 100,
            "ZoneID" => $this->objFromFixture(Zone::class, "int")->ID
        ]);

        $defaultrate->write();

        $this->addressshipping->Rates()->add($defaultrate);

        $this->assertMatch($type, $this->p0, $address, 100);
        $this->assertMatch($type, $this->p2, $address, 100);
        $this->assertMatch($type, $this->p4, $address, 100);
    }

    public function testNoRateForAddressOutsideEveryZone(): void
    {
        // Without the catch-all region, a country no zone covers matches no zone at all.
        $this->objFromFixture(ZoneRegion::class, 'int')->delete();
        $address = Address::create(['Country' => 'DE', 'City' => 'Berlin', 'PostalCode' => '10115']);

        $this->assertNull(Zone::get_zones_for_address($address));
        $this->assertNull($this->addressshipping->calculateRate($this->p0, $address));
        $this->assertNull($this->addressshipping->CalculatedRate);
    }
}
