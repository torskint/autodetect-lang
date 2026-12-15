<?php

require __DIR__ . '/../vendor/autoload.php';

use Torskint\AutodetectLang\Detector;

// Langue à utiliser parmi celles du site.
var_dump(Detector::negotiate(['fr', 'en', 'es']));

// Toutes les langues détectées.
var_dump(Detector::detect());
var_dump(Detector::detectLocales());
var_dump(Detector::HttpAcceptLanguageLocales());
var_dump(Detector::IpAddressLocales());
