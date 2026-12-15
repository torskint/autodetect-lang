<?php

namespace Torskint\AutodetectLang\Dependencies;

/**
 * Lit l'en-tête HTTP Accept-Language (RFC 9110, section 12.5.4) et renvoie
 * les langues du visiteur, de la plus préférée à la moins préférée.
 */
class HttpAcceptLanguageHeaderLocaleDetector
{
	const HTTP_ACCEPT_LANGUAGE_HEADER_KEY = 'HTTP_ACCEPT_LANGUAGE';

	/** Au-delà, l'en-tête est tronqué (protection contre les en-têtes géants). */
	const MAX_HEADER_LENGTH = 1024;

	/** Nombre maximal d'entrées prises en compte. */
	const MAX_ENTRIES = 32;

	/**
	 * Langues de l'en-tête Accept-Language de la requête courante.
	 *
	 * @return string[] balises BCP 47 normalisées, ex. ['fr-FR', 'fr', 'en']
	 */
	public static function detect(): array
	{
		$header = $_SERVER[self::HTTP_ACCEPT_LANGUAGE_HEADER_KEY] ?? null;

		return self::parse(is_string($header) ? $header : null);
	}

	/**
	 * Analyse une valeur d'en-tête Accept-Language.
	 *
	 * - les entrées avec q=0 (langue refusée) sont exclues ;
	 * - '*' est ignoré : ce n'est pas une langue ;
	 * - 'fr_fr' devient 'fr-FR', 'zh-hant-tw' devient 'zh-Hant-TW' ;
	 * - les balises invalides sont ignorées sans warning ;
	 * - à poids égal, l'ordre de l'en-tête est conservé.
	 *
	 * @param string|null $header
	 * @return string[]
	 */
	public static function parse($header): array
	{
		if (!is_string($header)) {
			return [];
		}

		if (strlen($header) > self::MAX_HEADER_LENGTH) {
			$header = substr($header, 0, self::MAX_HEADER_LENGTH);
			// La dernière entrée a pu être coupée au milieu : on l'écarte.
			$lastComma = strrpos($header, ',');
			$header = $lastComma === false ? '' : substr($header, 0, $lastComma);
		}

		$header = trim($header);
		if ($header === '') {
			return [];
		}

		$entries = array_slice(explode(',', $header), 0, self::MAX_ENTRIES);

		/** @var array<string, array{tag: string, q: float, pos: int}> $weighted */
		$weighted = [];
		foreach ($entries as $position => $entry) {
			$parts = explode(';', $entry);
			$tag = self::normalizeTag(array_shift($parts));
			if ($tag === null) {
				continue;
			}

			$q = self::parseWeight($parts);
			if ($q <= 0.0) {
				continue;
			}

			$key = strtolower($tag);
			if (!isset($weighted[$key]) || $weighted[$key]['q'] < $q) {
				$weighted[$key] = [
					'tag' => $tag,
					'q' => $q,
					'pos' => isset($weighted[$key]) ? $weighted[$key]['pos'] : $position,
				];
			}
		}

		$weighted = array_values($weighted);
		usort($weighted, static function (array $a, array $b): int {
			return [$b['q'], $a['pos']] <=> [$a['q'], $b['pos']];
		});

		return array_column($weighted, 'tag');
	}

	/**
	 * Extrait le poids q des paramètres d'une entrée.
	 * Sans q, ou avec un q illisible, le poids vaut 1.0. Il est borné à [0, 1].
	 *
	 * @param string[] $params
	 */
	private static function parseWeight(array $params): float
	{
		foreach ($params as $param) {
			$pair = explode('=', $param, 2);
			if (strtolower(trim($pair[0])) !== 'q') {
				continue;
			}

			$value = isset($pair[1]) ? trim($pair[1]) : '';
			if (!is_numeric($value)) {
				return 1.0;
			}

			return max(0.0, min(1.0, (float) $value));
		}

		return 1.0;
	}

	/**
	 * Valide et normalise une balise de langue BCP 47.
	 * Renvoie null si ce n'est pas une balise exploitable.
	 */
	public static function normalizeTag($tag): ?string
	{
		if (!is_string($tag)) {
			return null;
		}

		$tag = str_replace('_', '-', trim($tag));
		if (!preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{1,8})*$/', $tag)) {
			return null;
		}

		$subtags = explode('-', strtolower($tag));
		$count = count($subtags);
		for ($i = 1; $i < $count; $i++) {
			$length = strlen($subtags[$i]);
			if ($length === 1) {
				// Extension ou usage privé (ex. 'x-...') : le reste est laissé tel quel.
				break;
			}
			if ($length === 4 && ctype_alpha($subtags[$i])) {
				$subtags[$i] = ucfirst($subtags[$i]); // script : Hant, Latn...
			} elseif ($length === 2 && ctype_alpha($subtags[$i])) {
				$subtags[$i] = strtoupper($subtags[$i]); // région : FR, US...
			}
		}

		return implode('-', $subtags);
	}
}
