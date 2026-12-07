<?php

namespace Rijritme;

/** Empties common page caches after the prices changed, so a cached page does not keep an old price. */
final class CachePurger
{
    public static function purge(): void
    {
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
        }

        if (function_exists('w3tc_flush_all')) {
            w3tc_flush_all();
        }

        if (function_exists('wp_cache_clear_cache')) {
            wp_cache_clear_cache();
        }

        do_action('litespeed_purge_all');

        /** Other caching plugins or hosts can hook in here. */
        do_action('rijritme_purge_page_cache');
    }
}
