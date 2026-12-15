# Changelog

## 1.1.0 — non publiée

### Changé
- `Detector::detect()` **fusionne** désormais les langues du navigateur puis
  celles de l'IP, comme l'annonçait le README. `detect(false)` rétablit
  l'ancien repli.
- La détection par IP n'utilise que `REMOTE_ADDR` par défaut. Derrière un
  proxy, activer le mode proxy : `Detector::configure(['behind_proxy' => true])`
  ou `AUTODETECT_LANG_BEHIND_PROXY=true`.
- PHP 7.4 minimum.

### Ajouté
- Configuration centralisée (`Detector::configure()`, classe `Config`) et par
  variables d'environnement `AUTODETECT_LANG_*` : `behind_proxy`,
  `trusted_proxies` (presets `private`, `cloudflare`, `*`, IP/CIDR),
  `proxy_header` (`X-Forwarded-For`, `X-Real-IP`, `CF-Connecting-IP`,
  `Forwarded` RFC 7239…), `database_path`.
- `Detector::negotiate(array $supported, ?string $default = null)` : choisit la
  langue du site la plus adaptée au visiteur.
- `Detector::detectLocales()`, `Detector::match()`.
- `IpAddressLocaleDetector::setDatabasePath()`, `setTrustedProxies()`,
  `detectFromIp()`, `countryCode()`, `getLastError()`, `reset()`.
- `HttpAcceptLanguageHeaderLocaleDetector::parse()`, `normalizeTag()`.
- `Country2Locale::locales()`, `languages()`, `has()`.
- Tests PHPUnit et intégration continue (PHP 7.4, 8.1, 8.3).

### Corrigé
- Plus d'exception fatale quand l'IP est absente ou invalide (CLI,
  `X-Forwarded-For` contenant une liste), ni quand la base est absente ou corrompue.
- Accept-Language : espaces supprimés, `q=0` exclu, poids lu même avec d'autres
  paramètres, plus de warning sur un `q` malformé, `*` ignoré, `fr_FR`
  normalisé, taille de l'en-tête limitée.
- `detect()` renvoie une liste aux clés continues.
- Kosovo (XK) ajouté, Namibie `sf` corrigé en `af`, Monténégro `srp` retiré.
- Pas de recherche GeoIP pour les IP privées ou réservées, résultats mis en cache par IP.

### Déprécié
- `Country2Locale::done()` : utiliser `Country2Locale::locales()`.
