# Rijritme prijzen (WordPress-plugin)

Zet de prijzen van rijschoolpakketten uit Rijritme op een WordPress-site met de korte codes `[rijritme_prijs]` en `[rijritme_pakketten]`. Gebruikersuitleg staat in `readme.txt`.

## Hoe het werkt

- Rijritme geeft de pakketten met het vinkje *Op website tonen* op `GET {adres}/api/v1/prijzen` (fase 8A in de Rijritme-repository), met een ETag.
- `Refresher` haalt de lijst via WP-Cron op (standaard elk uur) met `If-None-Match`. Bij 200 met een andere lijst wordt de paginacache geleegd (`CachePurger`) en vuurt `rijritme_prices_changed`. Bij 304 verandert er niets.
- `Store` bewaart de laatste goede lijst in de optie `rijritme_prices` (niet autoload, geen transient). Korte codes lezen alleen die optie. Een paginabezoek haalt alleen op als er nog nooit een lijst was, en dan hooguit eens per vijf minuten met een time-out van 3 seconden.
- Fout of time-out: de oude lijst blijft staan. Een 404 met de JSON-melding van Rijritme betekent dat de module uit staat; dan wordt de lijst gewist. Na 7 dagen zonder verversen ziet de beheerder een melding.
- `Updater` biedt nieuwe versies aan via de header `Update URI` (host github.com, filter `update_plugins_github.com`): het leest de laatste release van deze openbare repository, alleen een zip `rijritme-<versie>.zip` van GitHub zelf, en bewaart het antwoord 12 uur (na een fout 1 uur) in een transient.
- Hooks: filter `rijritme_load_css` (standaard-CSS uit), actions `rijritme_purge_page_cache` en `rijritme_prices_changed`.

## Ontwikkelen

```bash
composer install
composer test      # PHPUnit met Brain Monkey
composer compat    # PHP 7.4-compatibiliteit
bin/build-zip.sh   # dist/rijritme-<versie>.zip
```

## Release maken

1. Versie ophogen in `rijritme.php` (header en `RIJRITME_VERSION`) en `readme.txt` (Stable tag, Changelog).
2. `composer test`, `bin/build-zip.sh`, committen en pushen.
3. `gh release create v<versie> dist/rijritme-<versie>.zip --title <versie> --notes ...`. Sites zien de update binnen 12 uur onder Plugins.
