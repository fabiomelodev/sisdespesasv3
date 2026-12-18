<?php

namespace App\Http\Controllers;

use App\Helpers\WebPushNotifier;
use App\Models\PushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'url', 'max:500'],
            'keys.p256dh' => ['required', 'string'],
            'keys.auth' => ['required', 'string'],
        ]);

        PushSubscription::updateOrCreate(
            ['endpoint' => $data['endpoint']],
            [
                'user_id' => $request->user()->id,
                'p256dh' => $data['keys']['p256dh'],
                'auth' => $data['keys']['auth'],
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            ],
        );

        return response()->json(['ok' => true], 201);
    }

    /**
     * Envia uma notificação de teste apenas para o dispositivo que pediu.
     */
    public function test(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'url', 'max:500']]);

        if (! WebPushNotifier::isConfigured()) {
            return response()->json(['message' => 'Chaves VAPID não configuradas no servidor.'], 503);
        }

        $subscriptions = PushSubscription::where('endpoint', $data['endpoint'])
            ->where('user_id', $request->user()->id)
            ->get();

        if ($subscriptions->isEmpty()) {
            return response()->json(['message' => 'Este dispositivo não está inscrito. Ative as notificações novamente.'], 404);
        }

        $result = WebPushNotifier::send(
            $subscriptions,
            'Teste de notificação',
            'Se você está vendo isto, as notificações estão funcionando.',
            url('/'),
            'push-test',
        );

        return response()->json($result);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'url', 'max:500']]);

        PushSubscription::where('endpoint', $data['endpoint'])
            ->where('user_id', $request->user()->id)
            ->delete();

        return response()->json(['ok' => true]);
    }
}
