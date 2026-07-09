<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Services\FcmPushService;
use Illuminate\Notifications\Notification;

class FcmChannel
{
    public function __construct(private readonly FcmPushService $fcmPushService) {}

    public function send(mixed $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! method_exists($notification, 'toFcm')) {
            return;
        }

        $payload = $notification->toFcm($notifiable);

        foreach ($notifiable->deviceTokens as $deviceToken) {
            $result = $this->fcmPushService->sendToToken($deviceToken->token, $payload);

            if ($result === 'invalid') {
                $deviceToken->delete();
            }
        }
    }
}
