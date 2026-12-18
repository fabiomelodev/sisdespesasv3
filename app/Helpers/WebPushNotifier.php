<?php

namespace App\Helpers;

use App\Models\PushSubscription;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class WebPushNotifier
{
    public static function isConfigured(): bool
    {
        return filled(config('webpush.vapid.public_key')) && filled(config('webpush.vapid.private_key'));
    }

    /**
     * Envia a notificação para todos os dispositivos inscritos e remove as
     * inscrições que o serviço de push informou como expiradas.
     *
     * @return array{sent: int, failed: int, removed: int}
     */
    public static function sendToAll(string $title, string $body, string $url, ?string $tag = null): array
    {
        $webPush = new WebPush([
            'VAPID' => [
                'subject' => config('webpush.vapid.subject'),
                'publicKey' => config('webpush.vapid.public_key'),
                'privateKey' => config('webpush.vapid.private_key'),
            ],
        ], ['TTL' => 86400]);

        $payload = json_encode(['title' => $title, 'body' => $body, 'url' => $url, 'tag' => $tag]);

        foreach (PushSubscription::all() as $subscription) {
            $webPush->queueNotification(Subscription::create([
                'endpoint' => $subscription->endpoint,
                'publicKey' => $subscription->p256dh,
                'authToken' => $subscription->auth,
                'contentEncoding' => 'aes128gcm',
            ]), $payload);
        }

        $result = ['sent' => 0, 'failed' => 0, 'removed' => 0];

        foreach ($webPush->flush() as $report) {
            if ($report->isSuccess()) {
                $result['sent']++;

                continue;
            }

            if ($report->isSubscriptionExpired()) {
                PushSubscription::where('endpoint', $report->getEndpoint())->delete();
                $result['removed']++;

                continue;
            }

            $result['failed']++;
        }

        return $result;
    }
}
