<?php

namespace Modules\Appointment\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\IncomingCalls;
use App\Support\PusherClient;
use Illuminate\Http\Request;

/** Endpoints used by the incoming-call popup in the admin layout. */
class IncomingCallController extends Controller
{
    public function active()
    {
        return response()->json([
            'now' => (int) round(microtime(true) * 1000),
            'calls' => IncomingCalls::active(),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function pusherAuth(Request $request)
    {
        $channel = (string) $request->input('channel_name');
        $socket = (string) $request->input('socket_id');
        abort_unless(PusherClient::configured(), 404);
        abort_unless($channel === config('incoming-calls.channel'), 403);
        abort_unless(preg_match('/^\d+\.\d+$/', $socket), 422);

        return response()->json(['auth' => PusherClient::authorize($socket, $channel)]);
    }
}
