<?php
declare(strict_types=1);

namespace SMF;

use SMF\Feeds\Facebook;
use SMF\Feeds\Instagram;
use SMF\Feeds\LinkedIn;
use SMF\Feeds\Twitter;
use SMF\Feeds\Vimeo;
use SMF\Feeds\YouTube;

/** Holt Feeds, cached sie in der DB (items) und pflegt last_fetch/last_error. */
final class FeedService
{
    public static function networks(): array
    {
        return ['youtube', 'vimeo', 'twitter', 'facebook', 'instagram', 'linkedin'];
    }

    public static function networkLabels(): array
    {
        return [
            'youtube'   => 'YouTube',
            'vimeo'     => 'Vimeo',
            'twitter'   => 'X/Twitter',
            'facebook'  => 'Facebook',
            'instagram' => 'Instagram',
            'linkedin'  => 'LinkedIn',
        ];
    }

    /** Kennung-Hinweise fürs Admin-Formular. */
    public static function identifierHints(): array
    {
        return [
            'youtube'   => 'Channel-ID (UC…), @handle (braucht API-Key) oder Legacy-Benutzername',
            'vimeo'     => 'Benutzername, channels/<name> oder groups/<name>',
            'twitter'   => '@benutzername oder numerische User-ID',
            'facebook'  => 'Seiten-ID oder Seiten-Name',
            'instagram' => 'numerische Instagram-Account-ID (Business/Creator)',
            'linkedin'  => 'Organisations-ID (numerisch) oder urn:li:organization:… / urn:li:person:…',
        ];
    }

    /** Netzwerk-Config: config.php-Defaults, darüber DB-Settings (Admin). */
    public static function networkConfig(string $network): array
    {
        $cfg = smf_config()['networks'][$network] ?? [];
        if (!is_array($cfg)) {
            $cfg = [];
        }
        $db = Settings::get('network.' . $network);
        if (is_array($db)) {
            $cfg = array_merge($cfg, $db);
        }
        return $cfg;
    }

    public static function fetcher(string $network): Fetcher
    {
        return match ($network) {
            'youtube'   => new YouTube(),
            'vimeo'     => new Vimeo(),
            'twitter'   => new Twitter(),
            'facebook'  => new Facebook(),
            'instagram' => new Instagram(),
            'linkedin'  => new LinkedIn(),
            default     => throw new \InvalidArgumentException("Unbekanntes Netzwerk: $network"),
        };
    }

    /** @return array{ok:bool,count:int,error:?string} */
    public static function refreshFeed(int $feedId): array
    {
        $pdo = Db::pdo();
        $st = $pdo->prepare('SELECT * FROM feeds WHERE id = ?');
        $st->execute([$feedId]);
        $feed = $st->fetch();
        if (!$feed) {
            return ['ok' => false, 'count' => 0, 'error' => 'Feed nicht gefunden'];
        }
        try {
            $items = self::fetcher((string)$feed['network'])
                ->fetch((string)$feed['identifier'], self::networkConfig((string)$feed['network']));
            $count = 0;
            foreach ($items as $it) {
                self::upsertItem($feedId, $it);
                $count++;
            }
            $st = $pdo->prepare('UPDATE feeds SET last_fetch = ?, last_error = NULL WHERE id = ?');
            $st->execute([date('Y-m-d H:i:s'), $feedId]);
            return ['ok' => true, 'count' => $count, 'error' => null];
        } catch (\Throwable $e) {
            $st = $pdo->prepare('UPDATE feeds SET last_error = ? WHERE id = ?');
            $st->execute([mb_substr($e->getMessage(), 0, 1000), $feedId]);
            return ['ok' => false, 'count' => 0, 'error' => $e->getMessage()];
        }
    }

    /** @param array<string,mixed> $it */
    private static function upsertItem(int $feedId, array $it): void
    {
        $pdo = Db::pdo();
        $cols = 'feed_id, external_id, author_name, author_handle, author_avatar, content, permalink, image_url, published_at, likes, raw, fetched_at';
        $vals = [$feedId, (string)$it['external_id'], $it['author_name'] ?? null, $it['author_handle'] ?? null,
            $it['author_avatar'] ?? null, $it['content'] ?? null, $it['permalink'] ?? null, $it['image_url'] ?? null,
            $it['published_at'] ?? null, (int)($it['likes'] ?? 0), $it['raw'] ?? null, date('Y-m-d H:i:s')];
        $ph = rtrim(str_repeat('?,', count($vals)), ',');
        if (Db::driver() === 'sqlite') {
            $sql = "INSERT INTO items ($cols) VALUES ($ph) ON CONFLICT(feed_id, external_id) DO UPDATE SET "
                . 'author_name=excluded.author_name, author_handle=excluded.author_handle, author_avatar=excluded.author_avatar, '
                . 'content=excluded.content, permalink=excluded.permalink, image_url=excluded.image_url, published_at=excluded.published_at, '
                . 'likes=excluded.likes, raw=excluded.raw, fetched_at=excluded.fetched_at';
        } else {
            $sql = "INSERT INTO items ($cols) VALUES ($ph) ON DUPLICATE KEY UPDATE "
                . 'author_name=VALUES(author_name), author_handle=VALUES(author_handle), author_avatar=VALUES(author_avatar), '
                . 'content=VALUES(content), permalink=VALUES(permalink), image_url=VALUES(image_url), published_at=VALUES(published_at), '
                . 'likes=VALUES(likes), raw=VALUES(raw), fetched_at=VALUES(fetched_at)';
        }
        $pdo->prepare($sql)->execute($vals);
    }

