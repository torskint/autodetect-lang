# Plan de correction — autodetect-lang

Ce plan découle de l'audit du 2026-12-15. Il est organisé en 6 lots, à livrer
dans l'ordre : chaque lot est un commit séparé, accompagné de ses tests.

> **État au 2026-12-15 : lots 0 à 4 faits (71 tests verts), lot 5 restant.**
> Écarts par rapport au plan initial :
> - le retrait de `vendor/` et de `composer.lock` a été avancé au lot 0, pour
>   ne pas versionner PHPUnit ;
> - `Detector::negotiate()` a été ajouté : il choisit la langue parmi celles
>   du site, ce qui correspond à l'usage réel du package ;
> - le cache par requête est fait par IP dans `IpAddressLocaleDetector`
>   (256 entrées au plus) ; analyser Accept-Language coûte trop peu pour être mis en cache ;
> - le README a été réécrit dès maintenant, puisque le comportement de `detect()` change.

Version cible : **v1.1.0** pour les lots 0 à 4, qui restent compatibles avec la
1.0 (seuls des bugs sont corrigés), puis **v2.0.0** pour le lot 5, qui modifie
l'API.

---

## Décisions à valider avant de commencer

| # | Question | Recommandation |
|---|---|---|
| D1 | `detect()` : repli (comportement actuel) ou fusion (ce que dit le README) ? | **Fusion** : on garde d'abord les langues d'Accept-Language dans leur ordre, puis on ajoute celles de l'IP, sans doublons. Une option `detect(false)` conserve le repli. |
| D2 | Faire confiance aux en-têtes de proxy (`X-Forwarded-For`, `Client-IP`…) ? | **Non par défaut**. On n'utilise que `REMOTE_ADDR`, sauf si l'appelant déclare explicitement ses proxys de confiance. |
| D3 | Version minimale de PHP | **>= 7.4**. Cela reste compatible avec geoip2 2.x, et on passera à geoip2 3.x (PHP 8.1+) en v2.0. |
| D4 | La base GeoLite2 reste-t-elle dans le dépôt ? | La garder en v1.1 avec un **chemin configurable**, puis la retirer en v2.0 (récupération via `geoipupdate`). |

---

## Lot 0 — Socle de tests (prérequis)

Objectif : pouvoir prouver chaque correction par un test.

- [x] Ajouter `phpunit/phpunit` en `require-dev` et créer `phpunit.xml.dist`.
- [x] Ajouter `tests/` avec un helper qui sauvegarde puis restaure `$_SERVER` entre deux tests.
- [x] Écrire d'abord les **tests de non-régression qui échouent** : un test par bug ci-dessous, reprenant les cas reproduits pendant l'audit.
- [x] Ajouter un workflow GitHub Actions qui lance `composer validate --strict` puis `phpunit` sur PHP 7.4, 8.1 et 8.3.

Critère de fin : la CI tourne et les tests des bugs sont rouges.

---

## Lot 1 — Robustesse de la détection par IP (critique : bugs 1 et 2)

Fichier concerné : `src/dependencies/IpAddressLocaleDetector.php`

- [x] **Bug 1 (erreur fatale)** : intercepter `\InvalidArgumentException`,
      `GeoIp2\Exception\AddressNotFoundException` et
      `MaxMind\Db\Reader\InvalidDatabaseException`. Dans tous ces cas, renvoyer `[]`.
- [x] Valider l'IP avec `filter_var($ip, FILTER_VALIDATE_IP)` avant la recherche,
      et supprimer la valeur `'UNKNOWN'`.
- [x] Ne pas lancer de recherche pour les IP privées ou réservées
      (`FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE`) : on gagne du temps.
