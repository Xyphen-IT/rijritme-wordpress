<?php

namespace Rijritme;

/**
 * Offers new versions from the GitHub releases of the public repository.
 * WordPress calls the filter only for plugins whose Update URI host is github.com.
 */
final class Updater
{
    public const UPDATE_URI = 'https://github.com/Xyphen-IT/rijritme-wordpress';
    public const API = 'https://api.github.com/repos/Xyphen-IT/rijritme-wordpress/releases/latest';
    public const TRANSIENT = 'rijritme_latest_release';
    public const CHECK_TTL = 12 * HOUR_IN_SECONDS;
    public const RETRY_TTL = HOUR_IN_SECONDS;

    public static function boot(): void
    {
        add_filter('update_plugins_github.com', [self::class, 'offer'], 10, 3);
    }

    /**
     * @param array|false $update
     * @param array $pluginData
     * @return array|false
     */
    public static function offer($update, $pluginData, string $pluginFile)
    {
        if ($update || ($pluginData['UpdateURI'] ?? '') !== self::UPDATE_URI) {
            return $update;
        }

        $release = self::latest();
        if ($release === null) {
            return false;
        }

        return [
            'id' => self::UPDATE_URI,
            'slug' => dirname($pluginFile),
            'version' => $release['version'],
            'url' => $release['url'],
            'package' => $release['package'],
            'requires_php' => '7.4',
        ];
    }

    /** @return array{version: string, url: string, package: string}|null */
    public static function latest(): ?array
    {
        $cached = get_transient(self::TRANSIENT);
        if (is_array($cached)) {
            return $cached['release'];
        }

        $release = self::fetch();
        set_transient(self::TRANSIENT, ['release' => $release], $release === null ? self::RETRY_TTL : self::CHECK_TTL);

        return $release;
    }

    /** @return array{version: string, url: string, package: string}|null */
    private static function fetch(): ?array
    {
        $response = wp_remote_get(self::API, [
            'timeout' => 5,
            'headers' => ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'rijritme-wordpress/'.RIJRITME_VERSION],
        ]);
        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }

        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if (! is_array($body) || ! empty($body['draft']) || ! empty($body['prerelease'])) {
            return null;
        }

        $version = ltrim((string) ($body['tag_name'] ?? ''), 'vV');
        if (! preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            return null;
        }

        foreach ((array) ($body['assets'] ?? []) as $asset) {
            $name = (string) ($asset['name'] ?? '');
            $url = (string) ($asset['browser_download_url'] ?? '');
            if ($name === 'rijritme-'.$version.'.zip' && strpos($url, 'https://github.com/Xyphen-IT/rijritme-wordpress/') === 0) {
                return ['version' => $version, 'url' => (string) ($body['html_url'] ?? self::UPDATE_URI), 'package' => $url];
            }
        }

        return null;
    }
}
