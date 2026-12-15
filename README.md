# autodetect-lang

Détecte la langue d'un visiteur à partir de :

1. l'en-tête **Accept-Language** de son navigateur (ses préférences explicites) ;
2. le **pays de son adresse IP**, via la base GeoLite2 Country de MaxMind fournie
   avec le package.

PHP 7.4 ou plus récent.

```bash
composer require torskint/autodetect-lang
```

## Choisir la langue du site : `negotiate()`

C'est en général la seule méthode dont vous avez besoin. Indiquez les langues
proposées par votre site : la librairie renvoie celle qui convient le mieux au
visiteur.

```php
require 'vendor/autoload.php';

use Torskint\AutodetectLang\Detector;

$lang = Detector::negotiate(['fr', 'en', 'pt-BR']);          // ex. 'fr'
$lang = Detector::negotiate(['fr', 'en', 'pt-BR'], 'en');    // 'en' si rien ne correspond
```

Pour chaque langue du visiteur, par ordre de préférence, on cherche d'abord une
correspondance exacte (`fr-CA` = `fr-CA`), puis sur la langue seule
(`fr-CA` ~ `fr` ou `fr-FR`). Si rien ne correspond, la méthode renvoie la valeur
par défaut, ou à défaut la première langue de la liste.

## Obtenir toutes les langues détectées

```php
// Codes ISO 639 courts, du plus probable au moins probable, sans doublons.
// Langues du navigateur d'abord, puis celles du pays de l'IP.
Detector::detect();          // ['en', 'fr']

// Ancien comportement : l'IP n'est utilisée que si le navigateur n'envoie rien.
Detector::detect(false);

// Locales complètes (BCP 47).
Detector::detectLocales();   // ['en-US', 'en', 'fr-FR']

// Une seule source.
Detector::HttpAcceptLanguageLocales(); // ['en-US', 'en']
Detector::IpAddressLocales();          // ['fr-FR']
```

Toutes ces méthodes renvoient une liste (éventuellement vide) et ne lèvent
jamais d'exception, y compris en ligne de commande.

Détails de l'en-tête Accept-Language :

- `q=0` signifie « je refuse cette langue » : l'entrée est exclue ;
- `*` est ignoré ;
- `fr_fr` devient `fr-FR` et les balises invalides sont ignorées ;
- l'en-tête est limité à 1 024 octets et 32 entrées.

## Derrière un reverse proxy ou un load balancer

Par défaut, **seule `REMOTE_ADDR` est utilisée**. Les en-têtes `X-Forwarded-For`,
`Client-IP`, etc. sont envoyés par le client : n'importe qui pourrait choisir
son pays.

Si votre application est derrière un proxy (Nginx, Cloudflare, AWS ELB…),
déclarez ses adresses. `X-Forwarded-For` ne sera lu que pour les requêtes qui
viennent de l'un d'eux :

```php
use Torskint\AutodetectLang\Dependencies\IpAddressLocaleDetector;

IpAddressLocaleDetector::setTrustedProxies(['10.0.0.0/8', '172.16.0.0/12', '2001:db8::/32']);
```

## Base GeoLite2

La base fournie (`src/dependencies/config/GeoLite2-Country.mmdb`) date de mai 2022.
Pour des résultats à jour, utilisez une base maintenue par
[`geoipupdate`](https://dev.maxmind.com/geoip/updating-databases) (compte MaxMind
gratuit) :

```php
IpAddressLocaleDetector::setDatabasePath('/var/lib/GeoIP/GeoLite2-Country.mmdb');
```

Si la base est absente ou illisible, la détection par IP renvoie `[]` et
`IpAddressLocaleDetector::getLastError()` donne la raison.

Pour un trafic important, installez l'extension PHP `maxminddb` : la librairie
de MaxMind l'utilise automatiquement.

## Tests

```bash
composer install
composer test
```

## Licence

MIT. La base GeoLite2 est soumise à la licence de MaxMind (voir
`src/dependencies/config/LICENSE.txt`).
