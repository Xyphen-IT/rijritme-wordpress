=== Rijritme ===
Contributors: xyphenit
Tags: rijschool, prijzen, pakketten, proefles, shortcode
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Zet de prijzen van je rijschoolpakketten en een proeflesformulier uit Rijritme op je website. Met een websitecheck die laat zien wat er aan je WordPress-site te doen is.

== Description ==

Met korte codes toon je de prijs van een pakket, of al je pakketten als kaarten:

* `[rijritme_prijs pakket="startpakket"]` toont de prijs incl. btw, bijvoorbeeld € 1.499,00.
* `veld="uurtarief"` (of `uren`, `cbr`, `naam`, `omschrijving`) toont iets anders van het pakket.
* `centen="nee"` laat ,00 weg bij een rond bedrag.
* `standaard="op aanvraag"` verschijnt als er geen prijs is.
* `[rijritme_pakketten]` toont alle pakketten als kaarten; met `pakketten="proefles,startpakket"` kies je welke en in welke volgorde.

Proefles aanvragen op je eigen website:

* `[rijritme_proefles]` toont het formulier. De bezoeker kiest in een kleine agenda een dag en een tijd uit de vrije momenten en vult naam, e-mail en telefoon in. De aanvraag komt in Rijritme als verzoek; jij bevestigt de proefles. Het formulier werkt ook zonder JavaScript en met een paginacache.
* `[rijritme_agenda]` toont een kleine agenda met de vrije proeflessen van de komende twee weken (maandag tot en met zaterdag; zondag alleen als er dan iets vrij is). Bij elke dag staat hoeveel momenten vrij zijn; een klik op de dag toont de tijden, een klik op een tijd opent het formulier met dat moment al gekozen. Keuzes: `dagen="7"` (hoeveel dagen vooruit, standaard 14), `compact="1"` (één week tegelijk), `link="/proefles"` (een andere pagina dan die je onder Instellingen koos). Zonder JavaScript ziet de bezoeker per dag de vrije tijden als links. De agenda toont alleen vrije momenten, geen namen. De accentkleur pas je aan met de CSS-variabele `--rijritme-accent` op `.rijritme-agenda`. De gekozen dag en tijd krijgen die kleur als vlak met witte tekst, dus kies een donkere kleur die goed leesbaar is op wit en waarop witte tekst goed leesbaar is. Is je kleur licht, zet dan ook `--rijritme-accent-tekst` op een donkere kleur.
* `[rijritme_volgende_proefles]` toont één regel, bijvoorbeeld "Eerstvolgende vrije proefles: vrijdag 11 december om 09:00", met een knop naar de pagina met het formulier. Die pagina kies je onder Rijritme → Instellingen; met `link="/proefles"` kies je een andere, met `knop="..."` een andere tekst.
* Staat de module Proeflesplanner in Rijritme uit, dan zien bezoekers niets en zie jij als beheerder wat je moet doen.
* Wat de bezoeker invult, gaat via je eigen WordPress-site naar Rijritme en wordt niet in WordPress bewaard.
* Plak de sleutel van je rijschool onder Rijritme → Instellingen. Zonder sleutel tellen alle bezoekers van je site samen als één bezoeker: na 10 aanvragen op een dag kan niemand meer een proefles aanvragen. Met de sleutel stuurt de plugin ook het internetadres van de bezoeker naar Rijritme, zodat Rijritme per bezoeker telt.

Onder Rijritme → Websitecheck zie je in één oogopslag of je site in orde is: koppeling met Rijritme, de proefles-sleutel, WordPress-updates, plugins en thema's, PHP-versie, https, back-ups, beveiliging en geplande taken. Op het dashboard staat een blok met je prijzen, de eerstvolgende vrije proefles en het belangrijkste punt om eerst te doen.

Onder de check staan aanbiedingen van Rijritme en zusterbedrijf Hostage (website-onderhoud, e-mail op je eigen domein, overstappen naar de Rijritme-website, domeinnamen). Een knop opent een formulier in een nieuw tabblad; de plugin stuurt zelf niets door. Beheer je de site voor een rijschool, dan zet je de aanbiedingen uit onder Rijritme → Instellingen.

De plugin haalt de prijzen op de achtergrond op (standaard elk uur) en bewaart ze in WordPress. Bezoekers wachten nooit op Rijritme. Is Rijritme even niet bereikbaar, dan blijft je site de laatste prijzen tonen. Na een prijswijziging leegt de plugin de paginacache van WP Rocket, LiteSpeed Cache, W3 Total Cache en WP Super Cache.

== Installation ==

1. Upload de zip via Plugins → Nieuwe plugin → Plugin uploaden en activeer de plugin.
2. Zet in Rijritme de module *Prijzen op je website* aan (Instellingen → Modules) en vink bij de pakketten *Op website tonen* aan.
3. Vul in WordPress onder Rijritme → Instellingen het adres van je Rijritme-omgeving in en klik op Opslaan.
4. Kopieer de korte code van een pakket en plak die in een pagina.
5. Voor het proeflesformulier: zet in Rijritme de module *Proeflesplanner* aan, maak een pagina met `[rijritme_proefles]` en kies die pagina onder Rijritme → Instellingen.
6. Maak in Rijritme onder Instellingen → Agenda → Proeflesplanner een sleutel (knop *Sleutel maken*), kopieer hem en plak hem in WordPress onder Rijritme → Instellingen bij *Sleutel van je rijschool*. Staat je site achter een proxy of CDN zoals Cloudflare, vink dat daar dan ook aan.

Nieuwe versies verschijnen vanzelf onder Plugins (vanaf 0.2.0; de plugin kijkt twee keer per dag op GitHub). Versie 0.1.0 moet je één keer met de hand bijwerken.

WP-Cron draait alleen als er bezoekers zijn. Heeft je hosting een echte cron, laat die dan elke vijf minuten `wp-cron.php` aanroepen.

== Changelog ==

= 0.3.1 =
* Vandaag staat nooit meer op "vol": een proefles kan op zijn vroegst morgen. Zonder vrije momenten is vandaag een grijs vakje met een donkere rand.
* De gekozen dag en de gekozen tijd zijn een vlak in de accentkleur met witte tekst, zodat je meteen ziet wat je koos.
* Elk vakje toont alleen het dagnummer met daaronder "3 vrij" of "vol"; de maand staat boven de eerste week en boven een week waarin een nieuwe maand begint ("december", of "december / januari"). Alle vakjes zijn even hoog, ook op een telefoon.
* In het proeflesformulier staat boven de agenda de kop "Kies een dag en tijd", ook voor schermlezers.

= 0.3.0 =
* Proefles aanvragen op je website met `[rijritme_proefles]`, de vrije momenten in een kleine agenda met `[rijritme_agenda]`, en de eerstvolgende vrije proefles met `[rijritme_volgende_proefles]`.
* Sleutel van je rijschool, zodat Rijritme proeflesaanvragen per bezoeker telt in plaats van voor de hele website. De websitecheck laat zien of de sleutel klopt.
* Korte codes kopiëren met één klik onder Rijritme → Instellingen.
* Nieuw menu Rijritme met een websitecheck en een blok op het dashboard. De instellingen staan nu onder Rijritme → Instellingen.
* Aanbiedingen van Rijritme en Hostage, uit te zetten in de instellingen.

= 0.2.0 =
* Updates via WordPress: nieuwe versies komen uit de releases op GitHub en verschijnen gewoon onder Plugins.

= 0.1.0 =
* Eerste versie: korte codes voor een prijs en voor een overzicht, verversen op de achtergrond, paginacache legen na een wijziging.
