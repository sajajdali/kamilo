<?php

namespace Modules\Appointment\Http\Controllers\Voip;

use App\Http\Controllers\Controller;
use App\Support\IncomingCalls;
use App\Support\VoipIntegration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Appointment\Entities\VoipCall;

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
        $payload = $request->json()->all();
        // Call history: every finished call is kept, whatever the popup setting is.
        if (($payload['event'] ?? '') === 'call.ended') {
            try {
                VoipCall::record((string) ($payload['callId'] ?? ''), (array) ($payload['data'] ?? []));
            } catch (\Throwable $e) {
                Log::warning('voip call history: ' . $e->getMessage());
            }
        }
        if (!config('incoming-calls.enabled')) {
            return response()->json(['ok' => true, 'ignored' => true]);
        }

        $state = IncomingCalls::apply($payload);
        if ($state) {
            app()->terminating(function () use ($state) {
                IncomingCalls::broadcast($state);
            });
        }

        return response()->json(['ok' => true]);
    }

    /**
     * One-time import of past calls. POST /api/external-api/voip/v1/call-history/import
     * Body: {"calls": [{"callId": "C…", ...fields of call.ended data}]}, at most 500 per request.
     * Safe to repeat: a call already stored is only updated.
     */
    public function import(Request $request)
    {
        $token = (string) ($request->bearerToken() ?: $request->header('X-Token'));
        if (!VoipIntegration::accepts($token)) {
            return response()->json(['ok' => false, 'error' => 'توکن نامعتبر است'], 401);
        }
        $calls = $request->json('calls');
        if (!is_array($calls) || count($calls) > 500) {
            return response()->json(['ok' => false, 'error' => 'calls باید آرایه‌ای با حداکثر ۵۰۰ تماس باشد'], 422);
        }
        $saved = 0;
        foreach ($calls as $c) {
            if (is_array($c) && VoipCall::record((string) ($c['callId'] ?? ''), $c)) {
                $saved++;
            }
        }

        return response()->json(['ok' => true, 'saved' => $saved, 'total' => VoipCall::count()]);
    }
}
