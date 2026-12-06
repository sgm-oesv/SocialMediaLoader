<?php
declare(strict_types=1);

namespace SMF\Feeds;

use SMF\Fetcher;
use SMF\Http;
use SMF\Util;

/** X/Twitter über API v2 (Bearer Token, App-only). Kennung: @handle oder numerische User-ID. */
final class Twitter implements Fetcher
{
    public static function network(): string
    {
        return 'twitter';
    }

    public function fetch(string $identifier, array $cfg): array
    {
        $api = rtrim((string)($cfg['api'] ?? 'https://api.twitter.com/2'), '/');
        $bearer = (string)($cfg['bearer'] ?? '');
        if ($bearer === '') {
            throw new \RuntimeException('Twitter: Bearer-Token fehlt (Admin -> Einstellungen)');
        }
        $h = ['Authorization: Bearer ' . $bearer];

        if (preg_match('/^\d+$/', $identifier)) {
            $user = Http::getJson("$api/users/$identifier?user.fields=profile_image_url,name,username", $h);
            $uid = (string)($user['data']['id'] ?? $identifier);
        } else {
            $user = Http::getJson("$api/users/by/username/" . rawurlencode(ltrim($identifier, '@'))
                . '?user.fields=profile_image_url,name,username', $h);
            $uid = (string)($user['data']['id'] ?? '');
            if ($uid === '') {
                throw new \RuntimeException("Twitter: Benutzer $identifier nicht gefunden");
            }
        }
        $u = $user['data'] ?? [];
        $avatar = str_replace('_normal', '_400x400', (string)($u['profile_image_url'] ?? ''));
        $username = (string)($u['username'] ?? ltrim($identifier, '@'));

        $tweets = Http::getJson("$api/users/$uid/tweets?max_results=25&tweet.fields=created_at,public_metrics"
            . "&expansions=attachments.media_keys&media.fields=url,preview_image_url,type", $h);

        $media = [];
        foreach (($tweets['includes']['media'] ?? []) as $m) {
            $media[(string)$m['media_key']] = $m;
        }

        $items = [];
        foreach (($tweets['data'] ?? []) as $t) {
            $img = '';
            foreach (($t['attachments']['media_keys'] ?? []) as $k) {
                if (isset($media[(string)$k])) {
                    $img = ($media[(string)$k]['type'] ?? '') === 'video'
                        ? (string)($media[(string)$k]['preview_image_url'] ?? '')
                        : (string)($media[(string)$k]['url'] ?? '');
                    break;
                }
            }
            $items[] = [
                'external_id'   => (string)$t['id'],
                'author_name'   => (string)($u['name'] ?? $username),
                'author_handle' => '@' . $username,
                'author_avatar' => $avatar,
                'content'       => (string)($t['text'] ?? ''),
                'permalink'     => 'https://x.com/' . $username . '/status/' . $t['id'],
                'image_url'     => $img,
                'published_at'  => Util::toMysql((string)($t['created_at'] ?? 'now')),
                'likes'         => (int)($t['public_metrics']['like_count'] ?? 0),
                'raw'           => (string)json_encode($t, JSON_UNESCAPED_UNICODE),
            ];
        }
        return $items;
    }
}
