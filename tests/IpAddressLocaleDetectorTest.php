<?php

namespace Torskint\AutodetectLang\Tests;

use Torskint\AutodetectLang\Dependencies\IpAddressLocaleDetector as Ip;

class IpAddressLocaleDetectorTest extends TestCase
{
	public function testNoIpAtAllDoesNotThrow(): void
	{
		// Bug 1 : en CLI, l'ancienne version levait une InvalidArgumentException.
		$this->assertSame([], Ip::detect());
		$this->assertNull(Ip::getIpAddress());
	}

	public function testRemoteAddr(): void
	{
		$this->server(['REMOTE_ADDR' => self::IP_FR]);
		$this->assertSame(['fr-FR'], Ip::detect());
	}

	public function testRegionalDefaultsFromRealDatabase(): void
	{
		$this->assertSame(['en-US', 'es-US'], Ip::detectFromIp(self::IP_US));
		$this->assertSame(['nl-NL'], Ip::detectFromIp(self::IP_NL));
	}

	/**
	 * @dataProvider invalidIps
	 */
	public function testInvalidOrPrivateIpGivesNothing(string $ip): void
	{
		$this->server(['REMOTE_ADDR' => $ip]);
		$this->assertSame([], Ip::detect());
		$this->assertNull(Ip::getLastError());
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public function invalidIps(): array
	{
		return [
			'texte' => ['garbage'],
			'UNKNOWN' => ['UNKNOWN'],
			'liste' => ['2.2.2.2, 10.0.0.1'],
			'loopback' => ['127.0.0.1'],
			'privée' => ['10.1.2.3'],
			'privée 192.168' => ['192.168.1.10'],
			'IPv6 loopback' => ['::1'],
			'vide' => [''],
		];
	}

	public function testSpoofedHeadersAreIgnoredByDefault(): void
	{
		// Bug 2 : un client ne doit pas pouvoir choisir son pays.
		$this->server([
			'REMOTE_ADDR' => self::IP_FR,
			'HTTP_X_FORWARDED_FOR' => self::IP_US,
			'HTTP_CLIENT_IP' => self::IP_US,
			'HTTP_FORWARDED' => 'for=' . self::IP_US,
		]);
		$this->assertSame(self::IP_FR, Ip::getIpAddress());
		$this->assertSame(['fr-FR'], Ip::detect());
	}

	public function testForwardedForBehindTrustedProxy(): void
	{
		Ip::setTrustedProxies(['10.0.0.0/8']);
		$this->server([
			'REMOTE_ADDR' => '10.0.0.5',
			'HTTP_X_FORWARDED_FOR' => self::IP_FR,
		]);
		$this->assertSame(self::IP_FR, Ip::getIpAddress());
		$this->assertSame(['fr-FR'], Ip::detect());
	}

	public function testForwardedForChainTakesFirstUntrustedFromTheRight(): void
	{
		Ip::setTrustedProxies(['10.0.0.0/8', '203.0.113.7']);
		$this->server([
			'REMOTE_ADDR' => '10.0.0.5',
			// 8.8.8.8 a été ajouté par le client (falsifiable), 2.2.2.2 par le premier proxy.
			'HTTP_X_FORWARDED_FOR' => self::IP_US . ', ' . self::IP_FR . ', 203.0.113.7',
		]);
		$this->assertSame(self::IP_FR, Ip::getIpAddress());
	}

	public function testForwardedForWithPortsAndIpv6Brackets(): void
	{
		Ip::setTrustedProxies(['10.0.0.1']);
		$this->server(['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '2.2.2.2:51234']);
		$this->assertSame(self::IP_FR, Ip::getIpAddress());

		$this->server(['HTTP_X_FORWARDED_FOR' => '[2001:db8::1]:443']);
		$this->assertSame('2001:db8::1', Ip::getIpAddress());
	}

	public function testForwardedForFromUntrustedRemoteIsIgnored(): void
	{
		Ip::setTrustedProxies(['10.0.0.0/8']);
		$this->server(['REMOTE_ADDR' => self::IP_NL, 'HTTP_X_FORWARDED_FOR' => self::IP_FR]);
		$this->assertSame(self::IP_NL, Ip::getIpAddress());
	}

	public function testGarbageForwardedForFallsBackToProxy(): void
	{
		Ip::setTrustedProxies(['10.0.0.0/8']);
		$this->server(['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => 'garbage']);
		$this->assertSame('10.0.0.5', Ip::getIpAddress());
		$this->assertSame([], Ip::detect());
	}

	public function testIpv6TrustedRange(): void
	{
		Ip::setTrustedProxies(['2001:db8::/32']);
		$this->server(['REMOTE_ADDR' => '2001:db8:abcd::1', 'HTTP_X_FORWARDED_FOR' => self::IP_FR]);
		$this->assertSame(self::IP_FR, Ip::getIpAddress());
	}

	public function testMissingDatabaseDoesNotThrow(): void
	{
		Ip::setDatabasePath('/nonexistent/GeoLite2-Country.mmdb');
		$this->assertSame([], Ip::detectFromIp(self::IP_FR));
		$this->assertNotNull(Ip::getLastError());
	}

	public function testCorruptDatabaseDoesNotThrow(): void
	{
		$file = tempnam(sys_get_temp_dir(), 'mmdb');
		file_put_contents($file, 'not a database');
		try {
			Ip::setDatabasePath($file);
			$this->assertSame([], Ip::detectFromIp(self::IP_FR));
			$this->assertNotNull(Ip::getLastError());
		} finally {
			unlink($file);
		}
	}

	public function testLookupsAreCached(): void
	{
		$this->assertSame('FR', Ip::countryCode(self::IP_FR));
		// La base n'est plus lisible, mais le résultat est en cache.
		$property = new \ReflectionProperty(Ip::class, 'maxMindDbReader');
		$property->setAccessible(true);
		$property->setValue(null, null);
		$failed = new \ReflectionProperty(Ip::class, 'readerFailed');
		$failed->setAccessible(true);
		$failed->setValue(null, true);

		$this->assertSame('FR', Ip::countryCode(self::IP_FR));
	}
}
