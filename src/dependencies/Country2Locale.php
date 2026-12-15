<?php

namespace Torskint\AutodetectLang\Dependencies;

/**
 * Langues parlées par pays (ISO 3166-1 alpha-2 -> codes ISO 639).
 * La première langue de chaque liste est la langue principale du pays.
 */
class Country2Locale
{
	/**
	 * Anciens codes ou codes non standard renvoyés par certaines bases GeoIP.
	 */
	private const ALIASES = [
		'uk' => 'gb',
		'cs' => 'rs',
	];

	/**
	 * Locales BCP 47 d'un pays, langue principale en premier.
	 * Exemple : 'BE' => ['nl-BE', 'fr-BE', 'de-BE'].
	 * Renvoie [] si le code pays est inconnu ou vide.
	 *
	 * @param string|null $countryCode
	 * @return string[]
	 */
	public static function locales($countryCode): array
	{
		$code = self::normalizeCode($countryCode);
		if ($code === null || !isset(self::$locales[$code])) {
			return [];
		}

		$region = strtoupper($code);
		$result = [];
		foreach (self::$locales[$code] as $language) {
			$result[] = $language . '-' . $region;
		}

		return $result;
	}

	/**
	 * Codes ISO 639 des langues d'un pays, langue principale en premier.
	 *
	 * @param string|null $countryCode
	 * @return string[]
	 */
	public static function languages($countryCode): array
	{
		$code = self::normalizeCode($countryCode);

		return ($code !== null && isset(self::$locales[$code])) ? self::$locales[$code] : [];
	}

	/**
	 * Indique si un code pays est connu de la table.
	 *
	 * @param string|null $countryCode
	 */
	public static function has($countryCode): bool
	{
		$code = self::normalizeCode($countryCode);

		return $code !== null && isset(self::$locales[$code]);
	}

	/**
	 * Ancienne API (v1.0) : chaîne de locales séparées par des virgules,
	 * au format 'en_GB,ga_GB', et 'en_US' si le pays est inconnu.
	 *
	 * @deprecated depuis 1.1, utiliser Country2Locale::locales()
	 * @param string|null $code
	 * @return string
	 */
	public static function done($code)
	{
		// Codes continentaux de l'ancienne base GeoIP (comportement v1.0).
		$legacy = ['eu' => 'en_GB', 'ap' => 'en_US'];
		if (is_string($code) && isset($legacy[strtolower($code)])) {
			return $legacy[strtolower($code)];
		}

		$locales = self::locales($code);
		if (empty($locales)) {
			return 'en_US';
		}

		return str_replace('-', '_', implode(',', $locales));
	}

	/**
	 * @param string|null $countryCode
	 */
	private static function normalizeCode($countryCode): ?string
	{
		if (!is_string($countryCode)) {
			return null;
		}

		$code = strtolower(trim($countryCode));
		if (isset(self::ALIASES[$code])) {
			$code = self::ALIASES[$code];
		}

		return preg_match('/^[a-z]{2}$/', $code) ? $code : null;
	}

