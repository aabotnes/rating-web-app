<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\View;

abstract class Controller
{
    protected function forbidden(): never
    {
        http_response_code(403);
        View::error(403);
        exit;
    }

    protected function notFound(): never
    {
        http_response_code(404);
        View::error(404);
        exit;
    }

    protected function requireUser(): array
    {
        $user = Auth::user();
        if ($user === null) {
            redirect('/login');
        }
        return $user;
    }

    protected function requireAdmin(): array
    {
        $user = $this->requireUser();
        if (!Auth::isAdmin()) {
            http_response_code(403);
            View::error(403);
            exit;
        }
        return $user;
    }

    protected function requireGuest(): void
    {
        if (Auth::check()) {
            redirect('/');
        }
    }

    protected function view(string $template, array $data = []): void
    {
        View::render($template, $data);
    }

    protected function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** Only same-site relative paths, so a form can't bounce users to another site. */
    protected function safeBack(string $path): string
    {
        return (str_starts_with($path, '/') && !str_starts_with($path, '//')) ? $path : '/';
    }
}
