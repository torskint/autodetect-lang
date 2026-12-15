<?php

namespace Torskint\AutodetectLang;

/**
 * Configuration du package.
 *
 * Deux façons de la renseigner, la seconde l'emportant sur la première :
 *
 * 1. variables d'environnement (lues une seule fois, au premier usage) :
 *      AUTODETECT_LANG_BEHIND_PROXY=true
 *      AUTODETECT_LANG_TRUSTED_PROXIES=private,cloudflare
 *      AUTODETECT_LANG_PROXY_HEADER=X-Forwarded-For
 *      AUTODETECT_LANG_DATABASE_PATH=/var/lib/GeoIP/GeoLite2-Country.mmdb
 *
 * 2. dans le code, au démarrage de l'application :
 *      Detector::configure([
 *          'behind_proxy'    => true,
 *          'trusted_proxies' => ['private'],
 *          'proxy_header'    => 'X-Forwarded-For',
 *          'database_path'   => '/var/lib/GeoIP/GeoLite2-Country.mmdb',
 *      ]);
 */
final class Config
{
	/** Réseaux internes : Nginx/Apache local, load balancer dans un VPC, Docker, Kubernetes. */
	const PRESET_PRIVATE = 'private';

	/** Plages publiées par Cloudflare (https://www.cloudflare.com/ips/). */
	const PRESET_CLOUDFLARE = 'cloudflare';

	/**
	 * Fait confiance au pair direct, quelle que soit son adresse (PaaS dont
	 * l'adresse du load balancer est inconnue). Seule la dernière IP de
	 * l'en-tête est retenue. À n'utiliser que si l'application n'est PAS
	 * joignable directement, sans passer par le proxy.
	 */
	const TRUST_ALL = '*';

	const ENV_PREFIX = 'AUTODETECT_LANG_';

	const PRESETS = [
		self::PRESET_PRIVATE => [
			'127.0.0.0/8',
			'10.0.0.0/8',
			'172.16.0.0/12',
			'192.168.0.0/16',
			'100.64.0.0/10',
			'169.254.0.0/16',
			'::1/128',
			'fc00::/7',
			'fe80::/10',
		],
		self::PRESET_CLOUDFLARE => [
			'173.245.48.0/20',
			'103.21.244.0/22',
			'103.22.200.0/22',
			'103.31.4.0/22',
			'141.101.64.0/18',
			'108.162.192.0/18',
			'190.93.240.0/20',
			'188.114.96.0/20',
			'197.234.240.0/22',
			'198.41.128.0/17',
			'162.158.0.0/15',
			'104.16.0.0/13',
			'104.24.0.0/14',
			'172.64.0.0/13',
			'131.0.72.0/22',
			'2400:cb00::/32',
			'2606:4700::/32',
			'2803:f800::/32',
			'2405:b500::/32',
			'2405:8100::/32',
			'2a06:98c0::/29',
			'2c0f:f248::/32',
		],
	];

	const DEFAULTS = [
		'behind_proxy' => false,
		'trusted_proxies' => [self::PRESET_PRIVATE],
		'proxy_header' => 'X-Forwarded-For',
		'database_path' => null,
	];

	/** @var array<string, mixed>|null null tant que la configuration n'est pas chargée */
	private static $options;

	/** @var string[] erreurs rencontrées dans les variables d'environnement */
	private static $errors = [];

	/**
	 * Applique des options par-dessus la configuration courante.
	 * Lève InvalidArgumentException pour une option inconnue ou invalide :
	 * une erreur de configuration doit se voir tout de suite.
	 *
	 * @param array<string, mixed> $options
	 */
	public static function set(array $options): void
	{
		self::load();

		foreach ($options as $key => $value) {
			self::$options[$key] = self::validate($key, $value);
		}
	}

	/**
	 * Configuration effective.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array
	{
		self::load();

		return self::$options;
	}

	public static function behindProxy(): bool
	{
		return self::all()['behind_proxy'];
	}

	/**
	 * Plages CIDR des proxys de confiance, presets développés.
	 * Peut contenir Config::TRUST_ALL.
	 *
	 * @return string[]
	 */
	public static function trustedProxies(): array
	{
		$ranges = [];
		foreach (self::all()['trusted_proxies'] as $entry) {
			if (isset(self::PRESETS[$entry])) {
				$ranges = array_merge($ranges, self::PRESETS[$entry]);
			} else {
				$ranges[] = $entry;
			}
		}

		return array_values(array_unique($ranges));
	}

