<?php
declare(strict_types=1);

namespace SMF\Feeds;

use SMF\Fetcher;
use SMF\Http;
use SMF\Util;

/** Vimeo: öffentlicher RSS (user/videos/rss, channels/<x>/rss, groups/<x>/rss). */
final class Vimeo implements Fetcher
{
    public static function network(): string
    {
        return 'vimeo';
    }

    public function fetch(string $identifier, array $cfg): array
    {
        $base = rtrim((string)($cfg['base'] ?? 'https://vimeo.com'), '/');
        $id = trim($identifier, '/');
        if (str_contains($id, '/')) {
            $url = $base . '/' . $id . '/rss';               // z. B. channels/staffpicks
        } else {
            $url = $base . '/' . rawurlencode($id) . '/videos/rss';
        }
        [, $xml] = Http::get($url);
        return $this->parse($xml);
    }

    /** @return list<array<string, mixed>> */
    private function parse(string $xml): array
    {
        $sx = @simplexml_load_string($xml);
        if ($sx === false) {
            throw new \RuntimeException('Vimeo: RSS-Antwort nicht parsbar');
        }
        $items = [];
        foreach ($sx->channel->item as $it) {
            $media = $it->children('http://search.yahoo.com/mrss/');
            // Vimeo nutzt teils <media:group> — beides unterstützen:
            $group = $media->group ?? null;
            $desc = trim((string)($group && isset($group->description) ? $group->description : ($media->description ?? '')));
            $thumbs = ($group && isset($group->thumbnail)) ? $group->thumbnail : $media->thumbnail;
            $thumb = '';
            foreach ($thumbs as $t) {
                $u = (string)($t->attributes()['url'] ?? ''); // attributes() statt $t['url'] (Namespace!)
                if ($u !== '') {
                    $thumb = $u;
                }
            }
            $items[] = [
                'external_id'   => (string)$it->guid,
                'author_name'   => (string)$it->children('http://purl.org/dc/elements/1.1/')->creator,
                'author_handle' => 'vimeo.com',
                'author_avatar' => '',
                'content'       => trim((string)$it->title) . "\n\n" . $desc,
                'permalink'     => (string)$it->link,
                'image_url'     => $thumb,
                'published_at'  => Util::toMysql((string)$it->pubDate),
                'likes'         => 0,
                'raw'           => (string)json_encode($it, JSON_UNESCAPED_UNICODE),
            ];
        }
        return $items;
    }
}
