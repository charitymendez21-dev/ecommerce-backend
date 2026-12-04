<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

abstract class QueuedShopNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    /**
     * @return list<string>
     */
    protected function channels(): array
    {
        return config('shop.notifications.mail_enabled') ? ['database', 'mail'] : ['database'];
    }

    protected function frontendUrl(string $path): string
    {
        return rtrim(config('app.frontend_url'), '/').$path;
    }
}
