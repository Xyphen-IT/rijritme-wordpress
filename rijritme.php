<?php
/**
 * Plugin Name:       Rijritme
 * Plugin URI:        https://xyphen-it.nl
 * Description:       Zet de prijzen van je pakketten en een proeflesformulier uit Rijritme op je website met korte codes. Met een websitecheck die laat zien wat er aan je WordPress-site te doen is.
 * Version:           0.3.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Xyphen IT B.V.
 * Author URI:        https://xyphen-it.nl
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rijritme
 * Update URI:        https://github.com/Xyphen-IT/rijritme-wordpress
 */

if (! defined('ABSPATH')) {
    exit;
}

define('RIJRITME_VERSION', '0.3.0');
define('RIJRITME_FILE', __FILE__);

foreach (['Settings', 'Store', 'Money', 'Dates', 'CachePurger', 'Refresher', 'Shortcodes', 'Visitor', 'TrialLessons', 'TrialLessonForm', 'Agenda', 'SiteCheck', 'Offers', 'Dashboard', 'Admin', 'Updater', 'Plugin'] as $rijritme_class) {
    require_once __DIR__.'/includes/'.$rijritme_class.'.php';
}
unset($rijritme_class);

register_activation_hook(__FILE__, ['Rijritme\\Plugin', 'activate']);
register_deactivation_hook(__FILE__, ['Rijritme\\Plugin', 'deactivate']);

Rijritme\Plugin::boot();
