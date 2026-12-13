<?php

namespace Modules\Appointment\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Queue;
use App\User;
use App\UserMeta;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Appointment\Entities\AppointmentUser;
use Modules\Appointment\Entities\VoipCall;
use Illuminate\Support\Facades\Schema;
use Modules\Appointment\Http\Controllers\Voip\VoipAppointmentController;

/**
 * «پرونده بیمار»: one page with everything about a patient — the same data as the VoIP dossier API
 * (patients/{id}/dossier), plus SMS history, standard SMS sending, editable details and notes.
 * Nothing here deletes data: notes are only added, details are only updated.
 */
class PatientFileController extends Controller
{
    /** One row per note in user_metas (meta_value = JSON {text, by, by_name, at}). */
    const NOTE_KEY = 'DOSSIER_NOTE';

    public function show(User $user)
    {
        $mobile = (string) $user->mobile;
        $dossier = app(VoipAppointmentController::class)->buildDossier($user, null, $mobile);

        $appts = AppointmentUser::where('user_id', $user->id)->get(['id', 'year', 'month', 'day', 'time_from', 'detail']);
        $byId = $appts->keyBy('id');
        $templates = function_exists('standardSmsMesages') ? standardSmsMesages() : [];

        // SMS history: standard SMS recorded on each appointment + the message queue (reminders / free text).
        $sms = [];
        $adminIds = [];
        foreach ($appts as $a) {
            $detail = is_array($a->detail) ? $a->detail : [];
            foreach ((array) ($detail['STANDARD_SMS'] ?? []) as $tpl => $info) {
                $info = (array) $info;
                $adminIds[] = $info['admin_id'] ?? null;
                $sms[] = [
                    'source' => 'standard',
                    'at' => $info['send_at'] ?? null,
                    'by' => $info['admin_id'] ?? null,
                    'title' => $this->templateTitle($tpl),
                    'text' => $this->templatePreview($templates[$tpl] ?? ''),
                    'appointment' => sprintf('%04d/%02d/%02d', $a->year, $a->month, $a->day),
                    'appointment_id' => $a->id,
                    'status' => 'sent',
                ];
            }
        }
        $phones = array_values(array_filter([$mobile, (string) $user->second_mobile]));
        $queue = Queue::withoutGlobalScope('order')
            ->where('type', Queue::TYPE_SMS)
            ->where(function ($q) use ($appts, $phones) {
                $q->where(function ($w) use ($appts) {
                    $w->where('model', AppointmentUser::class)->whereIn('to', $appts->pluck('id')->map('strval')->all());
                })->orWhere(function ($w) use ($phones) {
                    $w->where(function ($m) {
                        $m->whereNull('model')->orWhere('model', '');
                    })->whereIn('to', $phones ?: ['-']);
                });
            })
            ->orderByDesc('id')->limit(300)->get();
        foreach ($queue as $q) {
            $adminIds[] = $q->user_id;
            $a = $q->model ? $byId->get((int) $q->to) : null;
            $sms[] = [
                'source' => 'queue',
                'at' => (string) ($q->status == Queue::STATUS_SEND_COMPLETE ? $q->updated_at : $q->send_at),
                'by' => $q->user_id,
                'title' => $q->status == Queue::STATUS_SEND_PENDING ? 'پیامک زمان‌بندی‌شده' : 'پیامک',
                'text' => (string) $q->content,
                'appointment' => $a ? sprintf('%04d/%02d/%02d', $a->year, $a->month, $a->day) : null,
                'appointment_id' => $a ? $a->id : null,
                'status' => $q->status == Queue::STATUS_SEND_COMPLETE ? 'sent' : ($q->status == Queue::STATUS_SEND_CANCELED ? 'canceled' : 'pending'),
            ];
        }

        // Notes: new per-note rows, the older single «DOSSIER_NOTES» text, and comments written on appointments.
        $notes = [];
        foreach ($user->userMetas()->where('meta_key', self::NOTE_KEY)->orderByDesc('id')->get() as $m) {
            $n = json_decode((string) $m->meta_value, true) ?: ['text' => (string) $m->meta_value];
            $notes[] = ['kind' => 'note', 'text' => (string) ($n['text'] ?? ''), 'by_name' => $n['by_name'] ?? null, 'at' => $n['at'] ?? (string) $m->created_at];
        }
        if (!empty($dossier['dossier_notes'])) {
            $notes[] = ['kind' => 'legacy', 'text' => (string) $dossier['dossier_notes'], 'by_name' => null, 'at' => null];
        }
        foreach ($dossier['appointments'] as $ap) {
            if (!empty($ap['confirmed_comment'])) {
                $notes[] = ['kind' => 'appointment', 'text' => $ap['confirmed_comment'], 'by_name' => $ap['agent_name'], 'at' => $ap['updated_at'], 'appointment' => $ap['date']];
            }
        }

        $admins = User::whereIn('id', array_values(array_unique(array_filter($adminIds))))->get()->mapWithKeys(function ($u) {
            return [$u->id => trim((string) $u->full_name)];
        });
        foreach ($sms as &$s) {
            $s['by_name'] = $s['by'] ? ($admins[$s['by']] ?? null) : null;
            $s['sort'] = $s['at'] ? strtotime($s['at']) : 0;
        }
        unset($s);
        usort($sms, function ($a, $b) {
            return $b['sort'] <=> $a['sort'];
        });

        // The «زیبایار» agent: who booked the latest appointment with that referrer.
        $zibayar = null;
        foreach ($dossier['appointments'] as $ap) {
            if (str_replace(['ي', ' ', "\u{200C}"], ['ی', '', ''], (string) $ap['identifier_code']) === 'زیبایار') {
                $zibayar = $ap;
                break;
            }
        }

        // Call history (stored from the call center's call.ended webhook).
        $calls = collect();
        if (Schema::hasTable('voip_calls')) {
            $norm = app(VoipAppointmentController::class);
            $callPhones = array_values(array_unique(array_filter(array_map(function ($p) use ($norm) {
                return $norm->normalizePhone($p);
            }, $phones))));
            $calls = VoipCall::whereIn('phone', $callPhones ?: ['-'])->orderByDesc('started_at')->orderByDesc('id')->get();
        }
        $answered = $calls->filter(function ($c) {
            return in_array($c->status, ['answered', 'transferred']) && $c->talk_seconds > 0;
        });
        $callStats = [
            'total' => $calls->count(),
            'inbound' => $calls->where('direction', 'inbound')->count(),
            'outbound' => $calls->where('direction', 'outbound')->count(),
            'answered' => $answered->count(),
            'missed' => $calls->where('direction', 'inbound')->whereIn('status', ['missed', 'voicemail'])->count(),
            'talk' => (int) $calls->sum('talk_seconds'),
            'avg_talk' => $answered->count() ? (int) round($answered->avg('talk_seconds')) : 0,
            'avg_wait' => $calls->where('direction', 'inbound')->count() ? (int) round($calls->where('direction', 'inbound')->avg('wait_seconds')) : 0,
            'last' => $calls->first(),
            'first' => $calls->last(),
            'last_answered' => $answered->first(),
        ];

        $smsTemplates = [];
        foreach ($templates as $key => $text) {
            $smsTemplates[] = ['key' => $key, 'title' => $this->templateTitle($key), 'text' => $this->templatePreview($text)];
        }

        return view('appointment::admin.patient_file.show', [
            'title' => 'پرونده ' . ($dossier['name'] ?: $mobile),
            'user' => $user,
            'd' => $dossier,
            'sms' => $sms,
            'notes' => $notes,
            'zibayar' => $zibayar,
            'smsTemplates' => $smsTemplates,
            'calls' => $calls,
            'callStats' => $callStats,
            'profile' => [
                'first_name' => (string) $user->first_name,
                'last_name' => (string) $user->last_name,
                'second_mobile' => (string) $user->second_mobile,
                'national_code' => (string) $user->national_code,
                'medical_record_number' => (string) $user->medical_record_number,
                'address' => (string) $user->address,
            ],
        ]);
    }

