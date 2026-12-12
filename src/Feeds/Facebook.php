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
        try {
            $data = Http::getJson($url);
        } catch (\Throwable $e) {
            throw new \RuntimeException(self::hint($e->getMessage()));
        }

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

    /** Facebook-Fehler in handlungsleitende Meldungen übersetzen. */
    private static function hint(string $msg): string
    {
        if (str_contains($msg, 'API access deactivated') || str_contains($msg, 'unarchive') || str_contains($msg, '5258004')) {
            return 'Facebook: App ist bei Meta archiviert/deaktiviert („API access deactivated“, code 200/5258004). '
                . 'Fix: developers.facebook.com -> My Apps -> App -> „Unarchive“/Zugriff wiederherstellen, danach NEUEN Page Access Token holen '
                . '(Graph Explorer /me/accounts, Permissions pages_show_list, pages_read_engagement, pages_read_content) '
                . 'und in Admin -> Einstellungen -> Facebook eintragen. Originalfehler: ' . mb_substr($msg, 0, 300);
        }
        if (str_contains($msg, '(#100)') || str_contains($msg, 'pages_read_engagement') || str_contains($msg, 'Page Public Content Access') || str_contains($msg, 'Page Public Metadata Access')) {
            return 'Facebook: (#100) — der App fehlen die Permission „pages_read_engagement“ bzw. das Feature „Page Public Content Access“ '
                . '(erfordert App Review + Business Verification). Fix: developers.facebook.com -> App -> App Review -> '
                . '„pages_read_engagement“ (ggf. auch „pages_read_content“) beantragen, App in den Live-Modus stellen, '
                . 'NEUEN Page Access Token mit diesen Permissions holen (Graph Explorer /me/accounts) und in Admin -> Einstellungen -> Facebook eintragen. '
                . 'Alternative ohne Review: RSS-Bridge (RSS.app/FetchRSS) der öffentlichen Seite. Originalfehler: ' . mb_substr($msg, 0, 300);
        }
        if (str_contains($msg, '"code":190') || str_contains($msg, 'OAuthException')) {
            return 'Facebook: Token ungültig oder abgelaufen (OAuthException 190) — neuen Page Access Token holen und in '
                . 'Admin -> Einstellungen -> Facebook eintragen. Originalfehler: ' . mb_substr($msg, 0, 300);
        }
        return $msg;
    }
}
