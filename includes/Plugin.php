<?php

namespace Rijritme;

/** Wires hooks; keeps the cron event in place while an address is set. */
final class Plugin
{
    public static function boot(): void
    {
        add_action('init', [Shortcodes::class, 'register']);
        add_action('init', [self::class, 'ensureScheduled']);
        add_action(Refresher::HOOK, [Refresher::class, 'cron'], 10, 0);
        TrialLessonForm::boot();
        Updater::boot();

        if (is_admin()) {
            Admin::boot();
            Dashboard::boot();
        }
    }

    public static function activate(): void
    {
        self::ensureScheduled();
    }

    public static function deactivate(): void
    {
        wp_clear_scheduled_hook(Refresher::HOOK);
    }

    public static function ensureScheduled(): void
    {
        if (Settings::url() === '') {
            return;
        }

        if (! wp_next_scheduled(Refresher::HOOK)) {
            wp_schedule_event(time() + 60, Settings::interval(), Refresher::HOOK);
        }
    }

    public static function reschedule(): void
    {
        wp_clear_scheduled_hook(Refresher::HOOK);
        self::ensureScheduled();
    }
}
