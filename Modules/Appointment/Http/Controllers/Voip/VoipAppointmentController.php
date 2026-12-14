<?php

namespace Modules\Appointment\Http\Controllers\Voip;

use App\Http\Controllers\Controller;
use App\Support\VoipIntegration;
use App\User;
use App\UserMeta;
use Illuminate\Http\Request;
use Modules\Appointment\Entities\Appointment;
use Modules\Appointment\Entities\AppointmentUser;

/**
 * Read-only VoIP API for the call-center panel.
 * Auth: Authorization: Bearer <token> from `php artisan voip:token`.
 */
class VoipAppointmentController extends Controller
{
    private const DIGITS = [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ];

    private const STATUS = [
        AppointmentUser::STATUS_PENDING => 'در انتظار',
        AppointmentUser::STATUS_OK => 'تایید شده',
        AppointmentUser::STATUS_CANCELED => 'کنسل شده',
        AppointmentUser::STATUS_DELETED => 'حذف شده',
        AppointmentUser::STATUS_PANAHI => 'پناهی',
        AppointmentUser::STATUS_HAS_IDENTIFIERـCODE => 'کد معرف',
        AppointmentUser::STATUS_PENDING_CALL => 'تلفنی بدون وقت',
    ];

    private const KIND = [
        AppointmentUser::KIND_MAIN_APPOINTMENT => 'اصلی',
        AppointmentUser::KIND_SUBSIDIARY_APPOINTMENT => 'بین مریض',
    ];

    /** @see Appointment::$appointmentType */
    private const CATEGORY = [
        1 => 'نوبت اولی',
        2 => 'نوبت بازگشتی',
        3 => 'نوبت ترمیمی',
        4 => 'نوبت های افراد شاکی',
    ];

