<?php

namespace Torskint\AutodetectLang\Dependencies;

use GeoIp2\Database\Reader;

/**
 * Déduit les langues probables du visiteur à partir du pays de son adresse IP
 * (base GeoLite2 Country de MaxMind).
 *
 * Par défaut, seule REMOTE_ADDR est utilisée : les en-têtes X-Forwarded-For,
 * Client-IP... sont envoyés par le client et donc falsifiables. Derrière un
 * reverse proxy ou un load balancer, déclarer ses adresses avec
 * setTrustedProxies() pour que X-Forwarded-For soit pris en compte.
 */
class IpAddressLocaleDetector
{
	/**
	 * Base GeoLite2 Country fournie avec le package.
	 * À mettre à jour régulièrement : https://dev.maxmind.com/geoip/updating-databases
	 */
	const MAX_MIND_DB_FILEPATH = __DIR__ . '/config/GeoLite2-Country.mmdb';

	/** Nombre maximal d'IP gardées en cache (utile pour les workers longue durée). */
	const CACHE_SIZE = 256;

	/** @var string */
	private static $databasePath = self::MAX_MIND_DB_FILEPATH;

	/** @var Reader|null */
	private static $maxMindDbReader;

	/** @var bool vrai si l'ouverture de la base a échoué (on ne réessaie pas à chaque appel) */
	private static $readerFailed = false;

	/** @var string[] adresses ou plages CIDR des proxys de confiance */
	private static $trustedProxies = [];

	/** @var array<string, string|null> IP -> code pays */
	private static $cache = [];

	/** @var string|null */
	private static $lastError;

	/**
	 * Locales déduites de l'IP du visiteur, ex. ['nl-BE', 'fr-BE', 'de-BE'].
	 * Renvoie [] si l'IP est absente, invalide, privée ou inconnue de la base.
	 *
	 * @return string[]
	 */
	public static function detect(): array
	{
		$ip = self::getIpAddress();

		return $ip === null ? [] : self::detectFromIp($ip);
	}

	/**
	 * Locales associées à une IP donnée.
	 *
	 * @return string[]
	 */
	public static function detectFromIp(string $ip): array
	{
		return Country2Locale::locales(self::countryCode($ip));
	}

	/**
	 * Code pays ISO 3166-1 alpha-2 d'une IP, ou null.
	 * Ne lève jamais d'exception : en cas d'erreur, voir getLastError().
	 */
	public static function countryCode(string $ip): ?string
	{
		$ip = trim($ip);
		if (!self::isPublicIp($ip)) {
			return null;
		}

		if (array_key_exists($ip, self::$cache)) {
			return self::$cache[$ip];
		}

		$code = self::lookup($ip);

		if (count(self::$cache) >= self::CACHE_SIZE) {
			array_shift(self::$cache);
		}
		self::$cache[$ip] = $code;

		return $code;
	}

	/**
	 * IP du visiteur, en tenant compte des proxys de confiance, ou null.
	 */
	public static function getIpAddress(): ?string
	{
		$remote = self::cleanIp($_SERVER['REMOTE_ADDR'] ?? null);
		if ($remote === null) {
			return null;
		}

		if (empty(self::$trustedProxies) || !self::isTrustedProxy($remote)) {
			return $remote;
		}

		$forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
		if (!is_string($forwarded) || $forwarded === '') {
			return $remote;
		}

		// Chaque proxy ajoute l'IP qu'il voit à droite de la liste : on la remonte
		// de droite à gauche et on garde la première IP qui n'est pas un proxy
		// de confiance. Tout ce qui est plus à gauche peut avoir été inventé.
		$chain = array_reverse(explode(',', $forwarded));
		$candidate = $remote;
		foreach ($chain as $entry) {
			$ip = self::cleanIp($entry);
			if ($ip === null) {
				break;
			}
			$candidate = $ip;
			if (!self::isTrustedProxy($ip)) {
				break;
			}
		}

		return $candidate;
	}

