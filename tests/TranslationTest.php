<?php

namespace SilverShop\Shipping\Tests;

use SilverShop\Shipping\Admin\ShippingMethodAdmin;
use SilverShop\Shipping\Model\ShippingMethod;
use SilverShop\Shipping\ShippingFrameworkModifier;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\i18n\i18n;

class TranslationTest extends SapphireTest
{
    protected $usesDatabase = false;

    private string $locale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->locale = i18n::get_locale();
    }

    protected function tearDown(): void
    {
        i18n::set_locale($this->locale);
        parent::tearDown();
    }

    public function testTheShippingLineAndModelNamesAreTranslated(): void
    {
        $expected = [
            'nl_NL' => ['Verzending', 'Verzendmethode'],
            'de_DE' => ['Versand', 'Versandart'],
            'fr_FR' => ['Livraison', 'Mode de livraison'],
            'it_IT' => ['Spedizione', 'Metodo di spedizione'],
            'es_ES' => ['Envío', 'Método de envío'],
        ];
        foreach ($expected as $locale => [$line, $method]) {
            i18n::set_locale($locale);
            $this->assertSame($line, ShippingFrameworkModifier::singleton()->i18n_singular_name(), $locale);
            $this->assertSame($method, ShippingMethod::singleton()->i18n_singular_name(), $locale);
            $this->assertSame($line, ShippingMethodAdmin::menu_title(), $locale);
        }
    }

    public function testTheCheckoutTextsAreTranslated(): void
    {
        i18n::set_locale('nl_NL');

        $this->assertSame('Verzendopties', _t('CheckoutStep_ShippingMethod.ShippingOptions', 'Shipping Options'));
    }
}