	/**
	 * @var array<string, string[]>
	 */
	private static $locales = [
		'ad' => ['ca'],
		'ae' => ['ar'],
		'af' => ['fa', 'ps'],
		'ag' => ['en'],
		'ai' => ['en'],
		'al' => ['sq'],
		'am' => ['hy'],
		'an' => ['nl', 'en'],
		'ao' => ['pt'],
		'aq' => ['en'],
		'ar' => ['es'],
		'as' => ['en', 'sm'],
		'at' => ['de'],
		'au' => ['en'],
		'aw' => ['nl', 'pap'],
		'ax' => ['sv'],
		'az' => ['az'],
		'ba' => ['bs', 'hr', 'sr'],
		'bb' => ['en'],
		'bd' => ['bn'],
		'be' => ['nl', 'fr', 'de'],
		'bf' => ['fr'],
		'bg' => ['bg'],
		'bh' => ['ar'],
		'bi' => ['fr'],
		'bj' => ['fr'],
		'bl' => ['fr'],
		'bm' => ['en'],
		'bn' => ['ms'],
		'bo' => ['es', 'qu', 'ay'],
		'bq' => ['nl', 'en'],
		'br' => ['pt'],
		'bs' => ['en'],
		'bt' => ['dz'],
		'bv' => ['no'],
		'bw' => ['en', 'tn'],
		'by' => ['be', 'ru'],
		'bz' => ['en'],
		'ca' => ['en', 'fr'],
		'cc' => ['en'],
		'cd' => ['fr'],
		'cf' => ['fr'],
		'cg' => ['fr'],
		'ch' => ['de', 'fr', 'it', 'rm'],
		'ci' => ['fr'],
		'ck' => ['en', 'rar'],
		'cl' => ['es'],
		'cm' => ['fr', 'en'],
		'cn' => ['zh'],
		'co' => ['es'],
		'cr' => ['es'],
		'cu' => ['es'],
		'cv' => ['pt'],
		'cw' => ['nl'],
		'cx' => ['en'],
		'cy' => ['el', 'tr'],
		'cz' => ['cs'],
		'de' => ['de'],
		'dj' => ['fr', 'ar', 'so'],
		'dk' => ['da'],
		'dm' => ['en'],
		'do' => ['es'],
		'dz' => ['ar'],
		'ec' => ['es'],
		'ee' => ['et'],
		'eg' => ['ar'],
		'eh' => ['ar', 'es', 'fr'],
		'er' => ['ti', 'ar', 'en'],
		'es' => ['es', 'ast', 'ca', 'eu', 'gl'],
		'et' => ['am', 'om'],
		'fi' => ['fi', 'sv', 'se'],
		'fj' => ['en'],
		'fk' => ['en'],
		'fm' => ['en'],
		'fo' => ['fo'],
		'fr' => ['fr'],
		'ga' => ['fr'],
		'gb' => ['en', 'ga', 'cy', 'gd', 'kw'],
		'gd' => ['en'],
		'ge' => ['ka'],
		'gf' => ['fr'],
		'gg' => ['en'],
		'gh' => ['en'],
		'gi' => ['en'],
		'gl' => ['kl', 'da'],
		'gm' => ['en'],
		'gn' => ['fr'],
		'gp' => ['fr'],
		'gq' => ['es', 'fr', 'pt'],
		'gr' => ['el'],
		'gs' => ['en'],
		'gt' => ['es'],
		'gu' => ['en', 'ch'],
		'gw' => ['pt'],
		'gy' => ['en'],
		'hk' => ['zh', 'en'],
		'hm' => ['en'],
		'hn' => ['es'],
		'hr' => ['hr'],
		'ht' => ['fr', 'ht'],
		'hu' => ['hu'],
		'id' => ['id'],
		'ie' => ['en', 'ga'],
		'il' => ['he'],
		'im' => ['en'],
		'in' => ['hi', 'en'],
		'io' => ['en'],
		'iq' => ['ar', 'ku'],
		'ir' => ['fa'],
		'is' => ['is'],
		'it' => ['it', 'de', 'fr'],
		'je' => ['en'],
		'jm' => ['en'],
		'jo' => ['ar'],
		'jp' => ['ja'],
		'ke' => ['sw', 'en'],
		'kg' => ['ky', 'ru'],
		'kh' => ['km'],
		'ki' => ['en'],
		'km' => ['ar', 'fr'],
		'kn' => ['en'],
		'kp' => ['ko'],
		'kr' => ['ko', 'en'],
		'kw' => ['ar'],
		'ky' => ['en'],
		'kz' => ['kk', 'ru'],
		'la' => ['lo'],
		'lb' => ['ar', 'fr'],
		'lc' => ['en'],
		'li' => ['de'],
		'lk' => ['si', 'ta'],
		'lr' => ['en'],
		'ls' => ['en', 'st'],
		'lt' => ['lt'],
		'lu' => ['lb', 'fr', 'de'],
		'lv' => ['lv'],
		'ly' => ['ar'],
		'ma' => ['ar'],
		'mc' => ['fr'],
		'md' => ['ru', 'uk', 'ro'],
		'me' => ['sr', 'sq', 'bs', 'hr'],
		'mf' => ['fr'],
		'mg' => ['mg', 'fr'],
		'mh' => ['en', 'mh'],
		'mk' => ['mk'],
		'ml' => ['fr'],
		'mm' => ['my'],
		'mn' => ['mn'],
		'mo' => ['zh', 'en', 'pt'],
		'mp' => ['ch'],
		'mq' => ['fr'],
		'mr' => ['ar', 'fr'],
		'ms' => ['en'],
		'mt' => ['mt', 'en'],
		'mu' => ['mfe', 'fr', 'en'],
		'mv' => ['dv'],
		'mw' => ['en', 'ny'],
		'mx' => ['es'],
		'my' => ['ms', 'zh', 'en'],
		'mz' => ['pt'],
		'na' => ['en', 'af', 'de'],
		'nc' => ['fr'],
		'ne' => ['fr'],
		'nf' => ['en', 'pih'],
		'ng' => ['en'],
		'ni' => ['es'],
		'nl' => ['nl'],
		'no' => ['nb', 'nn', 'no', 'se'],
		'np' => ['ne'],
		'nr' => ['na', 'en'],
		'nu' => ['niu', 'en'],
		'nz' => ['en', 'mi'],
		'om' => ['ar'],
		'pa' => ['es'],
		'pe' => ['es'],
		'pf' => ['fr'],
		'pg' => ['en', 'tpi', 'ho'],
		'ph' => ['en', 'tl'],
		'pk' => ['en', 'ur'],
		'pl' => ['pl'],
		'pm' => ['fr'],
		'pn' => ['en', 'pih'],
		'pr' => ['es', 'en'],
		'ps' => ['ar', 'he'],
		'pt' => ['pt'],
		'pw' => ['en', 'pau', 'ja', 'sov', 'tox'],
		'py' => ['es', 'gn'],
		'qa' => ['ar'],
		're' => ['fr'],
		'ro' => ['ro'],
		'rs' => ['sr'],
		'ru' => ['ru'],
		'rw' => ['rw', 'fr', 'en'],
		'sa' => ['ar'],
		'sb' => ['en'],
		'sc' => ['fr', 'en', 'crs'],
		'sd' => ['ar', 'en'],
		'se' => ['sv'],
		'sg' => ['en', 'ms', 'zh', 'ta'],
		'sh' => ['en'],
		'si' => ['sl'],
		'sj' => ['no'],
		'sk' => ['sk'],
		'sl' => ['en'],
		'sm' => ['it'],
		'sn' => ['fr'],
		'so' => ['so', 'ar'],
		'sr' => ['nl'],
		'ss' => ['en'],
		'st' => ['pt'],
		'sv' => ['es'],
		'sx' => ['nl', 'en'],
		'sy' => ['ar'],
		'sz' => ['en', 'ss'],
		'tc' => ['en'],
		'td' => ['fr', 'ar'],
		'tf' => ['fr'],
		'tg' => ['fr'],
		'th' => ['th'],
		'tj' => ['tg', 'ru'],
		'tk' => ['tkl', 'en', 'sm'],
		'tl' => ['pt', 'tet'],
		'tm' => ['tk'],
		'tn' => ['ar'],
		'to' => ['en'],
		'tr' => ['tr'],
		'tt' => ['en'],
		'tv' => ['en'],
		'tw' => ['zh'],
		'tz' => ['sw', 'en'],
		'ua' => ['uk'],
		'ug' => ['en', 'sw'],
		'um' => ['en'],
		'us' => ['en', 'es'],
		'uy' => ['es'],
		'uz' => ['uz', 'kaa'],
		'va' => ['it'],
		'vc' => ['en'],
		've' => ['es'],
		'vg' => ['en'],
		'vi' => ['en'],
		'vn' => ['vi'],
		'vu' => ['bi', 'en', 'fr'],
		'wf' => ['fr'],
		'ws' => ['sm', 'en'],
		'xk' => ['sq', 'sr'],
		'ye' => ['ar'],
		'yt' => ['fr'],
		'za' => ['zu', 'xh', 'af', 'st', 'tn', 'en'],
		'zm' => ['en'],
		'zw' => ['en', 'sn', 'nd'],
	];
}