    public function updateProfile(Request $request, User $user)
    {
        $data = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'second_mobile' => ['nullable', 'regex:/^0?9\d{9}$/'],
            'national_code' => ['nullable', 'regex:/^\d{10}$/'],
            'medical_record_number' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:500',
        ], [
            'first_name.required' => 'نام را وارد کنید',
            'last_name.required' => 'نام خانوادگی را وارد کنید',
            'second_mobile.regex' => 'شماره دوم باید موبایل ۱۱ رقمی باشد (مثل 09121234567)',
            'national_code.regex' => 'کد ملی باید ۱۰ رقم باشد',
        ]);
        $map = [
            'first_name' => UserMeta::FIRST_NAME,
            'last_name' => UserMeta::LAST_NAME,
            'second_mobile' => UserMeta::SECOND_MOBILE,
            'national_code' => UserMeta::NATIONAL_CODE,
            'medical_record_number' => UserMeta::MEDICAL_RECORD_NUMBER,
            'address' => UserMeta::ADDRESS,
        ];
        foreach ($map as $field => $key) {
            $v = trim((string) ($data[$field] ?? ''));
            if ($field === 'second_mobile' && $v !== '' && $v[0] !== '0') {
                $v = '0' . $v;
            }
            $row = $user->userMetas()->where('meta_key', $key)->first();
            if ($row ? (string) $row->meta_value === $v : $v === '') {
                continue; // unchanged: write nothing
            }
            // An emptied field is stored empty (the row stays), so nothing is deleted.
            $row ? $row->update(['meta_value' => $v]) : $user->userMetas()->create(['meta_key' => $key, 'meta_value' => $v]);
        }

        return redirect()->to(route('admin.patient_file.show', $user->id) . '#tab-profile')
            ->with('pf_ok', 'اطلاعات بیمار ذخیره شد');
    }

    public function storeNote(Request $request, User $user)
    {
        $data = $request->validate(['text' => 'required|string|min:2|max:3000'], ['text.required' => 'متن یادداشت را بنویسید']);
        $me = Auth::user();
        $user->userMetas()->create([
            'meta_key' => self::NOTE_KEY,
            'meta_value' => json_encode([
                'text' => trim($data['text']),
                'by' => $me ? $me->id : null,
                'by_name' => $me ? trim((string) $me->full_name) : null,
                'at' => Carbon::now()->toDateTimeString(),
            ], JSON_UNESCAPED_UNICODE),
        ]);

        return redirect()->to(route('admin.patient_file.show', $user->id) . '#tab-notes')
            ->with('pf_ok', 'یادداشت ثبت شد');
    }

    /** kamiloReminder11 → a readable name from the template's own text. */
    private function templateTitle(string $key): string
    {
        $titles = [
            'kamiloReminder3' => 'یادآوری وقت (پاسخ ندادید)',
            'kamiloReminder4' => 'یادآوری وقت لیزر (پاسخ ندادید)',
            'kamiloReminder5' => 'کنسلی: عدم حضور پزشک',
            'kamiloReminder6' => 'یادآوری وقت لیزر',
            'kamiloReminder7' => 'کنسلی: عدم حضور اپراتور',
            'kamiloReminder8' => 'کنسلی: عدم پاسخگویی',
            'kamiloReminder9' => 'تغییر ساعت ویزیت',
            'kamiloReminder11' => 'یادآوری وقت فردا',
            'kamiloReminder12' => 'یادآوری وقت',
            'kamiloReminder13' => 'کنسلی بعد از چند تماس',
            'kamiloReminder14' => 'یادآوری وقت (وقت تقریبی)',
            'kamiloReminder15' => 'آدرس کلینیک (نوبنیاد، طبقه اول)',
            'kamiloReminder16' => 'آدرس نوشهر',
            'kamiloReminder17' => 'آدرس کلینیک (واحد ۴۰۴)',
            'kamiloReminder18' => 'آدرس کلینیک (واحد ۴۰۳)',
            'kamiloReminder19' => 'آدرس کلینیک (شریعتی)',
        ];

        return $titles[$key] ?? $key;
    }

    private function templatePreview(string $text): string
    {
        return trim(preg_replace('/%param\d+%/', '…', $text));
    }
}
