<?php
declare(strict_types=1);

namespace App;

final class View
{
    /** Render views/<template>.php inside views/<layout>.php. */
    public static function render(string $template, array $data = [], string $layout = 'layout'): void
    {
        $content = self::partial($template, $data);
        echo self::partial($layout, $data + ['content' => $content]);
    }

    public static function partial(string $template, array $data = []): string
    {
        $file = APP_ROOT . '/views/' . $template . '.php';
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }

    public static function error(int $code, string $message = ''): void
    {
        if (Request::wantsJson()) {
            header('Content-Type: application/json');
            echo json_encode(['error' => (string) $code, 'message' => $message ?: t('error.' . $code)]);
            return;
        }
        self::render('error', ['title' => t('error.' . $code), 'code' => $code, 'message' => $message]);
    }
}
