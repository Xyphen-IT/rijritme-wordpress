<?php

namespace Rijritme;

/**
 * The last good price list, kept in a non-autoloaded option. Deliberately not a transient: an object
 * cache may evict transients, and then a page view would have to ask Rijritme again.
 */
final class Store
{
    public const OPTION = 'rijritme_prices';

    /** @var array|null */
    private static $memo;

    /** @return array{data: ?array, etag: ?string, fetched_at: int, checked_at: int, error: ?string} */
    public static function get(): array
    {
        if (self::$memo === null) {
            $stored = get_option(self::OPTION, []);
            self::$memo = array_merge(self::empty(), is_array($stored) ? $stored : []);
        }

        return self::$memo;
    }

    public static function put(array $state): void
    {
        self::$memo = array_merge(self::empty(), $state);
        update_option(self::OPTION, self::$memo, false);
    }

    public static function clear(): void
    {
        self::$memo = null;
        delete_option(self::OPTION);
    }

    /** Forget the in-request copy (tests, and after another process wrote the option). */
    public static function flushMemo(): void
    {
        self::$memo = null;
    }

    /** @return list<array<string, mixed>> */
    public static function packages(): array
    {
        $data = self::get()['data'];

        return is_array($data) && isset($data['packages']) && is_array($data['packages']) ? $data['packages'] : [];
    }

    /** @return array<string, mixed>|null */
    public static function package(string $slug): ?array
    {
        foreach (self::packages() as $package) {
            if ($package['slug'] === $slug) {
                return $package;
            }
        }

        return null;
    }

    public static function vatIncluded(): bool
    {
        $data = self::get()['data'];

        return ! is_array($data) || ! empty($data['vat_included']);
    }

    private static function empty(): array
    {
        return ['data' => null, 'etag' => null, 'fetched_at' => 0, 'checked_at' => 0, 'error' => null];
    }
}
