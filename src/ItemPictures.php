<?php
declare(strict_types=1);

namespace App;

/**
 * One picture per item, kept in data/uploads/items (never reachable by URL directly; served by
 * GameController::picture to people in the game). The browser shrinks photos before uploading;
 * with GD the server shrinks and re-encodes as well (which also drops metadata such as GPS).
 */
final class ItemPictures
{
    private const MAX_SIDE = 1200;
    private const MAX_UPLOAD = 12 * 1024 * 1024;
    private const MAX_READY = 2 * 1024 * 1024;
    private const TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
    private const MIME = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];

    public static function dir(): string
    {
        return App::dataDir() . '/uploads/items';
    }

    public static function url(array $game, array $item): ?string
    {
        return !empty($item['picture'])
            ? url('/g/' . $game['id'] . '/items/' . $item['id'] . '/picture', ['v' => pathinfo((string) $item['picture'], PATHINFO_FILENAME)])
            : null;
    }

    /** Store an uploaded picture for an item (replacing an old one). Returns an error message, or null. */
    public static function save(array $item, array $upload): ?string
    {
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $upload['tmp_name'])) {
            return t(($upload['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || ($upload['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE ? 'picture.err_big' : 'picture.err_upload');
        }
        $info = @getimagesize((string) $upload['tmp_name']);
        if ($info === false || !isset(self::TYPES[$info[2]])) {
            return t('picture.err_type');
        }
        $size = (int) $upload['size'];
        $bytes = (string) file_get_contents((string) $upload['tmp_name']);
        if (self::canResize() && $info[2] !== IMAGETYPE_GIF) {
            if ($size > self::MAX_UPLOAD) {
                return t('picture.err_big');
            }
            $data = self::resize($bytes, $info[2] === IMAGETYPE_PNG);
            $ext = $info[2] === IMAGETYPE_PNG ? 'png' : 'jpg';
        } else {
            if ($size > self::MAX_READY) {
                return t('picture.err_big');
            }
            $data = $bytes;
            $ext = self::TYPES[$info[2]];
        }
        if ($data === null || $data === '') {
            return t('picture.err_type');
        }
        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            return t('picture.err_upload');
        }
        $name = 'g' . $item['game_id'] . '-i' . $item['id'] . '-' . bin2hex(random_bytes(5)) . '.' . $ext;
        if (file_put_contents($dir . '/' . $name, $data) === false) {
            return t('picture.err_upload');
        }
        self::deleteFile($item['picture'] ?? null);
        App::db()->run('UPDATE items SET picture = ? WHERE id = ?', [$name, $item['id']]);
        return null;
    }

    public static function remove(array $item): void
    {
        self::deleteFile($item['picture'] ?? null);
        App::db()->run('UPDATE items SET picture = NULL WHERE id = ?', [$item['id']]);
    }

    public static function deleteFile(?string $name): void
    {
        if ($name) {
            @unlink(self::dir() . '/' . basename($name));
        }
    }

    /** All pictures of a game (when the game is deleted). */
    public static function removeGame(int $gameId): void
    {
        foreach (glob(self::dir() . '/g' . $gameId . '-i*') ?: [] as $file) {
            @unlink($file);
        }
    }

    /** A copied game gets its own copies of the pictures. */
    public static function copy(?string $name, int $gameId, int $itemId): ?string
    {
        if (!$name || !is_file(self::dir() . '/' . basename($name))) {
            return null;
        }
        $new = 'g' . $gameId . '-i' . $itemId . '-' . bin2hex(random_bytes(5)) . '.' . pathinfo($name, PATHINFO_EXTENSION);
        return @copy(self::dir() . '/' . basename($name), self::dir() . '/' . $new) ? $new : null;
    }

    public static function send(?string $name): never
    {
        $file = $name ? self::dir() . '/' . basename($name) : '';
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

    private static function canResize(): bool
    {
        return function_exists('imagecreatefromstring') && function_exists('imagecopyresampled') && function_exists('imagejpeg');
    }

    /** Fit inside MAX_SIDE and re-encode (drops metadata). PNG stays PNG so transparency survives. */
    private static function resize(string $bytes, bool $png): ?string
    {
        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1.0, self::MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        if ($png) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        } else {
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        $png ? imagepng($dst, null, 6) : imagejpeg($dst, null, 85);
        return (string) ob_get_clean();
    }
}
