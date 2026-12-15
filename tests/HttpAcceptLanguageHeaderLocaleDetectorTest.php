<?php

namespace Torskint\AutodetectLang\Tests;

use Torskint\AutodetectLang\Dependencies\HttpAcceptLanguageHeaderLocaleDetector as Parser;

class HttpAcceptLanguageHeaderLocaleDetectorTest extends TestCase
{
	/**
	 * @dataProvider headers
	 * @param string[] $expected
	 */
	public function testParse(?string $header, array $expected): void
	{
		$this->assertSame($expected, Parser::parse($header));
	}

	/**
	 * @return array<string, array{0: string|null, 1: string[]}>
	 */
	public function headers(): array
	{
		return [
			'absent' => [null, []],
			'vide' => ['', []],
			'espaces seuls' => ['   ', []],
			'en-tête navigateur classique' => ['fr-FR,fr;q=0.9,en-US;q=0.8,en;q=0.7', ['fr-FR', 'fr', 'en-US', 'en']],
			'tri par poids' => ['en;q=0.5,de,fr;q=0.8', ['de', 'fr', 'en']],
			'espaces après la virgule (bug 4)' => ['fr, en;q=0.8', ['fr', 'en']],
			'espaces autour du point-virgule (bug 4)' => ['en ; q=0.5, de;Q=0.9', ['de', 'en']],
			'q=0 exclu (bug 5)' => ['en;q=0, fr', ['fr']],
			'q=0.000 exclu (bug 5)' => ['en;q=0.000, fr;q=0.1', ['fr']],
			'paramètres supplémentaires (bug 6)' => ['zh-Hant-TW,de;q=0.9;level=1', ['zh-Hant-TW', 'de']],
			'paramètre avant q (bug 6)' => ['de;level=1;q=0.2,fr;q=0.5', ['fr', 'de']],
			'q sans valeur (bug 7)' => ['en;q', ['en']],
			'q non numérique (bug 7)' => ['en;q=abc,fr;q=0.5', ['en', 'fr']],
			'q hors bornes' => ['en;q=5,fr;q=-1', ['en']],
			'joker ignoré (bug 8)' => ['*', []],
			'joker avec langues (bug 8)' => ['fr,*;q=0.1', ['fr']],
			'underscore (bug 8)' => ['fr_FR', ['fr-FR']],
			'casse normalisée' => ['FR-fr,ZH-HANT-tw', ['fr-FR', 'zh-Hant-TW']],
			'balises invalides ignorées' => ['123,fr,<script>,e,toolonglanguage', ['fr']],
			'doublons fusionnés, meilleur q gardé' => ['en;q=0.3,fr;q=0.5,EN', ['en', 'fr']],
			'virgules vides' => [',,fr,,', ['fr']],
			'langue à 3 lettres' => ['ast,es;q=0.5', ['ast', 'es']],
		];
	}

	public function testStableOrderOnEqualWeights(): void
	{
		$this->assertSame(['cd', 'bb-BB', 'ab'], Parser::parse('bb-BB;q=0.5,ab;q=0.5,cd'));
	}

	public function testDetectReadsServer(): void
	{
		$this->server(['HTTP_ACCEPT_LANGUAGE' => 'pt-BR, pt;q=0.9']);
		$this->assertSame(['pt-BR', 'pt'], Parser::detect());
	}

	public function testHugeHeaderIsBounded(): void
	{
		$header = str_repeat('en;q=0.5,', 200000) . 'fr';
		$start = microtime(true);
		$result = Parser::parse($header);
		$this->assertSame(['en'], $result);
		$this->assertLessThan(0.05, microtime(true) - $start);
	}

	public function testTruncatedEntryIsDropped(): void
	{
		$header = str_repeat('a', Parser::MAX_HEADER_LENGTH - 5) . ',fr,de-CH';
		// 'de-CH' est coupée par la troncature : elle ne doit pas devenir 'de-C' ou 'd'.
		$this->assertSame(['fr'], Parser::parse($header));
	}

	public function testEntryCountIsLimited(): void
	{
		$tags = [];
		for ($i = 0; $i < 50; $i++) {
			$tags[] = 'aa-' . sprintf('%03d', $i);
		}
		$this->assertCount(Parser::MAX_ENTRIES, Parser::parse(implode(',', $tags)));
	}
}
