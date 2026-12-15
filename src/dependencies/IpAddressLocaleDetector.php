<?php

namespace Torskint\AutodetectLang\Dependencies;

use GeoIp2\Database\Reader;
use Torskint\AutodetectLang\Config;

/**
 * Déduit les langues probables du visiteur à partir du pays de son adresse IP
 * (base GeoLite2 Country de MaxMind).
 *
 * Par défaut, seule REMOTE_ADDR est utilisée : les en-têtes X-Forwarded-For,
 * Client-IP... sont envoyés par le client et donc falsifiables. Derrière un
 * reverse proxy ou un load balancer, activer le mode proxy (voir Config) :
 * Detector::configure(['behind_proxy' => true]) ou la variable
 * d'environnement AUTODETECT_LANG_BEHIND_PROXY=true.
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

	/** @var string|null chemin de la base actuellement ouverte */
	private static $openedPath;

	/** @var Reader|null */
	private static $maxMindDbReader;

	/** @var bool vrai si l'ouverture de la base a échoué (on ne réessaie pas à chaque appel) */
	private static $readerFailed = false;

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

		self::syncDatabasePath();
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

		if (!Config::behindProxy()) {
			return $remote;
		}

		$trusted = Config::trustedProxies();
		$trustAll = in_array(Config::TRUST_ALL, $trusted, true);
		if (!$trustAll && !self::isTrustedProxy($remote, $trusted)) {
			// Requête arrivée sans passer par un proxy connu : son en-tête
			// peut avoir été écrit par le client.
			return $remote;
		}

		$header = $_SERVER[Config::proxyServerKey()] ?? '';
		if (!is_string($header) || trim($header) === '') {
			return $remote;
		}

		// Chaque proxy ajoute l'IP qu'il voit à droite de la liste : on la remonte
		// de droite à gauche et on garde la première IP qui n'est pas un proxy
		// de confiance. Tout ce qui est plus à gauche peut avoir été inventé.
		// Avec '*', seul le pair direct est de confiance : on prend la dernière IP.
		$candidate = $remote;
		foreach (array_reverse(self::parseProxyHeader($header)) as $entry) {
			$ip = self::cleanIp($entry);
			if ($ip === null) {
				break;
			}
			$candidate = $ip;
			if ($trustAll || !self::isTrustedProxy($ip, $trusted)) {
				break;
			}
		}

		return $candidate;
	}

	/**
	 * Entrées d'un en-tête de proxy : X-Forwarded-For ('a, b'), en-têtes à une
	 * seule IP (CF-Connecting-IP, X-Real-IP) ou Forwarded de la RFC 7239
	 * ('for=192.0.2.60;proto=https, for="[2001:db8::1]:4711"').
	 *
	 * @return string[]
	 */
	private static function parseProxyHeader(string $header): array
	{
		$entries = array_slice(explode(',', $header), -20);

		if (strcasecmp(Config::proxyHeader(), 'Forwarded') !== 0) {
			return $entries;
		}

		$result = [];
		foreach ($entries as $entry) {
			$for = '';
			foreach (explode(';', $entry) as $pair) {
				$kv = explode('=', $pair, 2);
				if (count($kv) === 2 && strtolower(trim($kv[0])) === 'for') {
					$for = trim(trim($kv[1]), '"');
				}
			}
			$result[] = $for;
		}

		return $result;
	}

	/**
	 * Raccourci : active le mode proxy avec ces proxys de confiance (IP, CIDR
	 * ou presets 'private', 'cloudflare', '*'). Une liste vide le désactive.
	 * Équivaut à Detector::configure(['behind_proxy' => ..., 'trusted_proxies' => ...]).
	 *
	 * @param string[] $proxies
	 */
	public static function setTrustedProxies(array $proxies): void
	{
		$proxies = array_values(array_filter(array_map('trim', $proxies), 'strlen'));
		$options = ['behind_proxy' => !empty($proxies)];
		if (!empty($proxies)) {
			$options['trusted_proxies'] = $proxies;
		}
		Config::set($options);
	}

	/**
	 * Raccourci pour Detector::configure(['database_path' => $path]) : utilise
	 * une autre base GeoLite2/GeoIP2 Country ou City (par exemple celle tenue
	 * à jour par geoipupdate).
	 */
	public static function setDatabasePath(string $path): void
	{
		Config::set(['database_path' => $path]);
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
		Config::reset();
		self::$openedPath = null;
		self::$maxMindDbReader = null;
		self::$readerFailed = false;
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

	/**
	 * Si la configuration désigne une autre base, ferme l'ancienne et vide le cache.
	 */
	private static function syncDatabasePath(): string
	{
		$path = Config::databasePath() ?? self::MAX_MIND_DB_FILEPATH;
		if ($path !== self::$openedPath) {
			self::$openedPath = $path;
			self::$maxMindDbReader = null;
			self::$readerFailed = false;
			self::$cache = [];
		}

		return $path;
	}

	private static function getMaxMindDbReader(): ?Reader
	{
		$path = self::syncDatabasePath();

		if (self::$maxMindDbReader === null && !self::$readerFailed) {
			try {
				self::$maxMindDbReader = new Reader($path);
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

	/**
	 * @param string[] $trusted
	 */
	private static function isTrustedProxy(string $ip, array $trusted): bool
	{
		foreach ($trusted as $proxy) {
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