    /** Alle aktivierten Feeds aktualisieren, die älter als cache_ttl sind (mit Lock gegen Doppel-Läufe). */
    public static function refreshStale(): array
    {
        $lock = Settings::get('refresh_lock', 0);
        if ($lock && (time() - (int)$lock) < 60) {
            return ['skipped' => true, 'refreshed' => []];
        }
        Settings::set('refresh_lock', time());
        try {
            $ttl = Settings::cacheTtl();
            $st = Db::pdo()->query('SELECT id FROM feeds WHERE enabled = 1');
            $refreshed = [];
            foreach ($st->fetchAll() as $row) {
                $feedId = (int)$row['id'];
                $f = Db::pdo()->prepare('SELECT last_fetch FROM feeds WHERE id = ?');
                $f->execute([$feedId]);
                $last = $f->fetchColumn();
                if ($last && (time() - strtotime((string)$last . ' UTC')) < $ttl) {
                    continue;
                }
                $refreshed[] = ['feed_id' => $feedId] + self::refreshFeed($feedId);
            }
            return ['skipped' => false, 'refreshed' => $refreshed];
        } finally {
            Settings::set('refresh_lock', 0);
        }
    }

    /** Alle aktivierten Feeds sofort aktualisieren (Admin-Button / Cron). */
    public static function refreshAll(): array
    {
        $st = Db::pdo()->query('SELECT id FROM feeds WHERE enabled = 1 ORDER BY sort_order, id');
        $out = [];
        foreach ($st->fetchAll() as $row) {
            $feedId = (int)$row['id'];
            $out[] = ['feed_id' => $feedId] + self::refreshFeed($feedId);
        }
        return $out;
    }

    /** Feed-IDs eines Widgets (nur aktivierte Feeds). @return list<int> */
    private static function widgetFeedIds(array $widget): array
    {
        $pdo = Db::pdo();
        $feedIds = json_decode((string)$widget['feeds_json'], true);
        if (!is_array($feedIds) || $feedIds === []) {
            $feedIds = ['all'];
        }
        if ($feedIds === ['all']) {
            $st = $pdo->query('SELECT id FROM feeds WHERE enabled = 1');
            return array_map('intval', array_column($st->fetchAll(), 'id'));
        }
        $feedIds = array_map('intval', $feedIds);
        $st = $pdo->prepare('SELECT id FROM feeds WHERE enabled = 1 AND id IN (' . rtrim(str_repeat('?,', count($feedIds)), ',') . ')');
        $st->execute($feedIds);
        return array_map('intval', array_column($st->fetchAll(), 'id'));
    }

    /** Gesamtzahl Items des Widgets (aktivierte Feeds). */
    public static function widgetItemCount(array $widget): int
    {
        $feedIds = self::widgetFeedIds($widget);
        if (!$feedIds) {
            return 0;
        }
        $in = rtrim(str_repeat('?,', count($feedIds)), ',');
        $st = Db::pdo()->prepare("SELECT COUNT(*) FROM items i JOIN feeds f ON f.id = i.feed_id WHERE i.feed_id IN ($in) AND f.enabled = 1");
        $st->execute($feedIds);
        return (int)$st->fetchColumn();
    }

    /** Gibt es mehr Items als die bereits $shown angezeigten? (für „Weitere laden …“) */
    public static function widgetHasMore(array $widget, int $shown): bool
    {
        return self::widgetItemCount($widget) > $shown;
    }