- [x] **Bug 2 (falsification de l'IP)** : utiliser `REMOTE_ADDR` par défaut et ajouter
      `IpAddressLocaleDetector::setTrustedProxies(array $cidrs)`.
      `X-Forwarded-For` n'est lu que si `REMOTE_ADDR` appartient à cette liste.
      On parcourt alors la liste de droite à gauche et on prend la première IP
      qui n'est pas un proxy de confiance.
- [x] Rendre le chemin de la base configurable : `setDatabasePath(string)`, avec
      comme valeur par défaut le fichier actuel.
- [x] Retirer de la ligne 12 l'URL qui contient l'identifiant du compte MaxMind.

Tests à écrire : CLI sans IP, IP invalide, liste `XFF`, `XFF` falsifié sans
proxy de confiance, `XFF` avec proxy de confiance, `127.0.0.1`, `10.0.0.1`,
IP FR → `fr-FR`, fichier de base absent.

---

## Lot 2 — Parsing d'Accept-Language (bugs 4 à 8)

Fichier concerné : `src/dependencies/HttpAcceptLanguageHeaderLocaleDetector.php`

- [x] Tronquer l'en-tête à 1 024 octets et limiter le nombre d'entrées à 32 (protection contre les en-têtes géants).
- [x] **Bug 4** : appliquer `trim()` sur chaque entrée et sur chaque paramètre.
- [x] **Bug 6** : parcourir tous les paramètres après `;` et ne garder que celui
      dont la clé vaut `q`, sans tenir compte de la casse.
- [x] **Bug 7** : si le `q` est absent ou malformé, utiliser 1.0 sans warning, et
      le borner à l'intervalle `[0, 1]`.
- [x] **Bug 5** : exclure les entrées dont `q` vaut 0.
- [x] **Bug 8** : ignorer `*`, remplacer `_` par `-`, valider les balises avec
      `^[A-Za-z]{1,8}(-[A-Za-z0-9]{1,8})*$` et normaliser la casse
      (`fr-fr` devient `fr-FR`, `zh-hant-tw` devient `zh-Hant-TW`).
- [x] Simplifier le tri : `usort($l, fn($a, $b) => $b['q'] <=> $a['q'])`, qui reste stable en PHP 8.
- [x] Supprimer les doublons exacts en gardant celui qui a le meilleur `q`.

Tests à écrire : `"fr, en;q=0.8"`, `"en;q=0, fr"`, `"de;q=0.9;level=1"`,
`"en;q"`, `"*"`, `"fr_FR"`, `"en ; Q=0.5"`, un en-tête de 2 Mo, un en-tête vide.

---

## Lot 3 — Façade `Detector` (bugs 3, 9 et 10)

Fichier concerné : `src/Detector.php`

- [x] **Bug 3** : implémenter la décision D1. Signature prévue :
      `detect(bool $merge = true)`.
- [x] **Bug 9** : `array_values(array_unique(...))` pour obtenir une liste continue.
- [x] **Bug 10** : documenter clairement que `detect()` renvoie des codes ISO 639
      courts. Ajouter `detectLocales()`, qui renvoie des locales complètes sans
      doublons, pour avoir une API cohérente.
- [x] Mémoriser les résultats pendant la requête (cache statique avec la clé
      `md5` de l'en-tête et de l'IP) et ajouter une méthode `reset()` pour les tests.

Tests à écrire : fusion, repli, clés continues (`json_encode` doit produire
une liste), ordre de priorité respecté.

---

## Lot 4 — Données des pays (`Country2Locale`)

Fichier concerné : `src/dependencies/Country2Locale.php`

- [x] Ajouter `'xk' => ['sq', 'sr']` (Kosovo).
- [x] Corriger `'na'` : remplacer `sf` par `af`.
- [x] Corriger `'me'` : supprimer `srp`, qui fait doublon avec `sr`.
- [x] Stocker des **tableaux** au lieu de chaînes séparées par des virgules, et
      ajouter `Country2Locale::locales(string $cc): array`, qui renvoie
      directement `['nl-BE', 'fr-BE', 'de-BE']`. L'ancienne méthode `done()`
      reste disponible mais devient `@deprecated` et s'appuie sur la nouvelle.
- [x] Repli cohérent : pour un code pays inconnu ou `null`, renvoyer `[]` (et non
      plus `en_US`) dans la nouvelle méthode.
- [x] Supprimer l'aller-retour `implode`/`str_replace`/`explode` dans `IpAddressLocaleDetector`.

Tests à écrire : chaque code alpha-2 que GeoLite2 peut renvoyer possède une
entrée, et chaque code de langue est valide (2 à 3 lettres, présent dans
ICU/`Locale`).

---

## Lot 5 — Packaging et maintenance (v2.0.0)

- [x] Ajouter un `.gitignore` (`/vendor/`, `/composer.lock`, `.phpunit.cache`) et
      `git rm -r --cached vendor composer.lock`. *(avancé au lot 0)*
- [ ] Compléter `composer.json` : `description`, `type: library`, `keywords`,
      `require.php`, `require-dev`, `scripts.test`, et une seule règle PSR-4
      après renommage de `src/dependencies` en `src/Dependencies`.
- [ ] Passer à `geoip2/geoip2 ^3.0` (PHP 8.1+) et ajouter `suggest: ext-maxminddb`
      pour les gros volumes.
- [ ] Retirer la base `.mmdb` du dépôt (D4) et documenter `geoipupdate`.
- [ ] API : passer les méthodes en camelCase (`httpAcceptLanguageLocales`), en
      gardant des alias `@deprecated`. Ajouter typage strict et `declare(strict_types=1)`.
- [x] Réécrire le README : comportement réel, configuration des proxys et de la
      base, exemple qui fonctionne en ligne de commande. Ajouter un CHANGELOG.
- [ ] Créer les tags `v1.1.0` (après le lot 4) et `v2.0.0`.

---

## Correspondance entre bugs et lots

| Bug de l'audit | Lot |
|---|---|
| 1 Erreur fatale sur une IP invalide | 1 |
| 2 IP falsifiable via les en-têtes | 1 |
| 3 README contredit par le code de `detect()` | 3 |
| 4 Espaces non supprimés | 2 |
| 5 `q=0` non exclu | 2 |
| 6 Paramètres supplémentaires | 2 |
| 7 Warning sur `q` malformé | 2 |
| 8 `*` et `_` non normalisés | 2 |
| 9 Clés non continues | 3 |
| 10 Format de sortie incohérent | 3 |
| Kosovo, `sf`, `srp`, repli `en_US` | 4 |
| Aller-retour de chaînes, absence de cache, IP privées | 1, 3, 4 |
| `vendor/`, `composer.json`, base `.mmdb` périmée | 5 |