	/**
	 * Déclare les proxys dont on accepte l'en-tête X-Forwarded-For.
	 * Accepte des IP ou des plages CIDR, IPv4 et IPv6 :
	 * ['10.0.0.0/8', '172.16.0.0/12', '2001:db8::/32', '203.0.113.7'].
	 *
	 * @param string[] $proxies
	 */
	public static function setTrustedProxies(array $proxies): void
	{
		self::$trustedProxies = array_values(array_filter(array_map('trim', $proxies)));
	}

	/**
	 * Utilise une autre base GeoLite2/GeoIP2 Country ou City (par exemple
	 * celle tenue à jour par geoipupdate).
	 */
	public static function setDatabasePath(string $path): void
	{
		self::$databasePath = $path;
		self::$maxMindDbReader = null;
		self::$readerFailed = false;
		self::$cache = [];
	}

	/**
	 * Dernière erreur rencontrée (base introuvable ou corrompue...), ou null.
	 */
	public static function getLastError(): ?string
	{
		return self::$lastError;
	}

	/**
	 * Remet l'état à zéro (cache, erreur, configuration). Utile pour les tests
	 * et les workers longue durée.
	 */
	public static function reset(): void
	{
		self::$databasePath = self::MAX_MIND_DB_FILEPATH;
		self::$maxMindDbReader = null;
		self::$readerFailed = false;
		self::$trustedProxies = [];
		self::$cache = [];
		self::$lastError = null;
	}

	private static function lookup(string $ip): ?string
	{
		$reader = self::getMaxMindDbReader();
		if ($reader === null) {
			return null;
		}

		try {
			$record = $reader->country($ip);
		} catch (\GeoIp2\Exception\AddressNotFoundException $e) {
			return null;
		} catch (\Exception $e) {
			self::$lastError = $e->getMessage();
			return null;
		}

		// Certaines plages (satellites, réseaux anycast...) n'ont que le pays
		// d'enregistrement.
		$code = $record->country->isoCode ?: $record->registeredCountry->isoCode;

		return $code ?: null;
	}

	private static function getMaxMindDbReader(): ?Reader
	{
		if (self::$maxMindDbReader === null && !self::$readerFailed) {
			try {
				self::$maxMindDbReader = new Reader(self::$databasePath);
			} catch (\Exception $e) {
				self::$readerFailed = true;
				self::$lastError = $e->getMessage();
			}
		}

		return self::$maxMindDbReader;
	}

	/**
	 * Valide une IP venant d'un en-tête, en retirant crochets et port éventuels
	 * ('[2001:db8::1]:443', '203.0.113.7:8080').
	 *
	 * @param mixed $value
	 */
	private static function cleanIp($value): ?string
	{
		if (!is_string($value)) {
			return null;
		}

		$ip = trim($value);
		if (preg_match('/^\[([^\]]+)\](?::\d+)?$/', $ip, $m)) {
			$ip = $m[1];
		} elseif (preg_match('/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $ip, $m)) {
			$ip = $m[1];
		}

		return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null;
	}

	private static function isPublicIp(string $ip): bool
	{
		return filter_var(
			$ip,
			FILTER_VALIDATE_IP,
			FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
		) !== false;
	}

	private static function isTrustedProxy(string $ip): bool
	{
		foreach (self::$trustedProxies as $proxy) {
			if (self::ipInRange($ip, $proxy)) {
				return true;
			}
		}

		return false;
	}

	private static function ipInRange(string $ip, string $range): bool
	{
		$parts = explode('/', $range, 2);
		$subnet = @inet_pton($parts[0]);
		$address = @inet_pton($ip);
		if ($subnet === false || $address === false || strlen($subnet) !== strlen($address)) {
			return false;
		}

		$maxBits = strlen($address) * 8;
		$bits = isset($parts[1]) && ctype_digit($parts[1]) ? (int) $parts[1] : $maxBits;
		if ($bits > $maxBits) {
			return false;
		}

		$fullBytes = intdiv($bits, 8);
		if (substr($address, 0, $fullBytes) !== substr($subnet, 0, $fullBytes)) {
			return false;
		}

		$remainingBits = $bits % 8;
		if ($remainingBits === 0) {
			return true;
		}

		$mask = (0xFF << (8 - $remainingBits)) & 0xFF;

		return (ord($address[$fullBytes]) & $mask) === (ord($subnet[$fullBytes]) & $mask);
	}
}
