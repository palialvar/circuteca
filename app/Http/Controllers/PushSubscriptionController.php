<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Services\PushNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushSubscriptionController extends Controller
{
    public function configuration(): JsonResponse
    {
        return response()->json([
            'enabled' => PushNotifier::enabled(),
            'public_key' => PushNotifier::enabled() ? config('webpush.public_key') : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function status(Request $request): JsonResponse
    {
        $input = $request->validate(['endpoint' => ['required', 'string', 'max:2048']]);
        return response()->json(['subscribed' => PushSubscription::where('user_id', $request->user()->id)
            ->where('endpoint_hash', hash('sha256', $input['endpoint']))->exists()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(PushNotifier::enabled(), 503, 'Las notificaciones todavía no están habilitadas.');
        $input = $request->validate([
            'endpoint' => ['bail', 'required', 'string', 'max:2048', function ($attribute, $value, $fail) {
                if (! PushSubscription::endpointAllowed($value)) $fail('El servicio de notificaciones no es compatible.');
            }],
            'keys' => ['required', 'array:p256dh,auth'],
            'keys.p256dh' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{87}=?$/'],
            'keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}(==)?$/'],
        ]);

        $hash = hash('sha256', $input['endpoint']);
        $existing = PushSubscription::where('endpoint_hash', $hash)->first();
        if ($existing && $existing->user_id !== $request->user()->id) {
            $keys = $existing->subscription['keys'];
            abort_unless(hash_equals($keys['auth'], $input['keys']['auth'])
                && hash_equals($keys['p256dh'], $input['keys']['p256dh']), 409, 'No pudimos vincular este dispositivo.');
        }
        PushSubscription::updateOrCreate(['endpoint_hash' => $hash], [
            'user_id' => $request->user()->id,
            'subscription' => ['endpoint' => $input['endpoint'], 'keys' => $input['keys'], 'contentEncoding' => 'aes128gcm'],
        ]);
        return response()->json(['subscribed' => true], 201)->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $request): JsonResponse
    {
        $input = $request->validate(['endpoint' => ['required', 'string', 'max:2048']]);
        PushSubscription::where('user_id', $request->user()->id)
            ->where('endpoint_hash', hash('sha256', $input['endpoint']))->delete();
        return response()->json(['subscribed' => false]);
    }
}
