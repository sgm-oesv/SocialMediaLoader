<?php
declare(strict_types=1);

namespace SMF;

/**
 * Ein Fetcher holt die Beiträge eines Profils/Kanals eines Netzwerks und
 * normalisiert sie auf folgendes Format (alle Strings, likes int):
 *   external_id, author_name, author_handle, author_avatar, content,
 *   permalink, image_url, published_at ('Y-m-d H:i:s' UTC), likes, raw (JSON)
 */
interface Fetcher
{
    public static function network(): string;

    /** @return list<array<string, mixed>> */
    public function fetch(string $identifier, array $cfg): array;
}
