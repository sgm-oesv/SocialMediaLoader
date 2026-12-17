<?php
declare(strict_types=1);

namespace SMF;

/** Session-Login mit password_hash, ID-Regeneration und IP-Throttle. */
final class Auth
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $name = smf_config()['session_name'] ?? 'SMFADMIN';
        $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        // Session-Save-Path auf echte Schreibbarkeit prüfen (is_writable täuscht bei
        // 1733-Verzeichnissen; open_basedir kann den Pfad ganz blockieren — z. B. Plesk).
        // @ unterdrückt die open_basedir-Warnung im Error-Log. tempnam() würde heimlich
        // auf /tmp ausweichen, deshalb direkt fopen. Bei Problemen Fallback auf das
        // System-Tempverzeichnis (bei Plesk meist /tmp, das in open_basedir erlaubt ist).
        $sp = session_save_path() ?: sys_get_temp_dir();
        $probe = static function (string $dir): bool {
            if ($dir === '' || !@is_dir($dir)) {
                return false;
            }
            $f = $dir . '/.smf_probe_' . bin2hex(random_bytes(4));
            $fh = @fopen($f, 'w');
            if ($fh === false) {
                return false;
            }
            fclose($fh);
            @unlink($f);
            return true;
        };
        if (!$probe($sp)) {
            $tmp = sys_get_temp_dir();
            if ($tmp !== '' && $tmp !== $sp && $probe($tmp)) {
                ini_set('session.save_path', $tmp);
            }
        }
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => $secure,
        ]);
        session_name($name);
        session_start();
    }

    /** @return array{id:int,username:string}|null */
    public static function user(): ?array
    {
        self::start();
        if (empty($_SESSION['uid'])) {
            return null;
        }
        return ['id' => (int)$_SESSION['uid'], 'username' => (string)($_SESSION['uname'] ?? '')];
    }

    public static function requireLogin(): void
    {
        if (self::user() === null) {
            header('Location: login.php');
            exit;
        }
    }

    public static function attempt(string $username, string $password): bool
    {
        self::start();
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'cli');
        $pdo = Db::pdo();

        $st = $pdo->prepare('SELECT fails, blocked_until FROM login_throttle WHERE ip = ?');
        $st->execute([$ip]);
        $throttle = $st->fetch() ?: null;
        if ($throttle && $throttle['blocked_until'] && strtotime((string)$throttle['blocked_until']) > time()) {
            return false; // temporär gesperrt
        }

        $st = $pdo->prepare('SELECT id, username, password_hash FROM users WHERE username = ?');
        $st->execute([$username]);
        $u = $st->fetch();

        if (!$u || !password_verify($password, (string)$u['password_hash'])) {
            $fails = (int)($throttle['fails'] ?? 0) + 1;
            $blocked = $fails >= 5 ? date('Y-m-d H:i:s', time() + 900) : null;
            if (Db::driver() === 'sqlite') {
                $st = $pdo->prepare('INSERT INTO login_throttle (ip, fails, blocked_until) VALUES (?, ?, ?) ON CONFLICT(ip) DO UPDATE SET fails = excluded.fails, blocked_until = excluded.blocked_until');
            } else {
                $st = $pdo->prepare('INSERT INTO login_throttle (ip, fails, blocked_until) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE fails = VALUES(fails), blocked_until = VALUES(blocked_until)');
            }
            $st->execute([$ip, $fails, $blocked]);
            return false;
        }

        $pdo->prepare('DELETE FROM login_throttle WHERE ip = ?')->execute([$ip]);
        $pdo->prepare('UPDATE users SET last_login = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $u['id']]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        $_SESSION['uname'] = (string)$u['username'];
        return true;
    }

    /** Benutzername ändern (Format + Unique prüfen, Session aktualisieren). @return true|string */
    public static function changeUsername(int $userId, string $new)
    {
        self::start();
        $new = trim($new);
        if (!preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $new)) {
            return 'erlaubt: 3–32 Zeichen aus A–Z, a–z, 0–9, _ . -';
        }
        $st = Db::pdo()->prepare('SELECT id FROM users WHERE username = ? AND id <> ?');
        $st->execute([$new, $userId]);
        if ($st->fetch()) {
            return 'bereits vergeben.';
        }
        Db::pdo()->prepare('UPDATE users SET username = ? WHERE id = ?')->execute([$new, $userId]);
        $_SESSION['uname'] = $new;
        return true;
    }

    /** Passwort ändern (altes prüfen, neues setzen). @return true|string true bei Erfolg, sonst Fehlermeldung */
    public static function changePassword(int $userId, string $old, string $new)
    {
        if (mb_strlen($new) < 8) {
            return 'Neues Passwort zu kurz (min. 8 Zeichen).';
        }
        $st = Db::pdo()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $st->execute([$userId]);
        $u = $st->fetch();
        if (!$u || !password_verify($old, (string)$u['password_hash'])) {
            return 'Aktuelles Passwort falsch.';
        }
        Db::pdo()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
        return true;
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', (bool)$p['secure'], (bool)$p['httponly']);
        }
        session_destroy();
    }
}
