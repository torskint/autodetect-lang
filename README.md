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

## Derrière un reverse proxy, un load balancer ou un CDN

Par défaut, le mode proxy est **désactivé** : seule `REMOTE_ADDR` est utilisée.
Les en-têtes `X-Forwarded-For`, `Client-IP`… sont envoyés par le client, et
n'importe qui pourrait choisir son pays.

Si le site est derrière Nginx, un load balancer ou Cloudflare, `REMOTE_ADDR` est
l'adresse du proxy : activez le mode proxy, **soit par variable d'environnement,
soit dans le code**.

### Par variables d'environnement (`.env`, Docker, serveur)

```dotenv
# Le site est derrière un proxy
AUTODETECT_LANG_BEHIND_PROXY=true
# Facultatif : qui est le proxy (défaut : private)
AUTODETECT_LANG_TRUSTED_PROXIES=private
# Facultatif : en-tête portant l'IP du visiteur (défaut : X-Forwarded-For)
AUTODETECT_LANG_PROXY_HEADER=X-Forwarded-For
# Facultatif : base GeoLite2 à jour
AUTODETECT_LANG_DATABASE_PATH=/var/lib/GeoIP/GeoLite2-Country.mmdb
```

Les valeurs `true/false`, `1/0`, `yes/no` et `on/off` sont acceptées. Une valeur
invalide est ignorée, pour ne jamais casser une requête ; la raison est donnée
par `Torskint\AutodetectLang\Config::errors()`.

### Dans le code (au démarrage de l'application)

```php
Detector::configure([
    'behind_proxy'    => true,
    'trusted_proxies' => ['private'],        // facultatif
    'proxy_header'    => 'X-Forwarded-For',  // facultatif
    'database_path'   => null,               // facultatif
]);
```

La configuration du code l'emporte sur les variables d'environnement. Une option
inconnue ou invalide lève une `InvalidArgumentException`, pour que l'erreur se
voie tout de suite.

### Valeurs de `trusted_proxies`

| Valeur | Quand l'utiliser |
|---|---|
| `private` *(défaut)* | Nginx/Apache sur la même machine, load balancer dans un réseau privé, Docker, Kubernetes. Réseaux couverts : `127.0.0.0/8`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `100.64.0.0/10`, `::1`, `fc00::/7`… |
| `cloudflare` | Site derrière Cloudflare, en général avec `proxy_header` = `CF-Connecting-IP`. |
| `'*'` | Hébergeur dont l'adresse du load balancer est inconnue (certains PaaS). Seule la dernière IP de l'en-tête est retenue. **À n'utiliser que si le site n'est pas joignable sans passer par le proxy.** |
| IP ou plage CIDR | Vos proxys précis, ex. `203.0.113.7`, `2001:db8::/32`. |

Les valeurs se combinent : `['private', 'cloudflare']` ou, dans une variable
d'environnement, `private,cloudflare`.

`X-Forwarded-For` n'est lu que si la requête vient d'un proxy de confiance. La
liste est alors remontée de droite à gauche, et la première IP qui n'est pas un
proxy de confiance est retenue : ce que le client a pu écrire plus à gauche est
ignoré.

### Exemples

| Hébergement | Configuration |
|---|---|
| Nginx devant PHP-FPM, même serveur | `AUTODETECT_LANG_BEHIND_PROXY=true` |
| Load balancer AWS/GCP/Azure, Docker, Kubernetes | `AUTODETECT_LANG_BEHIND_PROXY=true` |
| Cloudflare | `AUTODETECT_LANG_BEHIND_PROXY=true`<br>`AUTODETECT_LANG_TRUSTED_PROXIES=cloudflare`<br>`AUTODETECT_LANG_PROXY_HEADER=CF-Connecting-IP` |
| Cloudflare puis Nginx local | idem avec `AUTODETECT_LANG_TRUSTED_PROXIES=private,cloudflare` et `X-Forwarded-For` |
| Nginx avec `proxy_set_header X-Real-IP` | `AUTODETECT_LANG_BEHIND_PROXY=true`<br>`AUTODETECT_LANG_PROXY_HEADER=X-Real-IP` |
| Proxy qui envoie l'en-tête `Forwarded` (RFC 7239) | `AUTODETECT_LANG_PROXY_HEADER=Forwarded` |

### Laravel

Les variables du fichier `.env` sont lues directement. Attention : après
`php artisan config:cache`, Laravel ne charge plus le `.env`. Dans ce cas,
configurez le package depuis un service provider :

```php
// config/services.php
'autodetect_lang' => [
    'behind_proxy'    => env('AUTODETECT_LANG_BEHIND_PROXY', false),
    'trusted_proxies' => explode(',', env('AUTODETECT_LANG_TRUSTED_PROXIES', 'private')),
],

// app/Providers/AppServiceProvider.php, méthode boot()
\Torskint\AutodetectLang\Detector::configure([
    'behind_proxy'    => (bool) config('services.autodetect_lang.behind_proxy'),
    'trusted_proxies' => config('services.autodetect_lang.trusted_proxies'),
]);
```

## Base GeoLite2

La base fournie (`src/dependencies/config/GeoLite2-Country.mmdb`) date de mai 2022.
Pour des résultats à jour, utilisez une base maintenue par
[`geoipupdate`](https://dev.maxmind.com/geoip/updating-databases) (compte MaxMind
gratuit), avec `AUTODETECT_LANG_DATABASE_PATH` ou :

```php
Detector::configure(['database_path' => '/var/lib/GeoIP/GeoLite2-Country.mmdb']);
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