    /** Items eines Widgets (neueste zuerst, Limit + Offset für „Weitere laden …"). @return list<array<string,mixed>> */
    public static function widgetItems(array $widget, ?int $limit = null, int $start = 0): array
    {
        $pdo = Db::pdo();
        $feedIds = self::widgetFeedIds($widget);
        if (!$feedIds) {
            return [];
        }
        $limit = max(1, min(50, $limit ?? (int)$widget['items_per_page']));
        $start = max(0, $start);
        $fetch = $limit + $start; // genug holen, dann auf [start, start+limit) slicen
        $in = rtrim(str_repeat('?,', count($feedIds)), ',');
        $weights = Settings::weights((int)$widget['id']); // Kanal-Gewichtung pro Widget
        $totalW = array_sum($weights);
        if ($totalW > 0) {
            // Gewichtete Auswahl MIT Mindestrepräsentanz: jeder Kanal mit Items bekommt
            // mindestens 1 Item (sofern limit >= Kanalanzahl), der Rest wird nach % verteilt.
            // Kanal komplett ausblenden -> Feed deaktivieren, nicht Gewicht 0.
            $stF = $pdo->prepare("SELECT id, network FROM feeds WHERE id IN ($in) AND enabled = 1");
            $stF->execute($feedIds);
            $byNet = [];
            foreach ($stF->fetchAll() as $f) {
                $byNet[(string)$f['network']][] = (int)$f['id'];
            }
            $netRows = [];
            foreach ($byNet as $net => $ids) {
                $inN = rtrim(str_repeat('?,', count($ids)), ',');
                $st = $pdo->prepare("SELECT i.*, f.network, f.label AS feed_label FROM items i JOIN feeds f ON f.id = i.feed_id "
                    . "WHERE i.feed_id IN ($inN) AND f.enabled = 1 ORDER BY i.published_at DESC, i.id DESC LIMIT $fetch");
                $st->execute($ids);
                $rowsN = $st->fetchAll();
                if ($rowsN) {
                    $netRows[$net] = $rowsN;
                }
            }
            if (count($netRows) > $limit) {
                // mehr Kanäle als Plätze -> global Neuestes
                $st = $pdo->prepare("SELECT i.*, f.network, f.label AS feed_label FROM items i JOIN feeds f ON f.id = i.feed_id "
                    . "WHERE i.feed_id IN ($in) AND f.enabled = 1 ORDER BY i.published_at DESC, i.id DESC LIMIT $fetch");
                $st->execute($feedIds);
                $rows = array_slice($st->fetchAll(), $start, $limit);
            } else {
                $rest = $limit - count($netRows);
                $picked = [];
                foreach ($netRows as $net => $rowsN) {
                    $extra = (int)floor($rest * ($weights[$net] ?? 0) / $totalW);
                    $picked = array_merge($picked, array_slice($rowsN, 0, 1 + $extra));
                }
                usort($picked, static fn($a, $b) => [$b['published_at'], $b['id']] <=> [$a['published_at'], $a['id']]);
                // Auffüllen (Rundung / zu wenige Items): global Neuestes nachziehen
                if (count($picked) < $start + $limit) {
                    $st = $pdo->prepare("SELECT i.*, f.network, f.label AS feed_label FROM items i JOIN feeds f ON f.id = i.feed_id "
                        . "WHERE i.feed_id IN ($in) AND f.enabled = 1 ORDER BY i.published_at DESC, i.id DESC LIMIT $fetch");
                    $st->execute($feedIds);
                    $have = array_map('intval', array_column($picked, 'id'));
                    foreach ($st->fetchAll() as $r) {
                        if (count($picked) >= $start + $limit) { break; }
                        if (!in_array((int)$r['id'], $have, true)) { $picked[] = $r; }
                    }
                    usort($picked, static fn($a, $b) => [$b['published_at'], $b['id']] <=> [$a['published_at'], $a['id']]);
                }
                $rows = array_slice($picked, $start, $limit);
            }
        } else {
            $sql = "SELECT i.*, f.network, f.label AS feed_label FROM items i JOIN feeds f ON f.id = i.feed_id "
                . "WHERE i.feed_id IN ($in) AND f.enabled = 1 ORDER BY i.published_at DESC, i.id DESC LIMIT $fetch";
            $st = $pdo->prepare($sql);
            $st->execute($feedIds);
            $rows = array_slice($st->fetchAll(), $start, $limit);
        }
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id'            => (int)$r['id'],
                'network'       => (string)$r['network'],
                'feed_label'    => (string)$r['feed_label'],
                'author_name'   => (string)($r['author_name'] ?? ''),
                'author_handle' => (string)($r['author_handle'] ?? ''),
                'author_avatar' => Util::safeUrl($r['author_avatar'] ?? null),
                'content'       => (string)($r['content'] ?? ''),
                'permalink'     => Util::safeUrl($r['permalink'] ?? null),
                'image_url'     => Util::safeUrl($r['image_url'] ?? null),
                'published_at'  => (string)($r['published_at'] ?? ''),
                'time_ago'      => Util::timeAgo((string)($r['published_at'] ?? '')),
                'likes'         => (int)($r['likes'] ?? 0),
            ];
        }
        return $out;
    }
}
