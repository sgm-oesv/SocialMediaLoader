<?php
declare(strict_types=1);

namespace SMF;

final class Util
{
    /** HTML-escaping für ALLE Ausgaben fremder Inhalte (Feeds, Autorennamen, URLs). */
    public static function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** ISO-8601 o.ä. -> MySQL-DATETIME (UTC). */
    public static function toMysql(string $iso): string
    {
        $t = strtotime($iso);
        return $t ? gmdate('Y-m-d H:i:s', $t) : gmdate('Y-m-d H:i:s');
    }

    public static function timeAgo(string $mysqlDate): string
    {
        $t = strtotime($mysqlDate . ' UTC');
        if (!$t) {
            return $mysqlDate;
        }
        $d = time() - $t;
        if ($d < 60)    return 'gerade eben';
        if ($d < 3600)  return (int)floor($d / 60) . ' Min.';
        if ($d < 86400) return (int)floor($d / 3600) . ' Std.';
        if ($d < 604800) return (int)floor($d / 86400) . ' T.';
        return gmdate('d.m.Y', $t);
    }

    public static function truncate(string $text, int $max): string
    {
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
    }

    /** Nur http(s)-URLs durchlassen (für permalink/image/avatar). */
    public static function safeUrl(?string $url): string
    {
        $url = trim((string)$url);
        return preg_match('#^https?://#i', $url) ? $url : '';
    }
}
