<?php
declare(strict_types=1);

namespace App;

/**
 * Optional profile pictures (one per user, chosen in Settings), kept in data/uploads/avatars
 * (not reachable by URL). Other people only see them through /v/{id}/avatar/{userId}, as members
 * of the same vault.
 *
 * The browser crops and shrinks the picture before uploading (which also drops photo metadata such
 * as GPS position). When the server has GD it re-encodes as well; without GD it only accepts
 * small, already-shrunk images.
 */
final class Avatars
{
    public const SIZE = 400;
    private const MAX_UPLOAD = 8 * 1024 * 1024;
    private const MAX_READY = 400 * 1024;
    private const MAX_READY_SIDE = 1024;
    private const TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    private const MIME = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public static function dir(): string
    {
        return App::dataDir() . '/uploads/avatars';
    }

    /** My own picture (for the top bar and Settings). */
    public static function ownUrl(?string $userAvatar): ?string
    {
        return $userAvatar ? url('/settings/avatar', ['v' => pathinfo($userAvatar, PATHINFO_FILENAME)]) : null;
    }

    /** Store an uploaded picture for a user. Returns an error message, or null. */
    public static function save(int $userId, array $upload): ?string
    {
        [$name, $error] = self::store("u$userId-", $upload);
        if ($error !== null) {
            return $error;
        }
        App::db()->run('UPDATE users SET avatar = ? WHERE id = ?', [$name, $userId]);
        return null;
    }

    public static function remove(int $userId): void
    {
        self::deleteFiles("u$userId-");
        App::db()->run('UPDATE users SET avatar = NULL WHERE id = ?', [$userId]);
    }

    /** Send a user's picture. The caller has checked that the viewer may see it. */
    public static function send(int $userId, ?string $userAvatar): void
    {
        $file = $userAvatar ? self::dir() . "/u$userId-" . basename($userAvatar) : '';
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if ($file === '' || !isset(self::MIME[$ext]) || !is_file($file)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: ' . self::MIME[$ext]);
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: private, max-age=31536000, immutable');
        header('X-Content-Type-Options: nosniff');
        readfile($file);
        exit;
    }

    /** @return array{0: ?string, 1: ?string} */
    private static function store(string $prefix, array $upload): array
    {
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $upload['tmp_name'])) {
            return [null, t(($upload['error'] ?? 0) === UPLOAD_ERR_INI_SIZE ? 'avatar.err_big' : 'avatar.err_upload')];
        }
        $info = @getimagesize((string) $upload['tmp_name']);
        if ($info === false || !isset(self::TYPES[$info[2]])) {
            return [null, t('avatar.err_type')];
        }
        $size = (int) $upload['size'];
        if (self::canResize()) {
            if ($size > self::MAX_UPLOAD) {
                return [null, t('avatar.err_big')];
            }
            $data = self::resize((string) file_get_contents((string) $upload['tmp_name']));
            $ext = 'jpg';
        } else {
            if ($size > self::MAX_READY || $info[0] > self::MAX_READY_SIDE || $info[1] > self::MAX_READY_SIDE) {
                return [null, t('avatar.err_big')];
            }
            $data = (string) file_get_contents((string) $upload['tmp_name']);
            $ext = self::TYPES[$info[2]];
        }
        if ($data === null || $data === '') {
            return [null, t('avatar.err_type')];
        }
        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            return [null, t('avatar.err_upload')];
        }
        $name = bin2hex(random_bytes(6)) . '.' . $ext;
        if (file_put_contents($dir . '/' . $prefix . $name, $data) === false) {
            return [null, t('avatar.err_upload')];
        }
        self::deleteFiles($prefix, $prefix . $name);
        return [$name, null];
    }

    private static function deleteFiles(string $prefix, ?string $keep = null): void
    {
        foreach (glob(self::dir() . '/' . $prefix . '*') ?: [] as $file) {
            if ($keep === null || basename($file) !== $keep) {
                @unlink($file);
            }
        }
    }

    private static function canResize(): bool
    {
        return function_exists('imagecreatefromstring') && function_exists('imagecopyresampled') && function_exists('imagejpeg');
    }

    /** Crop the centre square, scale it to SIZE and re-encode as JPEG (drops all metadata). */
    private static function resize(string $bytes): ?string
    {
        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);
        $dst = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), self::SIZE, self::SIZE, $side, $side);
        ob_start();
        imagejpeg($dst, null, 85);
        return (string) ob_get_clean();
    }
}
