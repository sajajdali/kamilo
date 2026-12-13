<?php

namespace Modules\Appointment\Http\Controllers\Voip;

use App\Http\Controllers\Controller;
use App\Support\IncomingCalls;
use App\Support\VoipIntegration;
use Illuminate\Http\Request;

/**
 * Webhook receiver for the call center's live call events (docs: call-events-webhook.md).
 * POST /api/external-api/voip/v1/call-events   Authorization: Bearer <voip token>
 * Answers fast; the Pusher push runs after the response is sent.
 */
class VoipCallEventController extends Controller
{
    public function store(Request $request)
    {
        $token = (string) ($request->bearerToken() ?: $request->header('X-Token'));
        if (!VoipIntegration::accepts($token)) {
            return response()->json(['ok' => false, 'error' => 'توکن نامعتبر است'], 401);
        }
        if (!config('incoming-calls.enabled')) {
            return response()->json(['ok' => true, 'ignored' => true]);
        }

        $state = IncomingCalls::apply($request->json()->all());
        if ($state) {
            app()->terminating(function () use ($state) {
                IncomingCalls::broadcast($state);
            });
        }

        return response()->json(['ok' => true]);
    }
}
