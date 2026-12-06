<?php
declare(strict_types=1);

namespace SMF\Feeds;

use SMF\Fetcher;
use SMF\Http;
use SMF\Util;

/** Facebook-Seiten-Feed über Graph API. Kennung: Seiten-ID oder Seiten-Name. */
final class Facebook implements Fetcher
{
    public static function network(): string
    {
        return 'facebook';
    }

    public function fetch(string $identifier, array $cfg): array
    {
        $graph = rtrim((string)($cfg['graph'] ?? 'https://graph.facebook.com/v21.0'), '/');
        $token = (string)($cfg['access_token'] ?? '');
        if ($token === '') {
            throw new \RuntimeException('Facebook: Access-Token fehlt (Admin -> Einstellungen)');
        }
        $url = "$graph/" . rawurlencode($identifier)
            . '/feed?fields=id,message,created_time,permalink_url,full_picture,from{name,picture{url}},likes.summary(true)'
            . '&limit=25&access_token=' . rawurlencode($token);
        $data = Http::getJson($url);

        $items = [];
        foreach (($data['data'] ?? []) as $p) {
            $items[] = [
                'external_id'   => (string)$p['id'],
                'author_name'   => (string)($p['from']['name'] ?? $identifier),
                'author_handle' => 'facebook.com',
                'author_avatar' => (string)($p['from']['picture']['data']['url'] ?? ''),
                'content'       => (string)($p['message'] ?? ''),
                'permalink'     => (string)($p['permalink_url'] ?? ''),
                'image_url'     => (string)($p['full_picture'] ?? ''),
                'published_at'  => Util::toMysql((string)($p['created_time'] ?? 'now')),
                'likes'         => (int)($p['likes']['summary']['total_count'] ?? 0),
                'raw'           => (string)json_encode($p, JSON_UNESCAPED_UNICODE),
            ];
        }
        return $items;
    }
}
