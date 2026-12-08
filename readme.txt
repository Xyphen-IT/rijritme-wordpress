=== Rijritme prijzen ===
Contributors: xyphenit
Tags: rijschool, prijzen, pakketten, shortcode
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Zet de prijzen van je rijschoolpakketten uit Rijritme op je website. Pas je een prijs aan in Rijritme, dan staat die binnen een uur ook op je site.

== Description ==

Met korte codes toon je de prijs van een pakket, of al je pakketten als kaarten:

* `[rijritme_prijs pakket="startpakket"]` toont de prijs incl. btw, bijvoorbeeld € 1.499,00.
* `veld="uurtarief"` (of `uren`, `cbr`, `naam`, `omschrijving`) toont iets anders van het pakket.
* `centen="nee"` laat ,00 weg bij een rond bedrag.
* `standaard="op aanvraag"` verschijnt als er geen prijs is.
* `[rijritme_pakketten]` toont alle pakketten als kaarten; met `pakketten="proefles,startpakket"` kies je welke en in welke volgorde.

De plugin haalt de prijzen op de achtergrond op (standaard elk uur) en bewaart ze in WordPress. Bezoekers wachten nooit op Rijritme. Is Rijritme even niet bereikbaar, dan blijft je site de laatste prijzen tonen. Na een prijswijziging leegt de plugin de paginacache van WP Rocket, LiteSpeed Cache, W3 Total Cache en WP Super Cache.

== Installation ==

1. Upload de zip via Plugins → Nieuwe plugin → Plugin uploaden en activeer de plugin.
2. Zet in Rijritme de module *Prijzen op je website* aan (Instellingen → Modules) en vink bij de pakketten *Op website tonen* aan.
3. Vul in WordPress onder Instellingen → Rijritme het adres van je Rijritme-omgeving in en klik op Opslaan.
4. Kopieer de korte code van een pakket en plak die in een pagina.

Nieuwe versies verschijnen vanzelf onder Plugins (vanaf 0.2.0; de plugin kijkt twee keer per dag op GitHub). Versie 0.1.0 moet je één keer met de hand bijwerken.

WP-Cron draait alleen als er bezoekers zijn. Heeft je hosting een echte cron, laat die dan elke vijf minuten `wp-cron.php` aanroepen.

== Changelog ==

= 0.2.0 =
* Updates via WordPress: nieuwe versies komen uit de releases op GitHub en verschijnen gewoon onder Plugins.

= 0.1.0 =
* Eerste versie: korte codes voor een prijs en voor een overzicht, verversen op de achtergrond, paginacache legen na een wijziging.
