<?php

namespace Torskint\AutodetectLang\Tests;

use Torskint\AutodetectLang\Dependencies\Country2Locale;

class Country2LocaleTest extends \PHPUnit\Framework\TestCase
{
	public function testLocales(): void
	{
		$this->assertSame(['nl-BE', 'fr-BE', 'de-BE'], Country2Locale::locales('BE'));
		$this->assertSame(['fr-FR'], Country2Locale::locales('fr'));
		$this->assertSame(['en-GB', 'ga-GB', 'cy-GB', 'gd-GB', 'kw-GB'], Country2Locale::locales('UK'));
	}

	public function testUnknownCountryGivesNothing(): void
	{
		$this->assertSame([], Country2Locale::locales('ZZ'));
		$this->assertSame([], Country2Locale::locales(null));
		$this->assertSame([], Country2Locale::locales(''));
		$this->assertSame([], Country2Locale::locales('france'));
	}

	public function testDataFixes(): void
	{
		$this->assertSame(['sq-XK', 'sr-XK'], Country2Locale::locales('XK'), 'Kosovo');
		$this->assertSame(['en', 'af', 'de'], Country2Locale::languages('NA'), "Namibie : 'sf' n'existe pas");
		$this->assertNotContains('srp', Country2Locale::languages('ME'));
	}

	public function testLegacyDoneKeepsV1Format(): void
	{
		$this->assertSame('en_GB,ga_GB,cy_GB,gd_GB,kw_GB', Country2Locale::done('gb'));
		$this->assertSame('fr_FR', Country2Locale::done('FR'));
		$this->assertSame('en_US', Country2Locale::done('ZZ'));
		$this->assertSame('en_GB', Country2Locale::done('EU'));
		$this->assertSame('en_US', Country2Locale::done('AP'));
		$this->assertSame('sr_RS', Country2Locale::done('CS'));
	}

	public function testEveryLanguageCodeIsWellFormed(): void
	{
		foreach ($this->allCountryCodes() as $code) {
			foreach (Country2Locale::languages($code) as $language) {
				$this->assertMatchesRegularExpression('/^[a-z]{2,3}$/', $language, "pays $code");
			}
		}
	}

	public function testEveryCountryOfTheDatabaseIsMapped(): void
	{
		$missing = array_filter($this->allCountryCodes(), function ($code) {
			return !Country2Locale::has($code);
		});

		$this->assertSame([], array_values($missing));
	}

	/**
	 * Codes ISO 3166-1 alpha-2 attribués, plus XK (Kosovo) que GeoLite2 utilise.
	 *
	 * @return string[]
	 */
	private function allCountryCodes(): array
	{
		$codes = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ '
			. 'CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR '
			. 'GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP '
			. 'KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT '
			. 'MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW '
			. 'SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG '
			. 'UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW XK';

		return explode(' ', $codes);
	}
}
