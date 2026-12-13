<?php

namespace Modules\Appointment\Entities;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Modules\Appointment\Http\Controllers\Voip\VoipAppointmentController;

/** One call from the call center (see the voip_calls migration). */
class VoipCall extends Model
{
    protected $table = 'voip_calls';
    protected $guarded = ['id'];
    protected $casts = [
        'short_call' => 'boolean', 'is_callback' => 'boolean', 'has_recording' => 'boolean',
        'started_at' => 'datetime', 'ended_at' => 'datetime',
    ];

    const STATUS_LABELS = ['answered' => 'پاسخ داده', 'missed' => 'بی‌پاسخ', 'voicemail' => 'پیام صوتی', 'transferred' => 'انتقال یافته'];

    /** Save a «call.ended» payload (data part) under its callId; repeating the same call only updates it. */
    public static function record(string $callId, array $d): ?self
    {
        if ($callId === '' || empty($d['phone'])) {
            return null;
        }
        $phone = app(VoipAppointmentController::class)->normalizePhone($d['phone']);
        $time = function ($v) {
            try {
                return $v ? Carbon::parse($v)->setTimezone(config('app.timezone')) : null;
            } catch (\Throwable $e) {
                return null;
            }
        };
        $status = (string) ($d['status'] ?? 'missed');
        $op = is_array($d['operator'] ?? null) ? $d['operator'] : [];
        $survey = is_array($d['survey'] ?? null) ? $d['survey'] : [];

        return static::updateOrCreate(['call_id' => mb_substr($callId, 0, 64)], [
            'phone' => mb_substr($phone ?: (string) $d['phone'], 0, 30),
            'direction' => ($d['direction'] ?? '') === 'outbound' ? 'outbound' : 'inbound',
            'status' => mb_substr($status, 0, 20),
            'status_label' => mb_substr((string) ($d['statusLabel'] ?? (self::STATUS_LABELS[$status] ?? $status)), 0, 40),
            'short_call' => !empty($d['shortCall']),
            'queue' => isset($d['queue']) ? mb_substr((string) $d['queue'], 0, 120) : null,
            'operator_ext' => isset($op['extension']) ? mb_substr((string) $op['extension'], 0, 20) : null,
            'operator_name' => isset($op['name']) ? mb_substr((string) $op['name'], 0, 120) : null,
            'called_number' => isset($d['calledNumber']) ? mb_substr((string) $d['calledNumber'], 0, 30) : null,
            'is_callback' => !empty($d['isCallback']),
            'started_at' => $time($d['startedAt'] ?? null),
            'ended_at' => $time($d['endedAt'] ?? null),
            'wait_seconds' => max(0, (int) ($d['waitSeconds'] ?? 0)),
            'talk_seconds' => max(0, (int) ($d['talkSeconds'] ?? 0)),
            'has_recording' => !empty($d['hasRecording']),
            'survey_score' => isset($survey['score']) && is_numeric($survey['score']) ? (float) $survey['score'] : null,
            'summary' => isset($d['summary']) && $d['summary'] !== '' ? (string) $d['summary'] : null,
        ]);
    }
}
