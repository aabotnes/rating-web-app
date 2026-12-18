<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Push;
use App\Request;

/** Settings → Notifications: admins turn push notifications on or off per device. */
final class PushController extends Controller
{
    public function subscribe(): void
    {
        $user = $this->requireAdmin();
        $ok = Push::subscribe(
            (int) $user['id'],
            Request::input('endpoint'),
            Request::input('p256dh'),
            Request::input('auth'),
            Request::input('device')
        );
        $this->json(['ok' => $ok], $ok ? 200 : 422);
    }

    public function unsubscribe(): void
    {
        $user = $this->requireAdmin();
        Push::unsubscribe((int) $user['id'], Request::input('endpoint'));
        $this->json(['ok' => true]);
    }

    public function test(): void
    {
        $user = $this->requireAdmin();
        [$sent, $failed] = Push::toUser((int) $user['id'], [
            'title' => t('push.test_title'),
            'body'  => t('push.test_body'),
            'url'   => absolute_url('/settings'),
            'tag'   => 'test',
        ]);
        $this->json(['ok' => $sent > 0, 'sent' => $sent, 'failed' => $failed]);
    }
}
