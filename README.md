# Rijritme (WordPress-plugin)

Zet de prijzen van rijschoolpakketten uit Rijritme op een WordPress-site met de korte codes `[rijritme_prijs]` en `[rijritme_pakketten]`, een proeflesformulier met `[rijritme_proefles]`, `[rijritme_agenda]` en `[rijritme_volgende_proefles]`, en geeft beheerders een websitecheck met aanbiedingen van Rijritme en Hostage. Gebruikersuitleg staat in `readme.txt`.

## Hoe het werkt

- Rijritme geeft de pakketten met het vinkje *Op website tonen* op `GET {adres}/api/v1/prijzen` (fase 8A in de Rijritme-repository), met een ETag.
- `Refresher` haalt de lijst via WP-Cron op (standaard elk uur) met `If-None-Match`. Bij 200 met een andere lijst wordt de paginacache geleegd (`CachePurger`) en vuurt `rijritme_prices_changed`. Bij 304 verandert er niets.
- `Store` bewaart de laatste goede lijst in de optie `rijritme_prices` (niet autoload, geen transient). Korte codes lezen alleen die optie. Een paginabezoek haalt alleen op als er nog nooit een lijst was, en dan hooguit eens per vijf minuten met een time-out van 3 seconden.
- Fout of time-out: de oude lijst blijft staan. Een 404 met de JSON-melding van Rijritme betekent dat de module uit staat; dan wordt de lijst gewist. Na 7 dagen zonder verversen ziet de beheerder een melding.
- `Updater` biedt nieuwe versies aan via de header `Update URI` (host github.com, filter `update_plugins_github.com`): het leest de laatste release van deze openbare repository, alleen een zip `rijritme-<versie>.zip` van GitHub zelf, en bewaart het antwoord 12 uur (na een fout 1 uur) in een transient.
- Hooks: filters `rijritme_load_css` (standaard-CSS uit), `rijritme_help_url`, `rijritme_show_offers`, actions `rijritme_purge_page_cache` en `rijritme_prices_changed`.

## Proefles

- `TrialLessons` praat met de proeflesplanner (fase 8, `GET`/`POST {adres}/api/v1/proefles`, contract in de Rijritme-repository: `TrialLessonController`, `docs/nl/agenda/proeflesplanner.md`). De vrije momenten blijven 2 minuten in een transient (fout: 30 seconden), de eerstvolgende 10 minuten. Een 404 met alleen `message` = module uit: bezoekers zien niets, beheerders een melding.
- `TrialLessonForm`: zonder JavaScript post het formulier naar dezelfde pagina (`template_redirect`), daarna een 303 naar `?rijritme_proefles=<token>` met het bedankje (alleen de tekst en het moment in een transient van 10 minuten, geen persoonsgegevens). Met `assets/proefles.js` kiest de bezoeker een dag en een tijd en gaat het via de REST-route `rijritme/v1/proefles`; de GET daarvan geeft verse momenten en een verse nonce, zodat een pagina uit een paginacache werkt.
- `Agenda` (`[rijritme_agenda dagen="14" link="" compact="1"]`) is ook de momentkiezer in het formulier: één component. `model()` is puur (weken vanaf de maandag van vandaag tot vandaag + `dagen`, zondag alleen als er een moment op zondag valt, twee weken zichtbaar of één met `compact`, `max_start` voor Vorige/Volgende week). `render()` maakt het raster (verborgen tot het script het toont) en, los op een pagina, een lijst met per dag de tijden als links naar het formulier met `?rijritme_moment=<start>`; het formulier kiest dat moment voor als het nog aangeboden wordt. De REST-GET met `agenda=1` (plus `modus`, `dagen`, `compact`, `link`, alleen eigen site) geeft verse markup voor gecachte pagina's. Een vakje toont alleen het dagnummer en "n vrij" of "vol"; de maand staat boven de eerste week in beeld en boven een week waarin een nieuwe maand begint (`months()`, `startsMonth()`; de naam van elk vakje noemt de maand altijd). Vandaag zonder momenten is `voorbij` (grijs, donkere rand, nooit "vol"). De gekozen dag en tijd zijn gevuld met `--rijritme-accent` en tekst in `--rijritme-accent-tekst` (standaard wit, `contrast-color()` waar de browser dat kent). In het formulier is het momentveld een fieldset met de legenda "Kies een dag en tijd". Alleen momenten, geen andere gegevens uit de planner. Geen contactgegevens van de school bekend: de lege toestand is één zin.
- WordPress controleert eerst wat de planner ook controleert (zelfde Nederlandse meldingen), zodat een tikfout geen aanvraag bij de planner kost. Honeypot `website` gevuld = nep-bedankje, er gaat niets naar de planner. 422-meldingen van de planner komen per veld onder het veld.
- Sleutel: de planner telt 3 aanvragen per minuut en 10 per dag per IP-adres, en alle aanvragen komen van het IP-adres van de WordPress-server. Met de sleutel van de rijschool (Rijritme: Instellingen, Agenda, Proeflesplanner; hier de instelling *Sleutel van je rijschool*, alleen de laatste 4 tekens worden teruggetoond) stuurt `TrialLessons::send()` bij elke aanroep `X-Rijritme-Site-Key` en `X-Rijritme-Visitor-Ip` mee, en telt de planner per bezoeker (met een plafond per sleutel). Het adres komt uit `Visitor::ip()`: `REMOTE_ADDR`, of met *Mijn site staat achter een proxy of CDN* het eerste openbare adres uit `X-Forwarded-For`. Een 401 betekent dat de planner de sleutel niet kent: dat wordt onthouden in de optie `rijritme_site_key_state` (Websitecheck-rij *Proefles-sleutel* rood) en de aanroep gaat nog een keer zonder sleutel, zodat bezoekers niets merken. Een nieuwe sleutel wordt bij het opslaan meteen geprobeerd. Zonder sleutel en met de module aan is de rij oranje.
- Daarnaast staat er per bezoeker een eigen grens van 3 per 10 minuten (gehasht IP in een transient), met hetzelfde adres.

## Websitecheck en aanbiedingen

- `SiteCheck::facts()` leest WordPress (update-transients, `wp_check_php_version()` van core, `wp_is_using_https()`, actieve plugins, cron-array); `rows()` is puur en getest. Rijen: groen, oranje, rood of onbekend; `hosting` = iets wat Hostage Website-onderhoud oplost.
- `Offers::url($onderwerp)` = `https://platform.rijritme.nl/hulp?onderwerp=…&bron=wordpress&site=<home_url>` (filter `rijritme_help_url`), altijd in een nieuw tabblad; de plugin stuurt zelf niets. Onderwerpen: `wordpress_maintenance`, `website_migration`, `domain_registration`, `business_email`. De kaart voor e-mail staat vooraan als het beheerdersadres een gratis adres is.
- Instelling *Aanbiedingen* (standaard aan) of filter `rijritme_show_offers`.
- `Dashboard`: blok met prijzen, eerstvolgende proefles en het belangrijkste punt met één knop.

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