	/** Nom de l'en-tête tel qu'écrit dans la configuration, ex. 'X-Forwarded-For'. */
	public static function proxyHeader(): string
	{
		return self::all()['proxy_header'];
	}

	/** Clé correspondante dans $_SERVER, ex. 'HTTP_X_FORWARDED_FOR'. */
	public static function proxyServerKey(): string
	{
		return 'HTTP_' . strtoupper(str_replace('-', '_', self::proxyHeader()));
	}

	public static function databasePath(): ?string
	{
		return self::all()['database_path'];
	}

	/**
	 * Erreurs trouvées dans les variables d'environnement (ignorées pour ne
	 * pas casser la requête).
	 *
	 * @return string[]
	 */
	public static function errors(): array
	{
		self::load();

		return self::$errors;
	}

	/**
	 * Oublie la configuration : elle sera relue (environnement compris) au
	 * prochain usage.
	 */
	public static function reset(): void
	{
		self::$options = null;
		self::$errors = [];
	}

	private static function load(): void
	{
		if (self::$options !== null) {
			return;
		}

		self::$options = self::DEFAULTS;
		self::$errors = [];

		foreach (array_keys(self::DEFAULTS) as $key) {
			$raw = self::env(self::ENV_PREFIX . strtoupper($key));
			if ($raw === null || trim($raw) === '') {
				continue;
			}

			try {
				self::$options[$key] = self::validate($key, self::castEnv($key, $raw));
			} catch (\InvalidArgumentException $e) {
				self::$errors[] = $e->getMessage();
			}
		}
	}

	/**
	 * @param mixed $value
	 * @return mixed
	 */
	private static function validate(string $key, $value)
	{
		switch ($key) {
			case 'behind_proxy':
				if (!is_bool($value)) {
					throw new \InvalidArgumentException("autodetect-lang : 'behind_proxy' doit être un booléen.");
				}
				return $value;

			case 'trusted_proxies':
				if (is_string($value)) {
					$value = [$value];
				}
				if (!is_array($value)) {
					throw new \InvalidArgumentException("autodetect-lang : 'trusted_proxies' doit être une liste.");
				}
				$value = array_values(array_filter(array_map('trim', $value), 'strlen'));
				foreach ($value as $entry) {
					if (!self::isValidProxyEntry($entry)) {
						throw new \InvalidArgumentException(sprintf(
							"autodetect-lang : proxy de confiance invalide '%s' (IP, plage CIDR, '%s', '%s' ou '%s' attendu).",
							$entry,
							self::PRESET_PRIVATE,
							self::PRESET_CLOUDFLARE,
							self::TRUST_ALL
						));
					}
				}
				return $value;

			case 'proxy_header':
				if (!is_string($value) || !preg_match('/^[A-Za-z0-9-]+$/', trim($value))) {
					throw new \InvalidArgumentException("autodetect-lang : 'proxy_header' doit être un nom d'en-tête HTTP, ex. 'X-Forwarded-For'.");
				}
				return trim($value);

			case 'database_path':
				if ($value !== null && (!is_string($value) || trim($value) === '')) {
					throw new \InvalidArgumentException("autodetect-lang : 'database_path' doit être un chemin de fichier ou null.");
				}
				return $value;
		}

		throw new \InvalidArgumentException(sprintf(
			"autodetect-lang : option inconnue '%s' (options : %s).",
			$key,
			implode(', ', array_keys(self::DEFAULTS))
		));
	}

	private static function isValidProxyEntry(string $entry): bool
	{
		if ($entry === self::TRUST_ALL || isset(self::PRESETS[$entry])) {
			return true;
		}

		$parts = explode('/', $entry, 2);
		$ip = $parts[0];
		if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
			return false;
		}
		if (!isset($parts[1])) {
			return true;
		}

		$max = strpos($ip, ':') !== false ? 128 : 32;

		return ctype_digit($parts[1]) && (int) $parts[1] <= $max;
	}

	/**
	 * @return mixed
	 */
	private static function castEnv(string $key, string $raw)
	{
		$raw = trim($raw);

		switch ($key) {
			case 'behind_proxy':
				$bool = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
				return $bool === null ? $raw : $bool;
			case 'trusted_proxies':
				return explode(',', $raw);
			default:
				return $raw;
		}
	}

	private static function env(string $name): ?string
	{
		$value = getenv($name);
		if ($value === false) {
			$value = $_ENV[$name] ?? $_SERVER[$name] ?? null;
		}

		return is_string($value) ? $value : null;
	}
}
