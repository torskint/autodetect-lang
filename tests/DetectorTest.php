<?php

namespace Torskint\AutodetectLang\Tests;

use Torskint\AutodetectLang\Detector;
use Torskint\AutodetectLang\Dependencies\IpAddressLocaleDetector;

class DetectorTest extends TestCase
{
	public function testCliWithoutAnythingDoesNotThrow(): void
	{
		$this->assertSame([], Detector::detect());
		$this->assertSame([], Detector::detectLocales());
	}

	public function testMergeBrowserThenIp(): void
	{
		// Bug 3 : le README annonce la fusion des deux sources.
		$this->server(['HTTP_ACCEPT_LANGUAGE' => 'en-US,en;q=0.9', 'REMOTE_ADDR' => self::IP_FR]);
		$this->assertSame(['en-US', 'en', 'fr-FR'], Detector::detectLocales());
		$this->assertSame(['en', 'fr'], Detector::detect());
	}

	public function testFallbackMode(): void
	{
		$this->server(['HTTP_ACCEPT_LANGUAGE' => 'en', 'REMOTE_ADDR' => self::IP_FR]);
		$this->assertSame(['en'], Detector::detect(false));

		unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
		$this->assertSame(['fr'], Detector::detect(false));
	}

	public function testResultIsAList(): void
	{
		// Bug 9 : clés continues, donc un tableau JSON et non un objet.
		$this->server(['HTTP_ACCEPT_LANGUAGE' => 'en,en-US,fr']);
		$this->assertSame('["en","fr"]', json_encode(Detector::detect()));
	}

	public function testDetectReturnsShortCodesLowercase(): void
	{
		$this->server(['HTTP_ACCEPT_LANGUAGE' => 'fr, en;q=0.8, FR-ca;q=0.5']);
		$this->assertSame(['fr', 'en'], Detector::detect());
	}

	public function testLegacyAccessors(): void
	{
		$this->server(['HTTP_ACCEPT_LANGUAGE' => 'de-CH', 'REMOTE_ADDR' => self::IP_US]);
		$this->assertSame(['de-CH'], Detector::HttpAcceptLanguageLocales());
		$this->assertSame(['en-US', 'es-US'], Detector::IpAddressLocales());
	}

	/**
	 * @dataProvider negotiations
	 * @param string[] $supported
	 */
	public function testNegotiate(string $header, string $ip, array $supported, ?string $default, ?string $expected): void
	{
		$this->server(['HTTP_ACCEPT_LANGUAGE' => $header, 'REMOTE_ADDR' => $ip]);
		$this->assertSame($expected, Detector::negotiate($supported, $default));
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string[], 3: string|null, 4: string|null}>
	 */
	public function negotiations(): array
	{
		return [
			'correspondance exacte' => ['pt-BR,en;q=0.5', self::IP_US, ['en', 'pt-BR', 'pt-PT'], null, 'pt-BR'],
			'langue seule' => ['fr-CA', self::IP_US, ['en', 'fr'], null, 'fr'],
			'langue seule vers variante' => ['fr', self::IP_US, ['en-GB', 'fr-FR'], null, 'fr-FR'],
			'préférence du navigateur avant IP' => ['de', self::IP_FR, ['fr', 'de'], null, 'de'],
			'repli sur IP' => ['ja', self::IP_FR, ['en', 'fr'], null, 'fr'],
			'rien ne correspond : défaut' => ['ja', '127.0.0.1', ['en', 'fr'], 'fr', 'fr'],
			'rien ne correspond : première' => ['ja', '127.0.0.1', ['en', 'fr'], null, 'en'],
			'casse et underscore du site' => ['pt-br', '127.0.0.1', ['en', 'pt_BR'], null, 'pt_BR'],
			'q=0 respecté' => ['fr;q=0, en', '127.0.0.1', ['fr', 'en'], null, 'en'],
		];
	}

	public function testNegotiateWithEmptySupported(): void
	{
		$this->assertNull(Detector::negotiate([]));
		$this->assertSame('en', Detector::negotiate([], 'en'));
	}

	public function testBehindTrustedProxy(): void
	{
		IpAddressLocaleDetector::setTrustedProxies(['10.0.0.0/8']);
		$this->server(['REMOTE_ADDR' => '10.1.1.1', 'HTTP_X_FORWARDED_FOR' => self::IP_NL]);
		$this->assertSame('nl', Detector::negotiate(['en', 'nl']));
	}
}
