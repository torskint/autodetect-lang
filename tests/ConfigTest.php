<?php

namespace Torskint\AutodetectLang\Tests;

use Torskint\AutodetectLang\Config;
use Torskint\AutodetectLang\Detector;
use Torskint\AutodetectLang\Dependencies\IpAddressLocaleDetector as Ip;

class ConfigTest extends TestCase
{
	public function testDefaults(): void
	{
		$this->assertFalse(Config::behindProxy());
		$this->assertSame('X-Forwarded-For', Config::proxyHeader());
		$this->assertNull(Config::databasePath());
		$this->assertContains('10.0.0.0/8', Config::trustedProxies());
	}

	public function testProxyHeadersIgnoredWhenDisabled(): void
	{
		$this->server(['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => self::IP_FR]);
		$this->assertSame('10.0.0.5', Ip::getIpAddress());
	}

	public function testBehindProxyWithDefaultPrivatePreset(): void
	{
		Detector::configure(['behind_proxy' => true]);

		// Nginx local, load balancer interne, Docker...
		foreach (['127.0.0.1', '10.0.0.5', '172.18.0.2', '192.168.1.1', '::1'] as $proxy) {
			$this->server(['REMOTE_ADDR' => $proxy, 'HTTP_X_FORWARDED_FOR' => self::IP_FR]);
			$this->assertSame(self::IP_FR, Ip::getIpAddress(), "proxy $proxy");
		}

		// Requête directe depuis Internet : en-tête ignoré.
		$this->server(['REMOTE_ADDR' => self::IP_NL, 'HTTP_X_FORWARDED_FOR' => self::IP_FR]);
		$this->assertSame(self::IP_NL, Ip::getIpAddress());
	}

	public function testBehindProxyFalseOverridesTrustedProxies(): void
	{
		Detector::configure(['behind_proxy' => false, 'trusted_proxies' => ['10.0.0.0/8']]);
		$this->server(['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => self::IP_FR]);
		$this->assertSame('10.0.0.5', Ip::getIpAddress());
	}

	public function testCloudflarePreset(): void
	{
		Detector::configure([
			'behind_proxy' => true,
			'trusted_proxies' => ['cloudflare'],
			'proxy_header' => 'CF-Connecting-IP',
		]);
		$this->server(['REMOTE_ADDR' => '172.70.1.1', 'HTTP_CF_CONNECTING_IP' => self::IP_FR]);
		$this->assertSame(['fr'], Detector::detect());

		// Une IP qui n'est pas Cloudflare ne peut pas imposer l'en-tête.
		$this->server(['REMOTE_ADDR' => self::IP_NL]);
		$this->assertSame(self::IP_NL, Ip::getIpAddress());
	}

	public function testTrustAllTakesOnlyTheLastHop(): void
	{
		Detector::configure(['behind_proxy' => true, 'trusted_proxies' => ['*']]);
		$this->server([
			'REMOTE_ADDR' => '34.120.0.1',
			// 8.8.8.8 a pu être inventé par le client ; 2.2.2.2 a été ajouté par le load balancer.
			'HTTP_X_FORWARDED_FOR' => self::IP_US . ', ' . self::IP_FR,
		]);
		$this->assertSame(self::IP_FR, Ip::getIpAddress());
	}

	public function testPresetsCanBeCombinedWithAddresses(): void
	{
		Detector::configure(['behind_proxy' => true, 'trusted_proxies' => ['private', '203.0.113.0/24']]);
		$this->server([
			'REMOTE_ADDR' => '10.0.0.5',
			'HTTP_X_FORWARDED_FOR' => self::IP_NL . ', 203.0.113.9',
		]);
		$this->assertSame(self::IP_NL, Ip::getIpAddress());
	}

	public function testXRealIpHeader(): void
	{
		Detector::configure(['behind_proxy' => true, 'proxy_header' => 'X-Real-IP']);
		$this->server([
			'REMOTE_ADDR' => '127.0.0.1',
			'HTTP_X_REAL_IP' => self::IP_FR,
			'HTTP_X_FORWARDED_FOR' => self::IP_US,
		]);
		$this->assertSame(self::IP_FR, Ip::getIpAddress());
	}

	public function testRfc7239ForwardedHeader(): void
	{
		Detector::configure(['behind_proxy' => true, 'proxy_header' => 'Forwarded']);
		$this->server([
			'REMOTE_ADDR' => '10.0.0.1',
			'HTTP_FORWARDED' => 'for=' . self::IP_US . ', for="' . self::IP_FR . ':4711";proto=https;by=10.0.0.1',
		]);
		$this->assertSame(self::IP_FR, Ip::getIpAddress());

		$this->server(['HTTP_FORWARDED' => 'for="[2001:db8:cafe::17]:4711"']);
		$this->assertSame('2001:db8:cafe::17', Ip::getIpAddress());
	}

	public function testEnvironmentVariables(): void
	{
		$this->env('AUTODETECT_LANG_BEHIND_PROXY', 'true');
		$this->env('AUTODETECT_LANG_TRUSTED_PROXIES', 'cloudflare, 10.0.0.0/8');
		$this->env('AUTODETECT_LANG_PROXY_HEADER', 'X-Real-IP');

		$this->assertTrue(Config::behindProxy());
		$this->assertSame('X-Real-IP', Config::proxyHeader());
		$this->assertContains('104.16.0.0/13', Config::trustedProxies());
		$this->assertContains('10.0.0.0/8', Config::trustedProxies());
		$this->assertNotContains('192.168.0.0/16', Config::trustedProxies());

		$this->server(['REMOTE_ADDR' => '10.2.3.4', 'HTTP_X_REAL_IP' => self::IP_FR]);
		$this->assertSame(['fr-FR'], Ip::detect());
	}

	/**
	 * @dataProvider booleans
	 */
	public function testEnvironmentBooleans(string $raw, bool $expected): void
	{
		$this->env('AUTODETECT_LANG_BEHIND_PROXY', $raw);
		$this->assertSame($expected, Config::behindProxy());
	}

	/**
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public function booleans(): array
	{
		return [
			'true' => ['true', true], '1' => ['1', true], 'yes' => ['yes', true], 'on' => ['ON', true],
			'false' => ['false', false], '0' => ['0', false], 'no' => ['no', false], 'off' => ['off', false],
		];
	}

	public function testEnvironmentFromDotenvArrays(): void
	{
		// Les chargeurs .env (vlucas/phpdotenv, Laravel) remplissent $_ENV / $_SERVER.
		$_ENV['AUTODETECT_LANG_BEHIND_PROXY'] = 'true';
		Config::reset();
		$this->assertTrue(Config::behindProxy());
	}

	public function testInvalidEnvironmentIsIgnoredAndReported(): void
	{
		$this->env('AUTODETECT_LANG_BEHIND_PROXY', 'peut-être');
		$this->env('AUTODETECT_LANG_TRUSTED_PROXIES', 'pas-une-ip');

		$this->assertFalse(Config::behindProxy());
		$this->assertCount(2, Config::errors());

		// La détection continue de fonctionner.
		$this->server(['REMOTE_ADDR' => self::IP_FR]);
		$this->assertSame(['fr'], Detector::detect());
	}

	public function testCodeOverridesEnvironment(): void
	{
		$this->env('AUTODETECT_LANG_BEHIND_PROXY', 'true');
		Detector::configure(['behind_proxy' => false]);
		$this->assertFalse(Config::behindProxy());
	}

	/**
	 * @dataProvider invalidOptions
	 * @param array<string, mixed> $options
	 */
	public function testInvalidOptionsThrow(array $options): void
	{
		$this->expectException(\InvalidArgumentException::class);
		Detector::configure($options);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public function invalidOptions(): array
	{
		return [
			'option inconnue' => [['behind_proxi' => true]],
			'booléen attendu' => [['behind_proxy' => 'yes']],
			'proxy invalide' => [['trusted_proxies' => ['10.0.0.0/33']]],
			'preset inconnu' => [['trusted_proxies' => ['aws']]],
			'en-tête invalide' => [['proxy_header' => 'X Forwarded For']],
			'chemin vide' => [['database_path' => '']],
		];
	}

	public function testSetTrustedProxiesShortcut(): void
	{
		Ip::setTrustedProxies(['10.0.0.0/8']);
		$this->assertTrue(Config::behindProxy());
		$this->assertSame(['10.0.0.0/8'], Config::trustedProxies());

		Ip::setTrustedProxies([]);
		$this->assertFalse(Config::behindProxy());
	}

	public function testDatabasePathChangeInvalidatesCache(): void
	{
		$this->assertSame('FR', Ip::countryCode(self::IP_FR));

		Detector::configure(['database_path' => '/nonexistent.mmdb']);
		$this->assertNull(Ip::countryCode(self::IP_FR));
		$this->assertNotNull(Ip::getLastError());

		Detector::configure(['database_path' => null]);
		$this->assertSame('FR', Ip::countryCode(self::IP_FR));
	}
}
