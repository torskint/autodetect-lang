<?php

namespace Torskint\AutodetectLang\Tests;

use Torskint\AutodetectLang\Dependencies\IpAddressLocaleDetector;

/**
 * Sauvegarde et restaure $_SERVER et l'état statique entre deux tests.
 */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
	/** IP réelles de la base GeoLite2 fournie. */
	const IP_FR = '2.2.2.2';
	const IP_US = '8.8.8.8';
	const IP_NL = '185.97.40.1';

	/** @var array<string, mixed> */
	private $serverBackup;

	protected function setUp(): void
	{
		$this->serverBackup = $_SERVER;
		foreach (array_keys($_SERVER) as $key) {
			if (strpos($key, 'HTTP_') === 0 || $key === 'REMOTE_ADDR') {
				unset($_SERVER[$key]);
			}
		}
		IpAddressLocaleDetector::reset();
	}

	protected function tearDown(): void
	{
		$_SERVER = $this->serverBackup;
		IpAddressLocaleDetector::reset();
	}

	/**
	 * @param array<string, string> $values
	 */
	protected function server(array $values): void
	{
		foreach ($values as $key => $value) {
			$_SERVER[$key] = $value;
		}
	}
}
