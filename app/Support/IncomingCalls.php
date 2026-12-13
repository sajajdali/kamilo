<?php

namespace App\Support;

use App\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Appointment\Http\Controllers\Voip\VoipAppointmentController;

/**
 * Live state of inbound calls, built from the call center's webhook events
 * (call.started → call.ivr → call.queued → call.ringing → call.answered → survey.started → call.ended).
 * Kept in cache; every change is pushed to the admin popup over Pusher.
 */
class IncomingCalls
{
    const STAGES = ['ivr' => 0, 'queue' => 1, 'talking' => 2, 'survey' => 3, 'ended' => 4];
    const INDEX = 'icall:index';

    /** Apply one webhook event. Returns the updated public state, or null when ignored. */
    public static function apply(array $e): ?array
    {
        $id = (string) ($e['callId'] ?? '');
        $event = (string) ($e['event'] ?? '');
        // Only real calls (C…). B… = automatic reminder calls, test = settings test button.
        if ($id === '' || $id[0] !== 'C' || $event === '') {
            return null;
        }

        return Cache::lock('icall:lock:' . $id, 10)->block(5, function () use ($id, $event, $e) {
            $key = 'icall:' . $id;
            $s = Cache::get($key);
            $seq = (int) ($e['seq'] ?? 0);
            if ($s && !empty($s['ignored'])) {
                return null;
            }
            if ($s && $seq && $seq <= (int) ($s['seq'] ?? 0)) {
                return null; // duplicate / retried delivery
            }
            $at = self::ms($e['occurredAt'] ?? null);
            $d = is_array($e['data'] ?? null) ? $e['data'] : [];

            if (!$s) {
                if ($event !== 'call.started') {
                    // Joined mid-call (e.g. Kamilo was down at the start): build what we can.
                    $s = self::blank($id, (string) ($d['phone'] ?? ''), $at);
                }
            }

            switch ($event) {
                case 'call.started':
                    if (($d['direction'] ?? 'inbound') !== 'inbound') {
                        Cache::put($key, ['ignored' => true], now()->addHours(3));

                        return null;
                    }
                    $phone = (string) ($d['phone'] ?? $d['callerNumber'] ?? '');
                    $s = array_merge(self::blank($id, $phone, $at), $s ? array_intersect_key($s, ['patient' => 1]) : []);
                    $s['calledNumber'] = $d['calledNumber'] ?? null;
                    $s['callsToday'] = (int) ($d['calls']['today'] ?? 1);
                    $s['callsTotal'] = (int) ($d['calls']['total'] ?? 1);
                    $s['patient'] = self::findPatient($phone);
                    break;
                case 'call.ivr':
                    $s['ivrLabel'] = trim(($d['menu'] ?? '') . (isset($d['label']) && $d['label'] ? ' · ' . $d['label'] : ''));
                    break;
                case 'booking.entered':
                    $s['ivrLabel'] = 'نوبت‌دهی تلفنی';
                    break;
                case 'call.queued':
                case 'call.ringing':
                    self::advance($s, 'queue');
                    if (!empty($d['queue'])) {
                        $s['queueName'] = $d['queue'];
                    }
                    break;
                case 'call.answered':
                case 'call.transferred':
                    self::advance($s, 'talking');
                    if (empty($s['connectedAt'])) {
                        $s['connectedAt'] = $at;
                    }
                    $to = $event === 'call.transferred' ? (array) ($d['to'] ?? []) : $d;
                    $s['agentName'] = $to['operator'] ?? $to['name'] ?? ($to['number'] ?? null);
                    $s['extension'] = $to['extension'] ?? null;
                    if (!empty($d['queue'])) {
                        $s['queueName'] = $d['queue'];
                    }
                    break;
                case 'survey.started':
                    self::advance($s, 'survey');
                    break;
                case 'call.ended':
                    $s['stage'] = 'ended';
                    break;
                default:
                    if (!$s) {
                        return null;
                    }
            }
            if (in_array($s['stage'], ['survey', 'ended'], true) && !empty($s['connectedAt']) && empty($s['talkEndedAt'])) {
                $s['talkEndedAt'] = $at;
            }
            $s['seq'] = $seq;
            $s['updatedAt'] = $at;

            if ($s['stage'] === 'ended') {
                Cache::put($key, ['ignored' => true], now()->addHours(3));
                self::index($id, false);
            } else {
                Cache::put($key, $s, now()->addMinutes(config('incoming-calls.stale_minutes', 120)));
                self::index($id, true);
            }

            return $s;
        });
    }

