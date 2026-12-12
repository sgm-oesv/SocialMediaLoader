<?php
declare(strict_types=1);

namespace SMF\Feeds;

use SMF\Fetcher;
use SMF\Http;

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
        // optional: feste API-Version (z. B. 202501) — in den Einstellungen als „version“
        if (!empty($cfg['version'])) {
            $headers[] = 'LinkedIn-Version: ' . $cfg['version'];
        }
        // Kennung: Organisations-ID / urn:li:organization:... ODER Person: urn:li:person:... / person:...
        if (str_starts_with($identifier, 'urn:li:person:')) {
            $urn = $identifier;
        } elseif (str_starts_with($identifier, 'person:')) {
            $urn = 'urn:li:person:' . substr($identifier, 7);
        } elseif (str_starts_with($identifier, 'urn:')) {
            $urn = $identifier;
        } else {
            $urn = 'urn:li:organization:' . $identifier;
        }
        $orgId = substr($urn, (int)strrpos($urn, ':') + 1);

        // Anzeigename nur best-effort (403 ACCESS_DENIED organizations.GET.NO_VERSION ist ohne
        // Extra-Recht normal) — Fallback auf die ID:
        $orgName = 'LinkedIn ' . $orgId;
        if (str_contains($urn, ':organization:')) {
            try {
                $org = Http::getJson("$api/organizations/" . rawurlencode($orgId) . '?projection=(id,localizedName)', $headers);
                if (!empty($org['localizedName'])) {
                    $orgName = (string)$org['localizedName'];
                }
            } catch (\Throwable $e) {
                // ignorieren — Name ist optional
            }
        }

        // Primär: ugcPosts (braucht r_organization_social). Bei 403 Fallback auf älteres /shares.
        // WICHTIG: "authors" erwartet List(<urn>) mit LITERALEN Klammern, nur das URN kodiert —
        // also List(urn%3Ali%3Aorganization%3A...) NICHT List%28...%29 (sonst 403 "Field Value
        // validation failed ... [/authors]"; Doku: Klammern in Params NICHT encoden).
        $authors = 'List(' . rawurlencode($urn) . ')';
        $err = null;
        try {
            $data = Http::getJson("$api/ugcPosts?q=authors&authors=$authors&count=25", $headers);
        } catch (\Throwable $e) {
            $err = $e;
            try {
                $data = Http::getJson("$api/shares?q=owners&owners=" . rawurlencode($urn) . '&count=25', $headers);
            } catch (\Throwable $e2) {
                throw new \RuntimeException(self::hint($err->getMessage()));
            }
        }

        $items = [];
        foreach (($data['elements'] ?? []) as $el) {
            $id = (string)($el['id'] ?? '');
            // ugcPosts- und shares-Formulierungen abdecken:
            $text = $el['specificContent']['com.linkedin.ugc.ShareContent']['shareCommentary']['text']
                ?? ($el['text']['text'] ?? '');
            // Bild: rekursiv in ShareContent/Share nach originalUrl bzw. thumbnails[].image suchen
            // (media.licdn.com; deckt Image-, Video-, Artikel- und Legacy-Share-Formate ab).
            $img = self::findImage($el['specificContent']['com.linkedin.ugc.ShareContent'] ?? $el);
            $ts = isset($el['created']['time']) ? gmdate('Y-m-d H:i:s', (int)($el['created']['time'] / 1000)) : gmdate('Y-m-d H:i:s');
            $items[] = [
                'external_id'   => $id,
                'author_name'   => $orgName,
                'author_handle' => 'linkedin.com/company/' . $orgId,
                'author_avatar' => '',
                'content'       => (string)$text,
                'permalink'     => $id !== '' ? 'https://www.linkedin.com/feed/update/' . rawurlencode($id) . '/' : '',
                'image_url'     => $img,
                'published_at'  => $ts,
                'likes'         => 0,
                'raw'           => (string)json_encode($el, JSON_UNESCAPED_UNICODE),
            ];
        }
        return $items;
    }

    /** Erste http(s)-Bild-URL in einem JSON-Knoten (originalUrl oder thumbnails[].image), rekursiv. */
    private static function findImage(array $node): string
    {
        if (!empty($node['originalUrl']) && is_string($node['originalUrl']) && preg_match('#^https?://#i', $node['originalUrl'])) {
            return (string)$node['originalUrl'];
        }
        if (!empty($node['thumbnails']) && is_array($node['thumbnails'])) {
            foreach ($node['thumbnails'] as $t) {
                if (!empty($t['image']) && preg_match('#^https?://#i', (string)$t['image'])) {
                    return (string)$t['image'];
                }
            }
        }
        foreach ($node as $k => $v) {
            if ($k === 'originalUrl' || $k === 'thumbnails' || !is_array($v)) {
                continue;
            }
            $found = self::findImage($v);
            if ($found !== '') {
                return $found;
            }
        }
        return '';
    }

    /** LinkedIn-403 in eine verständliche, handlungsleitende Meldung übersetzen. */
    private static function hint(string $msg): string
    {
        if (str_contains($msg, 'Field Value validation failed') || str_contains($msg, '[/authors]')) {
            return 'LinkedIn: Parameter „authors“ muss als List(urn%3Ali%3A…) mit LITERALEN Klammern übergeben werden '
                . '(nicht List%28…%29, nicht nacktes urn:li:…). Bitte App aktualisieren (git pull). '
                . 'Originalfehler: ' . mb_substr($msg, 0, 300);
        }
        if (str_contains($msg, '403') || str_contains($msg, 'ACCESS_DENIED')) {
            return 'LinkedIn verweigert den Zugriff (403 ACCESS_DENIED). Voraussetzungen: LinkedIn-App mit Produkt '
                . '„Share on LinkedIn“ und Scope r_organization_social (linkedin.com/developers -> App -> Produkte), '
                . 'frischer OAuth2-Token (gültig 60 Tage), und du musst Admin der Organisation ' . 'urn:li:organization:<ID> sein. '
                . 'Originalfehler: ' . mb_substr($msg, 0, 300);
        }
        return $msg;
    }
}
