<?php
declare(strict_types=1);

namespace SMF\Feeds;

use SMF\Fetcher;
use SMF\Http;
use SMF\Util;

/** YouTube: öffentlicher RSS-Feed (kein API-Key nötig für Channel-IDs/Legacy-User). */
final class YouTube implements Fetcher
{
    public static function network(): string
    {
        return 'youtube';
    }

    public function fetch(string $identifier, array $cfg): array
    {
        $base = (string)($cfg['base'] ?? 'https://www.youtube.com/feeds/videos.xml');
        $apiKey = (string)($cfg['api_key'] ?? '');

        if (preg_match('/^UC[\w-]{20,}$/', $identifier)) {
            $url = $base . '?channel_id=' . rawurlencode($identifier);
        } elseif (str_starts_with($identifier, '@') && $apiKey !== '') {
            $ch = Http::getJson('https://www.googleapis.com/youtube/v3/channels?part=id&forHandle='
                . rawurlencode(substr($identifier, 1)) . '&key=' . rawurlencode($apiKey));
            $cid = $ch['items'][0]['id'] ?? null;
            if (!$cid) {
                throw new \RuntimeException("YouTube: Channel zu $identifier nicht gefunden");
            }
            $url = $base . '?channel_id=' . rawurlencode((string)$cid);
        } elseif (str_starts_with($identifier, '@')) {
            throw new \RuntimeException('YouTube: Für @handles wird ein API-Key in den Einstellungen benötigt');
        } else {
            $url = $base . '?user=' . rawurlencode($identifier);
        }

        [, $xml] = Http::get($url);
        return $this->parse($xml, $identifier);
    }

    /** @return list<array<string, mixed>> */
    private function parse(string $xml, string $identifier): array
    {
        $sx = @simplexml_load_string($xml);
        if ($sx === false) {
            throw new \RuntimeException('YouTube: RSS-Antwort nicht parsbar');
        }
        $items = [];
        foreach ($sx->entry as $e) {
            $yt = $e->children('http://www.youtube.com/xml/schemas/2015');
            $media = $e->children('http://search.yahoo.com/mrss/');
            // YouTube packt description/thumbnail in <media:group> — beides unterstützen:
            $group = $media->group ?? null;
            $desc = trim((string)($group && isset($group->description) ? $group->description : ($media->description ?? '')));
            $thumbs = ($group && isset($group->thumbnail)) ? $group->thumbnail : $media->thumbnail;
            $videoId = trim((string)$yt->videoId);
            $thumb = '';
            foreach ($thumbs as $t) {
                // Attributzugriff auf namespaced Elemente nur via attributes() (nicht $t['url'])
                $u = (string)($t->attributes()['url'] ?? '');
                if ($u !== '') {
                    $thumb = $u; // letzte (größte) gewinnt
                }
            }
            $items[] = [
                'external_id'   => $videoId !== '' ? $videoId : (string)$e->id,
                'author_name'   => (string)$e->author->name,
                'author_handle' => str_starts_with($identifier, '@') ? $identifier : '@' . $identifier,
                'author_avatar' => '',
                'content'       => trim((string)$e->title) . "\n\n" . $desc,
                'permalink'     => (string)$e->link['href'],
                'image_url'     => $thumb,
                'published_at'  => Util::toMysql((string)$e->published),
                'likes'         => 0,
                'raw'           => (string)json_encode($e, JSON_UNESCAPED_UNICODE),
            ];
        }
        return $items;
    }
}
