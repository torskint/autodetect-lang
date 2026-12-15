<?php

namespace Torskint\AutodetectLang;

use Torskint\AutodetectLang\Dependencies\IpAddressLocaleDetector;
use Torskint\AutodetectLang\Dependencies\HttpAcceptLanguageHeaderLocaleDetector;

/**
 * Point d'entrée : combine les préférences du navigateur (Accept-Language)
 * et la géolocalisation de l'IP pour trouver la langue du visiteur.
 *
 * Ordre de priorité : d'abord les langues choisies par le visiteur dans son
 * navigateur, puis celles du pays de son IP.
 */
class Detector
{
	/**
	 * Configure le package (à appeler une fois au démarrage de l'application).
	 *
	 *   Detector::configure([
	 *       // Le site est-il derrière un reverse proxy / load balancer / CDN ?
	 *       'behind_proxy'    => true,
	 *       // Qui est le proxy : 'private' (réseau interne, défaut), 'cloudflare',
	 *       // '*' (n'importe quel pair direct), ou des IP / plages CIDR.
	 *       'trusted_proxies' => ['private'],
	 *       // En-tête portant l'IP du visiteur : 'X-Forwarded-For' (défaut),
	 *       // 'X-Real-IP', 'CF-Connecting-IP', 'Forwarded'...
	 *       'proxy_header'    => 'X-Forwarded-For',
	 *       // Base GeoLite2/GeoIP2 à jour (null = base fournie).
	 *       'database_path'   => null,
	 *   ]);
	 *
	 * Les mêmes réglages peuvent venir des variables d'environnement
	 * AUTODETECT_LANG_BEHIND_PROXY, AUTODETECT_LANG_TRUSTED_PROXIES,
	 * AUTODETECT_LANG_PROXY_HEADER et AUTODETECT_LANG_DATABASE_PATH.
	 *
	 * @param array<string, mixed> $options
	 * @throws \InvalidArgumentException option inconnue ou invalide
	 */
	public static function configure(array $options): void
	{
		Config::set($options);
	}

	/**
	 * Codes de langue ISO 639 du visiteur, du plus probable au moins probable,
	 * sans doublons. Ex. ['fr', 'en', 'nl', 'de'].
	 *
	 * @param bool $merge true : Accept-Language puis IP (par défaut).
	 *                    false : l'IP n'est utilisée que si Accept-Language est vide.
	 * @return string[]
	 */
	public static function detect(bool $merge = true): array
	{
		return self::toLanguages(self::detectLocales($merge));
	}

	/**
	 * Locales BCP 47 complètes du visiteur, sans doublons.
	 * Ex. ['fr-FR', 'fr', 'en-US', 'nl-BE', 'fr-BE'].
	 *
	 * @param bool $merge voir detect()
	 * @return string[]
	 */
	public static function detectLocales(bool $merge = true): array
	{
		$locales = HttpAcceptLanguageHeaderLocaleDetector::detect();

		if ($merge || empty($locales)) {
			$locales = array_merge($locales, IpAddressLocaleDetector::detect());
		}

		return self::unique($locales);
	}

	/**
	 * Choisit, parmi les langues proposées par le site, celle qui convient le
	 * mieux au visiteur.
	 *
	 * Pour chaque langue du visiteur, par ordre de préférence, on cherche
	 * d'abord une correspondance exacte ('fr-CA' = 'fr-CA'), puis sur la langue
	 * seule ('fr-CA' ~ 'fr' ou 'fr-FR').
	 *
	 * @param string[]    $supported langues du site, ex. ['fr', 'en', 'pt-BR']
	 * @param string|null $default   renvoyée si rien ne correspond
	 *                               (par défaut : la première de $supported)
	 * @return string|null la valeur telle qu'écrite dans $supported, ou $default
	 */
	public static function negotiate(array $supported, ?string $default = null): ?string
	{
		$supported = array_values(array_filter($supported, 'is_string'));
		$fallback = $default ?? ($supported[0] ?? null);
		if (empty($supported)) {
			return $fallback;
		}

		return self::match(self::detectLocales(), $supported) ?? $fallback;
	}

	/**
	 * Langues du navigateur uniquement (en-tête Accept-Language).
	 *
	 * @return string[]
	 */
	public static function HttpAcceptLanguageLocales(): array
	{
		return HttpAcceptLanguageHeaderLocaleDetector::detect();
	}

	/**
	 * Langues déduites de l'adresse IP uniquement.
	 *
	 * @return string[]
	 */
	public static function IpAddressLocales(): array
	{
		return IpAddressLocaleDetector::detect();
	}

	/**
	 * Première langue de $supported correspondant à $candidates (dans leur
	 * ordre de préférence), ou null.
	 *
	 * @param string[] $candidates
	 * @param string[] $supported
	 */
	public static function match(array $candidates, array $supported): ?string
	{
		$exact = [];
		$byLanguage = [];
		foreach ($supported as $value) {
			$tag = HttpAcceptLanguageHeaderLocaleDetector::normalizeTag($value);
			if ($tag === null) {
				continue;
			}
			$exact[strtolower($tag)] = $exact[strtolower($tag)] ?? $value;
			$language = self::primaryLanguage($tag);
			$byLanguage[$language] = $byLanguage[$language] ?? $value;
		}

		foreach ($candidates as $candidate) {
			$key = strtolower($candidate);
			if (isset($exact[$key])) {
				return $exact[$key];
			}
			$language = self::primaryLanguage($candidate);
			if (isset($byLanguage[$language])) {
				return $byLanguage[$language];
			}
		}

		return null;
	}

	/**
	 * @param string[] $locales
	 * @return string[]
	 */
	private static function toLanguages(array $locales): array
	{
		return self::unique(array_map([self::class, 'primaryLanguage'], $locales));
	}

	private static function primaryLanguage(string $locale): string
	{
		return strtolower(strtok(str_replace('_', '-', $locale), '-'));
	}

	/**
	 * Supprime les doublons (sans tenir compte de la casse) en gardant le
	 * premier, et renvoie une liste aux clés continues.
	 *
	 * @param string[] $values
	 * @return string[]
	 */
	private static function unique(array $values): array
	{
		$seen = [];
		foreach ($values as $value) {
			$seen[strtolower($value)] = $seen[strtolower($value)] ?? $value;
		}

		return array_values($seen);
	}
}
