<?php
declare(strict_types=1);

namespace SMF\Feeds;

use SMF\Fetcher;
use SMF\Http;
use SMF\Util;

/** Instagram (Business/Creator) über Graph API. Kennung: numerische IG-Account-ID. */
final class Instagram implements Fetcher
{
    public static function network(): string
    {
        return 'instagram';
    }

    public function fetch(string $identifier, array $cfg): array
    {
        $graph = rtrim((string)($cfg['graph'] ?? 'https://graph.facebook.com/v21.0'), '/');
        $token = (string)($cfg['access_token'] ?? '');
        if ($token === '') {
            throw new \RuntimeException('Instagram: Access-Token fehlt (Admin -> Einstellungen)');
        }
        $url = "$graph/" . rawurlencode($identifier)
            . '/media?fields=id,caption,media_type,media_url,permalink,thumbnail_url,timestamp,username,like_count'
            . '&limit=25&access_token=' . rawurlencode($token);
        $data = Http::getJson($url);

        $items = [];
        foreach (($data['data'] ?? []) as $m) {
            $isVideo = ($m['media_type'] ?? '') === 'VIDEO';
            $items[] = [
                'external_id'   => (string)$m['id'],
                'author_name'   => (string)($m['username'] ?? $identifier),
                'author_handle' => '@' . (string)($m['username'] ?? ''),
                'author_avatar' => '',
                'content'       => (string)($m['caption'] ?? ''),
                'permalink'     => (string)($m['permalink'] ?? ''),
                'image_url'     => $isVideo ? (string)($m['thumbnail_url'] ?? $m['media_url'] ?? '') : (string)($m['media_url'] ?? ''),
                'published_at'  => Util::toMysql((string)($m['timestamp'] ?? 'now')),
                'likes'         => (int)($m['like_count'] ?? 0),
                'raw'           => (string)json_encode($m, JSON_UNESCAPED_UNICODE),
            ];
        }
        return $items;
    }
}