    /** All calls still in progress (for a page that just loaded). */
    public static function active(): array
    {
        $out = [];
        foreach (Cache::get(self::INDEX, []) as $id) {
            $s = Cache::get('icall:' . $id);
            if ($s && empty($s['ignored'])) {
                $out[] = $s;
            }
        }
        usort($out, function ($a, $b) {
            return $a['startedAt'] <=> $b['startedAt'];
        });

        return $out;
    }

    public static function broadcast(array $state): void
    {
        PusherClient::trigger(config('incoming-calls.channel'), config('incoming-calls.event'), $state);
    }

    private static function blank(string $id, string $phone, int $at): array
    {
        return [
            'id' => $id,
            'phone' => $phone,
            'stage' => 'ivr',
            'startedAt' => $at,
            'connectedAt' => null,
            'talkEndedAt' => null,
            'ivrLabel' => null,
            'queueName' => null,
            'agentName' => null,
            'extension' => null,
            'callsToday' => 1,
            'callsTotal' => 1,
            'patient' => null,
        ];
    }

    private static function advance(array &$s, string $stage): void
    {
        if (self::STAGES[$stage] > (self::STAGES[$s['stage']] ?? 0)) {
            $s['stage'] = $stage;
        }
    }

    private static function index(string $id, bool $add): void
    {
        Cache::lock('icall:index-lock', 10)->block(5, function () use ($id, $add) {
            $ids = array_values(array_filter(Cache::get(self::INDEX, []), function ($x) use ($id) {
                return $x !== $id && Cache::has('icall:' . $x);
            }));
            if ($add) {
                $ids[] = $id;
            }
            Cache::put(self::INDEX, $ids, now()->addHours(6));
        });
    }

    private static function ms($iso): int
    {
        $t = $iso ? strtotime((string) $iso) : false;

        return ($t ?: time()) * 1000;
    }

    /** Short patient card for the popup; null for an unknown number. */
    public static function findPatient(string $phone): ?array
    {
        try {
            $ctl = app(VoipAppointmentController::class);
            $mobile = $ctl->normalizePhone($phone);
            if (!preg_match('/^09\d{9}$/', $mobile)) {
                return null;
            }
            $user = User::where('mobile', $mobile)->orderBy('id')->first();
            if (!$user) {
                return null;
            }
            $s = VoipIntegration::settings();
            $d = $ctl->buildDossier($user, $s['doctor_id'], $mobile);

            return [
                'id' => $user->id,
                'name' => $d['name'] !== '' ? $d['name'] : $mobile,
                'fileNo' => $d['file_no'] !== '' ? $d['file_no'] : (string) $user->id,
                'appointmentsCount' => (int) $d['appointments_received_count'],
                'nextAppointment' => self::nextLabel($d['next_appointment'] ?? null),
                'url' => route('admin.patient_file.show', $user->id, false),
            ];
        } catch (\Throwable $e) {
            Log::warning('incoming call patient lookup failed: ' . $e->getMessage());

            return null;
        }
    }

    /** "1405/09/25" + "10:30" → "سه‌شنبه ۲۵ آذر · ۱۰:۳۰" */
    private static function nextLabel($next): ?string
    {
        if (!$next || empty($next['date'])) {
            return null;
        }
        $p = array_map('intval', explode('/', $next['date']));
        $label = $next['date'];
        if (count($p) === 3 && function_exists('jmktime')) {
            $label = jdate('l j F', jmktime(12, 0, 0, $p[1], $p[2], $p[0]));
        }

        return trim($label . (!empty($next['time']) ? ' · ' . $next['time'] : ''));
    }
}
