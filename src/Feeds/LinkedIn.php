<?php
declare(strict_types=1);

namespace SMF\Feeds;

use SMF\Fetcher;
use SMF\Http;
use SMF\Util;

/** LinkedIn: UGC-Posts einer Organisation. Kennung: Organisations-ID (numerisch oder urn:...). */
final class LinkedIn implements Fetcher
{
    public static function network(): string
    {
        return 'linkedin';
    }

    public function fetch(string $identifier, array $cfg): array
    {
        $api = rtrim((string)($cfg['api'] ?? 'https://api.linkedin.com/v2'), '/');
        $token = (string)($cfg['access_token'] ?? '');
        if ($token === '') {
            throw new \RuntimeException('LinkedIn: Access-Token fehlt (Admin -> Einstellungen)');
        }
        $headers = [
            'Authorization: Bearer ' . $token,
            'X-Restli-Protocol-Version: 2.0.0',
        ];
        $urn = str_starts_with($identifier, 'urn:') ? $identifier : 'urn:li:organization:' . $identifier;
        $orgId = str_starts_with($identifier, 'urn:') ? substr($identifier, strrpos($identifier, ':') + 1) : $identifier;

        $org = Http::getJson("$api/organizations/" . rawurlencode($orgId) . '?projection=(id,localizedName)', $headers);
        $orgName = (string)($org['localizedName'] ?? $orgId);

        $url = "$api/ugcPosts?q=authors&authors=" . rawurlencode($urn) . '&count=25';
        $data = Http::getJson($url, $headers);

        $items = [];
        foreach (($data['elements'] ?? []) as $el) {
            $id = (string)($el['id'] ?? '');
            $text = $el['specificContent']['com.linkedin.ugc.ShareContent']['shareCommentary']['text'] ?? '';
            $ts = isset($el['created']['time']) ? gmdate('Y-m-d H:i:s', (int)($el['created']['time'] / 1000)) : gmdate('Y-m-d H:i:s');
            $items[] = [
                'external_id'   => $id,
                'author_name'   => $orgName,
                'author_handle' => 'linkedin.com/company/' . $orgId,
                'author_avatar' => '',
                'content'       => (string)$text,
                'permalink'     => $id !== '' ? 'https://www.linkedin.com/feed/update/' . rawurlencode($id) . '/' : '',
                'image_url'     => '',
                'published_at'  => $ts,
                'likes'         => 0,
                'raw'           => (string)json_encode($el, JSON_UNESCAPED_UNICODE),
            ];
        }
        return $items;
    }
}