    public function me(Request $request)
    {
        $ctx = $this->auth($request);
        $doctor = $ctx['doctor_id'] ? User::find($ctx['doctor_id']) : null;

        $conn = VoipIntegration::publicSettings();

        return response()->json([
            'ok' => true,
            'provider' => 'kamilo',
            'doctor_id' => $ctx['doctor_id'],
            'doctor_name' => $doctor ? trim((string) $doctor->full_name) : null,
            'scope' => $ctx['doctor_id'] ? 'doctor' : 'all',
            'connection' => [
                'enabled' => $conn['enabled'],
                'panel_url' => $conn['panel_url'],
                'username' => $conn['username'],
                'has_password' => $conn['has_password'],
            ],
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Appointment list for the token's doctor scope (or all).
     * Query: date=Y/m/d (Jalali) | from & to (Jalali Y/m/d) | limit (default 200, max 500)
     *        confirmed=1 to only confirmed rows | status= int filter
     */
    public function appointments(Request $request)
    {
        $ctx = $this->auth($request);
        $q = AppointmentUser::query()
            ->with(['user', 'doctor', 'appointmentPart', 'agent'])
            ->orderBy('year')->orderBy('month')->orderBy('day')
            ->orderByRaw('COALESCE(confirmed_time_from, time_from)')
            ->orderBy('id');

        if ($ctx['doctor_id']) {
            $q->where('doctor_id', $ctx['doctor_id']);
        }

        if ($request->filled('date')) {
            $p = $this->jalaliParts($request->get('date'));
            abort_unless($p, 422, 'تاریخ نامعتبر است (YYYY/MM/DD شمسی)');
            $q->where([['year', $p[0]], ['month', $p[1]], ['day', $p[2]]]);
        } else {
            $from = $request->filled('from') ? $this->jalaliParts($request->get('from')) : null;
            $to = $request->filled('to') ? $this->jalaliParts($request->get('to')) : null;
            if ($from) {
                $q->where(function ($w) use ($from) {
                    $w->where('year', '>', $from[0])
                        ->orWhere(function ($w2) use ($from) {
                            $w2->where('year', $from[0])->where('month', '>', $from[1]);
                        })
                        ->orWhere(function ($w2) use ($from) {
                            $w2->where('year', $from[0])->where('month', $from[1])->where('day', '>=', $from[2]);
                        });
                });
            }
            if ($to) {
                $q->where(function ($w) use ($to) {
                    $w->where('year', '<', $to[0])
                        ->orWhere(function ($w2) use ($to) {
                            $w2->where('year', $to[0])->where('month', '<', $to[1]);
                        })
                        ->orWhere(function ($w2) use ($to) {
                            $w2->where('year', $to[0])->where('month', $to[1])->where('day', '<=', $to[2]);
                        });
                });
            }
            if (!$from && !$to) {
                // default: today (Jalali)
                $today = explode('/', jdate('Y/m/d', '', '', '', 'en'));
                $q->where([['year', (int) $today[0]], ['month', (int) $today[1]], ['day', (int) $today[2]]]);
            }
        }

        if ($request->get('confirmed') === '1' || $request->get('confirmed') === 1) {
            $q->where('is_confirmed', true);
        }
        if ($request->filled('status') && is_numeric($request->get('status'))) {
            $q->where('status', (int) $request->get('status'));
        }

        $limit = min(500, max(1, (int) ($request->get('limit') ?: 200)));
        $rows = $q->limit($limit)->get();

        return response()->json([
            'ok' => true,
            'provider' => 'kamilo',
            'doctor_id' => $ctx['doctor_id'],
            'count' => $rows->count(),
            'appointments' => $rows->map(function ($a) {
                return $this->formatAppointment($a);
            })->values(),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Patient + rich appointment dossier by mobile (caller-ID / مشاهده پرونده).
     */
    public function byPhone(Request $request, $phone)
    {
        $ctx = $this->auth($request);
        $phone = $this->normalizePhone($phone);
        abort_unless(preg_match('/^09\d{9}$/', $phone), 422, 'شماره موبایل نامعتبر است');

        $user = User::where('mobile', $phone)->orderBy('id')->first();
        if (!$user) {
            return response()->json($this->emptyDossier($phone, $ctx['doctor_id']), 200, [], JSON_UNESCAPED_UNICODE);
        }

        return response()->json(
            $this->buildDossier($user, $ctx['doctor_id'], $phone),
            200,
            [],
            JSON_UNESCAPED_UNICODE
        );
    }

    /**
     * Call-center report: every (non-deleted) appointment of many callers at once, with the booking time and who
     * booked it, so the panel can tell new callers from existing patients and see who booked after a call.
     * POST /api/external-api/voip/v1/reports/phones  {"phones": ["0912…", …]}  (at most 1000 numbers)
     * Read-only. created_at is the booking time (ISO 8601, Tehran offset).
     */
    public function phonesReport(Request $request)
    {
        $ctx = $this->auth($request);
        $phones = collect((array) $request->input('phones', []))
            ->map(fn ($p) => $this->normalizePhone($p))
            ->filter(fn ($p) => preg_match('/^09\d{9}$/', $p))
            ->unique()->values();
        abort_if($phones->count() > 1000, 422, 'حداکثر ۱۰۰۰ شماره در هر درخواست');

        $out = [];
        if ($phones->isEmpty()) {
            return response()->json(['ok' => true, 'phones' => (object) []]);
        }
        $users = User::whereIn('mobile', $phones)->orderBy('id')->get();
        $phoneOf = [];
        foreach ($users as $u) {
            $p = $this->normalizePhone($u->mobile);
            $phoneOf[$u->id] = $p;
            if (!isset($out[$p])) {
                $out[$p] = ['name' => trim((string) $u->full_name) ?: null, 'user_ids' => [], 'appointments' => []];
            }
            $out[$p]['user_ids'][] = (int) $u->id;
            if (!$out[$p]['name'] && trim((string) $u->full_name) !== '') {
                $out[$p]['name'] = trim((string) $u->full_name);
            }
        }

        $q = AppointmentUser::query()
            ->whereIn('user_id', array_keys($phoneOf))
            ->where('status', '!=', AppointmentUser::STATUS_DELETED)
            ->orderBy('created_at')->orderBy('id');
        if ($ctx['doctor_id']) {
            $q->where('doctor_id', $ctx['doctor_id']);
        }
        $appts = $q->get(['id', 'user_id', 'agent_id', 'doctor_id', 'status', 'visit', 'kind', 'year', 'month', 'day', 'time_from', 'created_at', 'detail']);
        $agents = User::whereIn('id', $appts->pluck('agent_id')->filter()->unique()->values())->get()->keyBy('id');

        foreach ($appts as $a) {
            $p = $phoneOf[$a->user_id] ?? null;
            if (!$p) {
                continue;
            }
            $ag = $a->agent_id ? $agents->get($a->agent_id) : null;
            $detail = is_array($a->detail) ? $a->detail : [];
            $out[$p]['appointments'][] = [
                'id' => (int) $a->id,
                'created_at' => $a->created_at ? $a->created_at->format('Y-m-d\TH:i:sP') : null,
                'date' => sprintf('%04d/%02d/%02d', $a->year, $a->month, $a->day),
                'time' => $a->time_from ? substr((string) $a->time_from, 0, 5) : null,
                'status' => (int) $a->status,
                'status_label' => self::STATUS[(int) $a->status] ?? null,
                'visited' => (int) $a->visit === AppointmentUser::VISIT_VISITED,
                'kind' => self::KIND[(int) $a->kind] ?? null,
                'doctor_id' => $a->doctor_id ? (int) $a->doctor_id : null,
                'agent_id' => $a->agent_id ? (int) $a->agent_id : null,
                'agent_name' => $ag ? (trim((string) $ag->full_name) ?: null) : null,
                'agent_ext' => $ag ? (preg_replace('/\D/', '', strtr((string) $ag->voip_ext, self::DIGITS)) ?: null) : null,
                // the patient booked it themselves (online), not a staff member
                'self' => $a->agent_id && (int) $a->agent_id === (int) $a->user_id,
                'referrer' => ($r = trim((string) ($detail[AppointmentUser::IDENTIFIERـCODE] ?? ''))) !== '' ? $r : null,
            ];
        }

        return response()->json(['ok' => true, 'phones' => (object) $out], 200, [], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Who should take this caller's call: the staff member who booked their latest
     * appointment whose referrer (کد معرف) is «زیبایار», and that person's phone extension.
     * Kept small and fast: the call center asks at the very start of each inbound call.
     * GET /api/external-api/voip/v1/route-owner/{phone}
     */
    public function routeOwner(Request $request, $phone)
    {
        $ctx = $this->auth($request);
        $phone = $this->normalizePhone($phone);
        $none = ['ok' => true, 'found' => false, 'ext' => null];
        if (!preg_match('/^09\d{9}$/', $phone)) {
            return response()->json($none);
        }
        $userIds = User::where('mobile', $phone)->pluck('id');
        if ($userIds->isEmpty()) {
            return response()->json($none);
        }
        $q = AppointmentUser::query()
            ->whereIn('user_id', $userIds)
            ->whereNotNull('agent_id')
            ->orderByDesc('year')->orderByDesc('month')->orderByDesc('day')->orderByDesc('id')
            ->limit(300);
        if ($ctx['doctor_id']) {
            $q->where('doctor_id', $ctx['doctor_id']);
        }
        foreach ($q->get(['id', 'user_id', 'agent_id', 'doctor_id', 'year', 'month', 'day', 'detail']) as $a) {
            $detail = is_array($a->detail) ? $a->detail : [];
            if (!self::isZibayar($detail[AppointmentUser::IDENTIFIERـCODE] ?? '')) {
                continue;
            }
            $agent = User::find($a->agent_id);
            $ext = $agent ? preg_replace('/\D/', '', strtr((string) $agent->voip_ext, self::DIGITS)) : '';

            return response()->json([
                'ok' => true,
                'found' => true,
                'ext' => $ext !== '' ? $ext : null,
                'agent_id' => (int) $a->agent_id,
                'agent_name' => $agent ? trim((string) $agent->full_name) : null,
                'appointment_id' => $a->id,
                'appointment_date' => sprintf('%04d/%02d/%02d', $a->year, $a->month, $a->day),
            ], 200, [], JSON_UNESCAPED_UNICODE);
        }

        return response()->json($none);
    }

    /** «زیبایار» with the usual spelling variants (Arabic ي, spaces, ZWNJ). */
    private static function isZibayar($v): bool
    {
        $v = str_replace(['ي', 'ى', ' ', "\u{200C}", "\u{200F}"], ['ی', 'ی', '', '', ''], trim((string) $v));

        return $v === 'زیبایار';
    }

    /**
     * Same rich dossier by patient user id (scoped to token doctor when set).
     */
    public function dossier(Request $request, $id)
    {
        $ctx = $this->auth($request);
        abort_unless(ctype_digit((string) $id), 422, 'شناسه بیمار نامعتبر است');

        $user = User::find((int) $id);
        if (!$user) {
            return response()->json($this->emptyDossier('', $ctx['doctor_id'], (int) $id), 200, [], JSON_UNESCAPED_UNICODE);
        }

        $phone = $this->normalizePhone((string) $user->mobile);

        return response()->json(
            $this->buildDossier($user, $ctx['doctor_id'], $phone),
            200,
            [],
            JSON_UNESCAPED_UNICODE
        );
    }

    private function auth(Request $request): array
    {
        $token = (string) $request->bearerToken();
        if (!VoipIntegration::accepts($token)) {
            $on = VoipIntegration::settings()['enabled'];
            abort($on ? 401 : 403, $on ? 'توکن نامعتبر است' : 'ارتباط با VoIP در تنظیمات غیرفعال است');
        }

        return [
            'doctor_id' => VoipIntegration::doctorIdFromToken($token),
        ];
    }

    private function jalaliParts($s)
    {
        $s = strtr((string) $s, self::DIGITS);
        $s = str_replace('-', '/', trim($s));
        if (!preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $s, $m)) {
            return null;
        }

        return [(int) $m[1], (int) $m[2], (int) $m[3]];
    }

    public function normalizePhone($phone): string
    {
        $phone = preg_replace('/\D/', '', strtr((string) $phone, self::DIGITS));
        if (strpos($phone, '98') === 0 && strlen($phone) >= 12) {
            $phone = '0' . substr($phone, 2);
        }
        if (strpos($phone, '9') === 0 && strlen($phone) === 10) {
            $phone = '0' . $phone;
        }

        return $phone;
    }

    private function formatAppointment(AppointmentUser $a): array
    {
        $detail = is_array($a->detail) ? $a->detail : [];
        $user = $a->user;
        $timeFrom = substr((string) ($a->confirmed_time_from ?: $a->time_from), 0, 5);
        $service = $a->confirmed_service_name
            ?: ($detail[UserMeta::SERVICE_DETAIL] ?? ($detail[UserMeta::SERVICE] ?? ''));
        $jalali = sprintf('%04d/%02d/%02d', $a->year, $a->month, $a->day);
        $statusVal = (int) $a->status;

        return [
            'id' => $a->id,
            'code' => $a->code,
            'date' => $jalali,
            'jalali' => function_exists('jdate')
                ? jdate('l j F', jmktime(0, 0, 0, $a->month, $a->day, $a->year), '', '', 'en')
                : $jalali,
            'time' => $timeFrom,
            'time_from' => substr((string) $a->time_from, 0, 5),
            'time_to' => substr((string) $a->time_to, 0, 5),
            'service' => (string) $service,
            'part' => optional($a->appointmentPart)->title,
            'type' => (string) $a->type,
            'kind' => ((int) $a->kind === AppointmentUser::KIND_MAIN_APPOINTMENT) ? 'main' : 'subsidiary',
            'status' => $statusVal,
            'status_label' => self::STATUS[$statusVal] ?? (string) $statusVal,
            'is_confirmed' => (bool) $a->is_confirmed,
            'doctor' => [
                'id' => $a->doctor_id,
                'name' => trim((string) optional($a->doctor)->full_name),
            ],
            'patient' => [
                'id' => optional($user)->id,
                'name' => trim((string) optional($user)->full_name),
                'first_name' => (string) optional($user)->first_name,
                'last_name' => (string) optional($user)->last_name,
                'mobile' => (string) optional($user)->mobile,
                'national_code' => (string) optional($user)->national_code,
                'file_no' => (string) (optional($user)->medical_record_number ?: ($detail[AppointmentUser::MEDICAL_RECORD_NUMBER] ?? '')),
            ],
        ];
    }

    private function formatApptCrmRow(AppointmentUser $a): array
    {
        // Full dossier fields on legacy CRM lists too (VoIP may read either array).
        $rich = $this->formatDossierAppointment($a);
        $rich['jalali'] = $rich['date'];
        $rich['place'] = $rich['part'];

        return $rich;
    }

    private function emptyDossier(string $phone, $doctorId, $requestedId = null): array
    {
        return [
            'ok' => true,
            'found' => false,
            'provider' => 'kamilo',
            'id' => $requestedId,
            'name' => '',
            'phone' => $phone,
            'doctor_id' => $doctorId,
            'appointments_total' => 0,
            'appointments_received_count' => 0,
            'appointments_active_count' => 0,
            'appointments_cancelled_count' => 0,
            'appointments_in_person' => 0,
            'appointments_online' => 0,
            'next_appointment' => null,
            'last_received_appointment' => null,
            'summary' => null,
            'patient' => null,
            'appointments' => [],
            'in_person_appointments' => [],
            'online_appointments' => [],
            'dossier_notes' => null,
            'dossier_notes_supported' => true,
            'dossier_notes_note' => 'Stored in user_metas.DOSSIER_NOTES (no dedicated column).',
            'field_gaps' => $this->fieldGaps(),
        ];
    }

    public function buildDossier(User $user, $doctorId, string $phone): array
    {
        $q = AppointmentUser::query()
            ->with(['appointmentPart', 'doctor', 'agent'])
            ->where('user_id', $user->id)
            ->orderByDesc('year')->orderByDesc('month')->orderByDesc('day')
            ->orderByDesc('id');
        if ($doctorId) {
            $q->where('doctor_id', $doctorId);
        }
        $rows = $q->limit(400)->get();

        $dossierAppts = $rows->map(function ($a) {
            return $this->formatDossierAppointment($a);
        })->values();

        $inPerson = [];
        $online = [];
        foreach ($rows as $a) {
            $item = $this->formatApptCrmRow($a);
            $type = strtoupper((string) $a->type);
            if (strpos($type, 'ONLINE') !== false || strpos($type, 'آنلاین') !== false) {
                $online[] = $item;
            } else {
                $inPerson[] = $item;
            }
        }

        $todayKey = $this->todayJalaliKey();
        $nextModel = null;
        $lastReceivedModel = null;
        foreach ($rows->sortBy(function ($a) {
            return sprintf('%04d%02d%02d%s', $a->year, $a->month, $a->day, substr((string) $a->time_from, 0, 5));
        }) as $a) {
            if ($this->isTerminalStatus((int) $a->status)) {
                continue;
            }
            $key = $this->apptJalaliKey($a);
            if ($key >= $todayKey) {
                $nextModel = $a;
                break;
            }
        }
        foreach ($rows as $a) {
            if (!$this->isReceivedStatus((int) $a->status)) {
                continue;
            }
            if ($this->apptJalaliKey($a) < $todayKey) {
                $lastReceivedModel = $a;
                break; // rows already newest→oldest
            }
        }

        $activeCount = $rows->filter(function ($a) {
            return !$this->isTerminalStatus((int) $a->status);
        })->count();
        $cancelledCount = $rows->filter(function ($a) {
            return (int) $a->status === AppointmentUser::STATUS_CANCELED;
        })->count();
        $receivedCount = $rows->filter(function ($a) {
            return $this->isReceivedStatus((int) $a->status);
        })->count();

        $focus = $nextModel ?: ($rows->first() ?: null);
        $address = trim((string) $user->address);
        [$city, $province] = $this->splitCityProvince($address);
        $secondMobile = $this->resolveSecondMobile($user, $focus);
        $dossierNotes = $this->resolveDossierNotes($user);

        $name = trim((string) $user->full_name);
        $next = $nextModel ? $this->formatDossierAppointment($nextModel) : null;
        $lastReceived = $lastReceivedModel ? $this->formatDossierAppointment($lastReceivedModel) : null;

        $summary = null;
        if ($focus) {
            $f = $this->formatDossierAppointment($focus);
            // Prefer focus identifier; else newest non-empty across list (VoIP hero).
            $identifier = $f['identifier_code'];
            if ($identifier === null || $identifier === '') {
                foreach ($dossierAppts as $row) {
                    if (!empty($row['identifier_code'])) {
                        $identifier = $row['identifier_code'];
                        break;
                    }
                }
            }
            $summary = [
                'full_name' => $name,
                'agent_name' => $f['agent_name'],
                'agent_id' => $f['agent_id'],
                'is_first_appointment' => $f['is_first_appointment'],
                'is_first_appointment_label' => $f['is_first_appointment'] ? 'بله' : 'خیر',
                'appointments_received_count' => $receivedCount,
                'mobile' => $phone ?: (string) $user->mobile,
                'second_mobile' => $secondMobile,
                'part' => $f['part'],
                'doctor' => $f['doctor'],
                'next_appointment_at' => $next ? ['date' => $next['date'], 'time' => $next['time'], 'id' => $next['id']] : null,
                'last_received_appointment_at' => $lastReceived
                    ? ['date' => $lastReceived['date'], 'time' => $lastReceived['time'], 'id' => $lastReceived['id']]
                    : null,
                'last_received_created_at' => $lastReceived['created_at'] ?? null,
                'appointment_kind' => $f['kind'],
                'appointment_kind_label' => $f['kind_label'],
                'status' => $f['status'],
                'status_label' => $f['status_label'],
                'is_confirmed' => $f['is_confirmed'],
                'is_confirmed_label' => $f['is_confirmed'] ? 'confirm شده' : 'confirm نشده',
                'city' => $city,
                'province' => $province,
                'address' => $address !== '' ? $address : null,
                'appointment_category' => $f['appointment_category'],
                'appointment_category_label' => $f['appointment_category_label'],
                'identifier_code' => $identifier,
                'tracking_code' => $f['tracking_code'],
                'appointment_id' => $f['id'],
                'appointments_active_count' => $activeCount,
                'appointments_cancelled_count' => $cancelledCount,
                'dossier_notes' => $dossierNotes,
            ];
        }

        return [
            'ok' => true,
            'found' => true,
            'provider' => 'kamilo',
            'id' => $user->id,
            'name' => $name,
            'first_name' => (string) $user->first_name,
            'last_name' => (string) $user->last_name,
            'phone' => $phone ?: (string) $user->mobile,
            'national_code' => (string) $user->national_code,
            'file_no' => (string) $user->medical_record_number,
            'second_mobile' => $secondMobile,
            'city' => $city,
            'province' => $province,
            'address' => $address !== '' ? $address : null,
            'appointments_total' => $rows->count(),
            'appointments_received_count' => $receivedCount,
            'appointments_active_count' => $activeCount,
            'appointments_cancelled_count' => $cancelledCount,
            'appointments_in_person' => count($inPerson),
            'appointments_online' => count($online),
            'next_appointment' => $next,
            'last_received_appointment' => $lastReceived,
            'summary' => $summary,
            'patient' => [
                'id' => $user->id,
                'name' => $name,
                'first_name' => (string) $user->first_name,
                'last_name' => (string) $user->last_name,
                'mobile' => $phone ?: (string) $user->mobile,
                'second_mobile' => $secondMobile,
                'national_code' => (string) $user->national_code,
                'file_no' => (string) $user->medical_record_number,
                'city' => $city,
                'province' => $province,
                'address' => $address !== '' ? $address : null,
            ],
            'appointments' => $dossierAppts,
            'in_person_appointments' => $inPerson,
            'online_appointments' => $online,
            'dossier_notes' => $dossierNotes,
            'dossier_notes_supported' => true,
            'dossier_notes_note' => 'Stored in user_metas.DOSSIER_NOTES (no dedicated column).',
            'field_gaps' => $this->fieldGaps(),
            'doctor_id' => $doctorId,
        ];
    }

    private function formatDossierAppointment(AppointmentUser $a): array
    {
        $detail = is_array($a->detail) ? $a->detail : [];
        $service = $a->confirmed_service_name
            ?: ($detail[UserMeta::SERVICE_DETAIL] ?? ($detail[UserMeta::SERVICE] ?? optional($a->appointmentPart)->title));
        $jalali = sprintf('%04d/%02d/%02d', $a->year, $a->month, $a->day);
        $statusVal = (int) $a->status;
        // kind is cast to bool on the model; (int) true === KIND_MAIN_APPOINTMENT (1)
        $kindVal = ((int) $a->kind === AppointmentUser::KIND_MAIN_APPOINTMENT)
            ? AppointmentUser::KIND_MAIN_APPOINTMENT
            : AppointmentUser::KIND_SUBSIDIARY_APPOINTMENT;
        $catRaw = $detail['APPOINTMENT_FIRST_TYPE'] ?? null;
        $cat = ($catRaw !== null && $catRaw !== '' && is_numeric($catRaw)) ? (int) $catRaw : null;
        $identifier = isset($detail[AppointmentUser::IDENTIFIERـCODE])
            ? trim((string) $detail[AppointmentUser::IDENTIFIERـCODE])
            : '';
        $second = isset($detail[AppointmentUser::SECOND_MOBILE])
            ? trim((string) $detail[AppointmentUser::SECOND_MOBILE])
            : '';
        $agent = $a->relationLoaded('agent') ? $a->agent : $a->agent()->first();
        $doctor = $a->relationLoaded('doctor') ? $a->doctor : $a->doctor()->first();
        $time = substr((string) ($a->confirmed_time_from ?: $a->time_from), 0, 5);
        $createdAt = $a->created_at ? (string) $a->created_at : null;

        $statusLabel = self::STATUS[$statusVal] ?? (string) $statusVal;
        if ($statusVal === AppointmentUser::STATUS_CANCELED) {
            $kindStatusLabel = 'کنسل شده';
        } elseif ($kindVal === AppointmentUser::KIND_SUBSIDIARY_APPOINTMENT) {
            $kindStatusLabel = 'بین مریض';
        } else {
            $kindStatusLabel = 'اصلی';
        }

        return [
            'id' => $a->id,
            'tracking_code' => (string) $a->code,
            'code' => (string) $a->code,
            'date' => $jalali,
            'time' => $time,
            'time_from' => substr((string) $a->time_from, 0, 5),
            'time_to' => substr((string) $a->time_to, 0, 5),
            'service' => (string) $service,
            'part' => (string) optional($a->appointmentPart)->title,
            'type' => (string) $a->type,
            'kind' => $kindVal === AppointmentUser::KIND_MAIN_APPOINTMENT ? 'main' : 'subsidiary',
            'kind_label' => self::KIND[$kindVal] ?? (string) $kindVal,
            'kind_status_label' => $kindStatusLabel,
            'status' => $statusVal,
            'status_label' => $statusLabel,
            'is_confirmed' => (bool) $a->is_confirmed,
            'is_confirmed_label' => $a->is_confirmed ? 'confirm شده' : 'confirm نشده',
            'appointment_category' => $cat,
            'appointment_category_label' => $cat !== null ? (self::CATEGORY[$cat] ?? (string) $cat) : null,
            'is_first_appointment' => $cat === 1,
            'identifier_code' => $identifier !== '' ? $identifier : null,
            'second_mobile' => $second !== '' ? $second : null,
            'agent_id' => $a->agent_id ? (int) $a->agent_id : null,
            'agent_name' => $agent ? trim((string) $agent->full_name) : null,
            'doctor' => [
                'id' => $a->doctor_id ? (int) $a->doctor_id : null,
                'name' => $doctor ? trim((string) $doctor->full_name) : null,
            ],
            'visit' => (int) $a->visit,
            'visit_label' => AppointmentUser::$visitStatus[(int) $a->visit]['title'] ?? (string) $a->visit,
            'amount_paid' => $a->cost,
            'confirmed_comment' => $a->confirmed_comment !== null && $a->confirmed_comment !== ''
                ? (string) $a->confirmed_comment
                : null,
            'created_at' => $createdAt,
            'updated_at' => $a->updated_at ? (string) $a->updated_at : null,
        ];
    }

    private function resolveSecondMobile(User $user, $focusAppt): ?string
    {
        if ($focusAppt) {
            $detail = is_array($focusAppt->detail) ? $focusAppt->detail : [];
            $fromDetail = isset($detail[AppointmentUser::SECOND_MOBILE])
                ? trim((string) $detail[AppointmentUser::SECOND_MOBILE])
                : '';
            if ($fromDetail !== '') {
                return $fromDetail;
            }
        }
        $fromUser = trim((string) $user->second_mobile);

        return $fromUser !== '' ? $fromUser : null;
    }

    /** Patient-level notes via user_metas.DOSSIER_NOTES (seed / VoIP card). */
    private function resolveDossierNotes(User $user): ?string
    {
        $raw = optional($user->userMetas()->whereMetaKey('DOSSIER_NOTES')->first())->meta_value;
        $raw = trim((string) $raw);

        return $raw !== '' ? $raw : null;
    }

    private function splitCityProvince(string $address): array
    {
        $address = trim($address);
        if ($address === '') {
            return [null, null];
        }
        foreach ([' / ', '/', ' - ', '،', ','] as $sep) {
            if (strpos($address, $sep) !== false) {
                $parts = array_map('trim', explode($sep, $address, 2));

                return [
                    $parts[0] !== '' ? $parts[0] : null,
                    isset($parts[1]) && $parts[1] !== '' ? $parts[1] : null,
                ];
            }
        }

        // ADDRESS meta is usually city-only; no separate province column in DB.
        return [$address, null];
    }

    private function fieldGaps(): array
    {
        return [
            'province' => 'No dedicated province column; parse from user_metas.ADDRESS when "city / province".',
            'dossier_notes' => 'No dedicated table; read/write via user_metas.DOSSIER_NOTES. Per-appointment notes: appointment_users.confirmed_comment.',
            'city' => 'Mapped from user_metas.ADDRESS (meta_key=ADDRESS), not a column on users.',
        ];
    }

    private function todayJalaliKey(): int
    {
        return (int) jdate('Y', '', '', '', 'en') * 10000
            + (int) jdate('m', '', '', '', 'en') * 100
            + (int) jdate('d', '', '', '', 'en');
    }

    private function apptJalaliKey(AppointmentUser $a): int
    {
        return (int) $a->year * 10000 + (int) $a->month * 100 + (int) $a->day;
    }

    private function isTerminalStatus(int $status): bool
    {
        return in_array($status, [
            AppointmentUser::STATUS_CANCELED,
            AppointmentUser::STATUS_DELETED,
        ], true);
    }

    /** «نوبت دریافتی»: kept/received — not cancelled or deleted. */
    private function isReceivedStatus(int $status): bool
    {
        return !$this->isTerminalStatus($status);
    }
}
