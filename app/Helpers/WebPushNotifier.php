<?php

namespace App\Helpers;

use App\Models\PushSubscription;
use Illuminate\Support\Collection;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class WebPushNotifier
{
    public static function isConfigured(): bool
    {
        return filled(config('webpush.vapid.public_key')) && filled(config('webpush.vapid.private_key'));
    }

    /**
     * Envia a notificação para todos os dispositivos inscritos.
     *
     * @return array{sent: int, failed: int, removed: int, errors: array<int, string>}
     */
    public static function sendToAll(string $title, string $body, string $url, ?string $tag = null): array
    {
        return static::send(PushSubscription::all(), $title, $body, $url, $tag);
    }

    /**
     * Envia a notificação para as inscrições informadas e remove as que o
     * serviço de push informou como expiradas.
     *
     * @param  Collection<int, PushSubscription>  $subscriptions
     * @return array{sent: int, failed: int, removed: int, errors: array<int, string>}
     */
    public static function send(Collection $subscriptions, string $title, string $body, string $url, ?string $tag = null): array
    {
        $webPush = new WebPush([
            'VAPID' => [
                'subject' => config('webpush.vapid.subject'),
                'publicKey' => config('webpush.vapid.public_key'),
                'privateKey' => config('webpush.vapid.private_key'),
            ],
        ], ['TTL' => 86400]);

        $payload = json_encode(['title' => $title, 'body' => $body, 'url' => $url, 'tag' => $tag]);

        foreach ($subscriptions as $subscription) {
            $webPush->queueNotification(Subscription::create([
                'endpoint' => $subscription->endpoint,
                'publicKey' => $subscription->p256dh,
                'authToken' => $subscription->auth,
                'contentEncoding' => 'aes128gcm',
            ]), $payload);
        }

        $result = ['sent' => 0, 'failed' => 0, 'removed' => 0, 'errors' => []];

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
            $result['errors'][] = $report->getReason();
        }

        return $result;
    }
}
