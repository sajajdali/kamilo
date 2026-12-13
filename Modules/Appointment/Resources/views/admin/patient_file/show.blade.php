@extends('admin.layout.layout')
@section('title', $title)
@php
    $fa = function ($v) { return function_exists('tr_num') ? tr_num((string) $v, 'fa') : (string) $v; };
    // "1405/04/30" → "سه‌شنبه ۳۰ تیر ۱۴۰۵"
    $jd = function ($date, $withYear = true) use ($fa) {
        $p = array_map('intval', explode('/', (string) $date));
        if (count($p) !== 3 || !$p[0] || !function_exists('jmktime')) return $fa($date);
        return jdate($withYear ? 'l j F Y' : 'l j F', jmktime(12, 0, 0, $p[1], $p[2], $p[0]));
    };
    // gregorian datetime → "۱۴۰۵/۰۹/۲۳ · ۱۰:۳۰"
    $jdt = function ($dt) {
        $t = $dt ? strtotime((string) $dt) : false;
        return $t ? jdate('Y/m/d · H:i', $t) : '—';
    };
    $statusTone = [0 => 'amber', 1 => 'green', 2 => 'red', 3 => 'gray', 4 => 'blue', 5 => 'violet', 6 => 'violet'];
    $sum = $d['summary'] ?? [];
    $next = $d['next_appointment'];
    $last = $d['last_received_appointment'];
    $initial = mb_substr(trim($d['name']) ?: '؟', 0, 1);
    $secondMobile = $d['second_mobile'] ?? null;
    $apptOptions = collect($d['appointments'])->map(function ($a) use ($jd) {
        return ['id' => $a['id'], 'label' => $jd($a['date'], true) . ' · ' . $a['time'] . ' · ' . ($a['service'] ?: $a['part']), 'time' => $a['time']];
    })->values();
    $defaultAppt = $next['id'] ?? ($d['appointments'][0]['id'] ?? null);
@endphp
@section('content')
<style>
.pf{direction:rtl;text-align:right;color:#0f172a;font-family:inherit;padding:18px 22px 40px;max-width:1280px;margin:0 auto}
.pf *{box-sizing:border-box}
.pf a{text-decoration:none}
.pf-flash{border-radius:14px;padding:12px 16px;margin-bottom:14px;font-weight:700;font-size:13px;display:flex;gap:8px;align-items:center}
.pf-flash.ok{background:#ecfdf3;color:#15803d;border:1px solid #bbf7d0}
.pf-flash.err{background:#fef2f2;color:#b91c1c;border:1px solid #fecaca}
.pf-hero{position:relative;overflow:hidden;border-radius:24px;padding:26px 28px;color:#fff;background:linear-gradient(120deg,#1e3a8a 0%,#2563eb 55%,#6366f1 100%);box-shadow:0 24px 48px -20px rgba(37,99,235,.55)}
.pf-hero:after{content:"";position:absolute;left:-80px;top:-120px;width:340px;height:340px;border-radius:50%;background:radial-gradient(circle,rgba(255,255,255,.18),transparent 70%)}
.pf-hero-row{position:relative;z-index:1;display:flex;align-items:center;gap:20px;flex-wrap:wrap}
.pf-avatar{width:76px;height:76px;border-radius:24px;background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.35);display:flex;align-items:center;justify-content:center;font-size:32px;font-weight:800;backdrop-filter:blur(6px);flex-shrink:0}
.pf-id{flex:1;min-width:240px}
.pf-name{font-size:26px;font-weight:800;margin:0 0 6px;line-height:1.3}
.pf-sub{display:flex;flex-wrap:wrap;gap:8px 18px;font-size:13px;opacity:.92}
.pf-sub span{display:inline-flex;align-items:center;gap:6px}
.pf-ltr{direction:ltr;unicode-bidi:embed}
.pf-tags{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}
.pf-tag{background:rgba(255,255,255,.16);border:1px solid rgba(255,255,255,.28);border-radius:999px;padding:4px 12px;font-size:12px;font-weight:700}
.pf-tag.gold{background:#fbbf24;border-color:#fbbf24;color:#422006}
.pf-hero-actions{display:flex;gap:10px;flex-wrap:wrap}
.pf-btn{font-family:inherit;border:0;border-radius:14px;height:44px;padding:0 18px;font-size:13.5px;font-weight:800;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:8px;white-space:nowrap;transition:transform .12s,box-shadow .2s,background .2s}
.pf-btn:active{transform:scale(.98)}
.pf-btn.white{background:#fff;color:#1d4ed8;box-shadow:0 8px 18px -8px rgba(15,23,42,.4)}
.pf-btn.glass{background:rgba(255,255,255,.14);color:#fff;border:1px solid rgba(255,255,255,.35)}
.pf-btn.glass:hover{background:rgba(255,255,255,.22)}
.pf-btn.primary{background:#2563eb;color:#fff;box-shadow:0 8px 18px -8px rgba(37,99,235,.7)}
.pf-btn.primary:hover{background:#1d4ed8}
.pf-btn.ghost{background:#fff;color:#475569;border:1px solid #e2e8f0}
.pf-btn.ghost:hover{background:#f8fafc}
.pf-btn.sm{height:34px;padding:0 12px;font-size:12px;border-radius:10px}
.pf-stats{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:12px;margin:18px 0}
.pf-stat{background:#fff;border:1px solid #e6ebf3;border-radius:18px;padding:14px 16px;box-shadow:0 6px 16px -12px rgba(15,23,42,.25)}
.pf-stat b{display:block;font-size:24px;font-weight:800;line-height:1.2}
.pf-stat span{font-size:12px;color:#64748b;font-weight:600}
.pf-stat.green b{color:#16a34a}.pf-stat.blue b{color:#2563eb}.pf-stat.red b{color:#dc2626}.pf-stat.amber b{color:#d97706}.pf-stat.violet b{color:#7c3aed}
.pf-grid{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:18px;align-items:start}
.pf-card{background:#fff;border:1px solid #e6ebf3;border-radius:20px;box-shadow:0 10px 28px -18px rgba(15,23,42,.3);overflow:hidden}
.pf-card-h{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:16px 18px 0}
.pf-card-h h3{margin:0;font-size:15px;font-weight:800;color:#0f172a}
.pf-card-b{padding:14px 18px 18px}
.pf-highlight{border-radius:16px;padding:14px 16px;background:linear-gradient(135deg,#eff6ff,#eef2ff);border:1px solid #dbeafe;margin-bottom:10px}
.pf-highlight.muted{background:#f8fafc;border-color:#eef2f7}
.pf-highlight small{display:block;font-size:11.5px;color:#64748b;font-weight:700;margin-bottom:4px}
.pf-highlight strong{display:block;font-size:15px;font-weight:800;color:#1e3a8a}
.pf-highlight.muted strong{color:#334155}
.pf-highlight p{margin:4px 0 0;font-size:12.5px;color:#475569}
.pf-kv{display:grid;grid-template-columns:auto 1fr;gap:9px 14px;font-size:13px}
.pf-kv dt{color:#94a3b8;font-weight:700;white-space:nowrap}
.pf-kv dd{margin:0;font-weight:700;color:#1e293b;word-break:break-word}
.pf-tabs{display:flex;gap:6px;padding:8px;background:#f1f5f9;border-radius:16px;margin-bottom:14px;flex-wrap:wrap}
.pf-tab{font-family:inherit;border:0;background:transparent;color:#475569;border-radius:12px;padding:9px 16px;font-size:13px;font-weight:800;cursor:pointer;display:inline-flex;align-items:center;gap:8px}
.pf-tab .n{background:#e2e8f0;color:#475569;border-radius:999px;padding:1px 8px;font-size:11px}
.pf-tab.on{background:#fff;color:#1d4ed8;box-shadow:0 4px 12px -6px rgba(15,23,42,.25)}
.pf-tab.on .n{background:#dbeafe;color:#1d4ed8}
.pf-pane{display:none}.pf-pane.on{display:block;animation:pfIn .25s ease}
@keyframes pfIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}
.pf-filter{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px}
.pf-chipbtn{font-family:inherit;border:1px solid #e2e8f0;background:#fff;color:#475569;border-radius:999px;padding:5px 12px;font-size:12px;font-weight:700;cursor:pointer}
.pf-chipbtn.on{background:#0f172a;color:#fff;border-color:#0f172a}
.pf-appt{border:1px solid #eef2f7;border-radius:16px;padding:14px 16px;margin-bottom:10px;display:grid;grid-template-columns:150px minmax(0,1fr) auto;gap:14px;align-items:start;transition:border-color .2s,box-shadow .2s}
.pf-appt:hover{border-color:#c7d2fe;box-shadow:0 10px 22px -16px rgba(37,99,235,.45)}
.pf-appt.next{border-color:#93c5fd;background:linear-gradient(90deg,#fff,#f5f9ff)}
.pf-date b{display:block;font-size:14px;font-weight:800}
.pf-date span{font-size:12px;color:#64748b;font-weight:700}
.pf-appt-main{min-width:0}
.pf-appt-title{font-size:14px;font-weight:800;margin-bottom:6px}
.pf-meta{display:flex;flex-wrap:wrap;gap:6px 14px;font-size:12px;color:#475569}
.pf-meta span b{color:#94a3b8;font-weight:700;margin-left:4px}
.pf-chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
.pf-chip{display:inline-flex;align-items:center;gap:5px;border-radius:999px;padding:3px 10px;font-size:11.5px;font-weight:800;white-space:nowrap}
.pf-chip.green{background:#ecfdf3;color:#15803d}.pf-chip.red{background:#fef2f2;color:#b91c1c}.pf-chip.amber{background:#fffbeb;color:#b45309}
.pf-chip.gray{background:#f1f5f9;color:#475569}.pf-chip.blue{background:#eff6ff;color:#1d4ed8}.pf-chip.violet{background:#f5f3ff;color:#6d28d9}
.pf-chip.gold{background:#fef3c7;color:#92400e}
.pf-appt-actions{display:flex;flex-direction:column;gap:6px}
.pf-comment{margin-top:8px;background:#f8fafc;border-radius:10px;padding:8px 10px;font-size:12px;color:#334155}
.pf-empty{text-align:center;color:#94a3b8;font-weight:700;padding:30px 10px;font-size:13px}
.pf-timeline{position:relative;padding-right:18px}
.pf-timeline:before{content:"";position:absolute;right:6px;top:6px;bottom:6px;width:2px;background:#e2e8f0;border-radius:2px}
.pf-ev{position:relative;margin-bottom:12px;background:#fff;border:1px solid #eef2f7;border-radius:14px;padding:12px 14px}
.pf-ev:before{content:"";position:absolute;right:-17px;top:16px;width:12px;height:12px;border-radius:50%;background:#2563eb;border:3px solid #dbeafe}
.pf-ev.pending:before{background:#d97706;border-color:#fde68a}.pf-ev.canceled:before{background:#94a3b8;border-color:#e2e8f0}
.pf-ev.note:before{background:#7c3aed;border-color:#ddd6fe}.pf-ev.legacy:before,.pf-ev.appointment:before{background:#0ea5e9;border-color:#bae6fd}
.pf-ev-h{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;font-size:12px;color:#64748b;font-weight:700;margin-bottom:6px}
.pf-ev-h strong{color:#0f172a;font-size:13px}
.pf-ev p{margin:0;font-size:13px;line-height:1.9;white-space:pre-line;color:#1e293b}
.pf-form label{display:block;font-size:12px;font-weight:800;color:#475569;margin-bottom:6px}
.pf-input{width:100%;font-family:inherit;border:1px solid #e2e8f0;border-radius:12px;padding:10px 12px;font-size:13px;background:#fff;color:#0f172a;transition:border-color .2s,box-shadow .2s}
.pf-input:focus{outline:0;border-color:#93c5fd;box-shadow:0 0 0 4px rgba(147,197,253,.35)}
textarea.pf-input{min-height:96px;resize:vertical;line-height:1.9}
.pf-fields{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.pf-fields .full{grid-column:1/-1}
.pf-help{font-size:11.5px;color:#94a3b8;margin-top:6px}
.pf-modal{position:fixed;inset:0;z-index:30000;display:none;align-items:center;justify-content:center;background:rgba(15,23,42,.45);backdrop-filter:blur(3px);padding:20px}
.pf-modal.on{display:flex}
.pf-modal-box{width:620px;max-width:100%;max-height:calc(100vh - 40px);overflow:auto;background:#fff;border-radius:22px;box-shadow:0 30px 60px -20px rgba(15,23,42,.5);direction:rtl;text-align:right;animation:pfIn .25s ease}
.pf-modal-h{display:flex;justify-content:space-between;align-items:center;padding:18px 20px;border-bottom:1px solid #eef2f7}
.pf-modal-h h3{margin:0;font-size:16px;font-weight:800}
.pf-x{border:0;background:#f1f5f9;border-radius:10px;width:34px;height:34px;cursor:pointer;font-size:18px;color:#475569}
.pf-modal-b{padding:18px 20px}
.pf-tpls{display:grid;gap:8px;max-height:260px;overflow:auto;padding:2px}
.pf-tpl{border:1px solid #e2e8f0;border-radius:14px;padding:10px 12px;cursor:pointer;display:block;transition:border-color .2s,background .2s}
.pf-tpl:hover{border-color:#bfdbfe}
.pf-tpl input{margin-left:8px}
.pf-tpl b{font-size:13px}
.pf-tpl p{margin:6px 0 0;font-size:12px;color:#64748b;line-height:1.8;white-space:pre-line}
.pf-tpl.on{border-color:#2563eb;background:#eff6ff}
.pf-checks{display:flex;gap:16px;flex-wrap:wrap;font-size:13px;font-weight:700}
.pf-checks label{display:inline-flex;align-items:center;gap:6px;margin:0;color:#334155}
@media (max-width:1100px){.pf-grid{grid-template-columns:1fr}.pf-stats{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media (max-width:640px){.pf-appt{grid-template-columns:1fr}.pf-fields{grid-template-columns:1fr}.pf-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>

<div class="pf yekan">
    @if (session('pf_ok') || session('successful'))
        <div class="pf-flash ok">✓ {{ session('pf_ok') ?: session('successful') }}</div>
    @endif
    @if (session('sys_error'))
        <div class="pf-flash err">{{ session('sys_error') }}</div>
    @endif
    @if ($errors->any())
        <div class="pf-flash err">{{ implode(' · ', $errors->all()) }}</div>
    @endif

    {{-- ===== Header ===== --}}
    <div class="pf-hero">
        <div class="pf-hero-row">
            <div class="pf-avatar">{{ $initial }}</div>
            <div class="pf-id">
                <h1 class="pf-name">{{ $d['name'] ?: 'بدون نام' }}</h1>
                <div class="pf-sub">
                    <span>📱 <span class="pf-ltr">{{ $fa($d['phone']) }}</span></span>
                    @if ($secondMobile)<span>☎ شماره دوم: <span class="pf-ltr">{{ $fa($secondMobile) }}</span></span>@endif
                    @if ($d['national_code'])<span>کد ملی: {{ $fa($d['national_code']) }}</span>@endif
                    <span>پرونده: {{ $fa($d['file_no'] ?: $user->id) }}</span>
                    @if ($d['city'])<span>📍 {{ $d['city'] }}{{ $d['province'] && $d['province'] !== $d['city'] ? ' / ' . $d['province'] : '' }}</span>@endif
                </div>
                <div class="pf-tags">
                    @if ($zibayar)
                        <span class="pf-tag gold">زیبایار: {{ $zibayar['agent_name'] ?: '—' }}</span>
                    @endif
                    @if (!empty($sum['is_first_appointment']))<span class="pf-tag">نوبت اول</span>@endif
                    @if (!empty($sum['identifier_code']) && !$zibayar)<span class="pf-tag">معرف: {{ $sum['identifier_code'] }}</span>@endif
                    @if (!empty($sum['doctor']['name']))<span class="pf-tag">{{ $sum['doctor']['name'] }}</span>@endif
                    <span class="pf-tag">عضو از {{ $jdt($user->created_at) }}</span>
                </div>
            </div>
            <div class="pf-hero-actions">
                <button type="button" class="pf-btn white" data-sms-open>✉ ارسال پیامک</button>
                <a class="pf-btn glass" href="#tab-notes" data-tab-go="notes">✎ ثبت یادداشت</a>
                <a class="pf-btn glass" href="{{ route('admin.user.edit', $user->id) }}">⚙ ویرایش کاربر</a>
            </div>
        </div>
    </div>

    {{-- ===== Numbers ===== --}}
    <div class="pf-stats">
        <div class="pf-stat blue"><b>{{ $fa($d['appointments_total']) }}</b><span>کل نوبت‌ها</span></div>
        <div class="pf-stat green"><b>{{ $fa($d['appointments_received_count']) }}</b><span>نوبت دریافتی</span></div>
        <div class="pf-stat amber"><b>{{ $fa($d['appointments_active_count']) }}</b><span>نوبت فعال</span></div>
        <div class="pf-stat red"><b>{{ $fa($d['appointments_cancelled_count']) }}</b><span>کنسل شده</span></div>
        <div class="pf-stat violet"><b>{{ $fa($d['appointments_in_person']) }}</b><span>حضوری</span></div>
        <div class="pf-stat"><b>{{ $fa(count($sms)) }}</b><span>پیامک</span></div>
    </div>

    <div class="pf-grid">
        {{-- ===== Main column ===== --}}
        <div>
            <div class="pf-tabs" role="tablist">
                <button type="button" class="pf-tab on" data-tab="appts">نوبت‌ها <span class="n">{{ $fa(count($d['appointments'])) }}</span></button>
                <button type="button" class="pf-tab" data-tab="sms">پیامک‌ها <span class="n">{{ $fa(count($sms)) }}</span></button>
                <button type="button" class="pf-tab" data-tab="notes">یادداشت‌ها <span class="n">{{ $fa(count($notes)) }}</span></button>
                <button type="button" class="pf-tab" data-tab="profile">ویرایش اطلاعات</button>
            </div>

            {{-- Appointments --}}
            <div class="pf-pane on" id="pane-appts">
                <div class="pf-card"><div class="pf-card-b">
                    <div class="pf-filter">
                        <button type="button" class="pf-chipbtn on" data-f="all">همه</button>
                        <button type="button" class="pf-chipbtn" data-f="active">فعال</button>
                        <button type="button" class="pf-chipbtn" data-f="received">دریافتی</button>
                        <button type="button" class="pf-chipbtn" data-f="canceled">کنسل</button>
                    </div>
                    @forelse ($d['appointments'] as $a)
                        @php
                            $tone = $statusTone[$a['status']] ?? 'gray';
                            $isNext = $next && $next['id'] === $a['id'];
                            $f = in_array($a['status'], [2, 3]) ? 'canceled' : ($a['status'] === 1 ? 'received active' : 'active');
                            $zb = str_replace(['ي', ' ', "\u{200C}"], ['ی', '', ''], (string) $a['identifier_code']) === 'زیبایار';
                        @endphp
                        <div class="pf-appt {{ $isNext ? 'next' : '' }}" data-k="{{ $f }}">
                            <div class="pf-date">
                                <b>{{ $jd($a['date'], false) }}</b>
                                <span>{{ $fa(explode('/', $a['date'])[0] ?? '') }} · ساعت {{ $fa($a['time']) }}</span>
                                @if ($isNext)<div class="pf-chips"><span class="pf-chip blue">نوبت بعدی</span></div>@endif
                            </div>
                            <div class="pf-appt-main">
                                <div class="pf-appt-title">{{ $a['service'] ?: ($a['part'] ?: 'نوبت') }}</div>
                                <div class="pf-meta">
                                    @if ($a['doctor']['name'])<span><b>پزشک</b>{{ $a['doctor']['name'] }}</span>@endif
                                    @if ($a['part'])<span><b>بخش</b>{{ $a['part'] }}</span>@endif
                                    @if ($a['agent_name'])<span><b>ثبت‌کننده</b>{{ $a['agent_name'] }}</span>@endif
                                    @if ($a['tracking_code'])<span><b>کد پیگیری</b>{{ $fa($a['tracking_code']) }}</span>@endif
                                    @if ($a['amount_paid'])<span><b>پرداختی</b>{{ $fa(number_format((float) $a['amount_paid'])) }}</span>@endif
                                    <span><b>ثبت</b>{{ $jdt($a['created_at']) }}</span>
                                </div>
                                <div class="pf-chips">
                                    <span class="pf-chip {{ $tone }}">{{ $a['status_label'] }}</span>
                                    <span class="pf-chip {{ $a['is_confirmed'] ? 'green' : 'gray' }}">{{ $a['is_confirmed_label'] }}</span>
                                    <span class="pf-chip gray">{{ $a['kind_label'] }}</span>
                                    @if ($a['appointment_category_label'])<span class="pf-chip violet">{{ $a['appointment_category_label'] }}</span>@endif
                                    @if ($a['visit_label'])<span class="pf-chip blue">{{ $a['visit_label'] }}</span>@endif
                                    @if ($a['identifier_code'])<span class="pf-chip {{ $zb ? 'gold' : 'gray' }}">معرف: {{ $a['identifier_code'] }}</span>@endif
                                </div>
                                @if ($a['confirmed_comment'])<div class="pf-comment">💬 {{ $a['confirmed_comment'] }}</div>@endif
                            </div>
                            <div class="pf-appt-actions">
                                <button type="button" class="pf-btn primary sm" data-sms-open data-appt="{{ $a['id'] }}">✉ پیامک</button>
                                <a class="pf-btn ghost sm" href="{{ route('admin.appointment_user.edit', $a['id']) }}" target="_blank" rel="noopener">✎ ویرایش</a>
                            </div>
                        </div>
                    @empty
                        <div class="pf-empty">برای این بیمار هنوز نوبتی ثبت نشده است</div>
                    @endforelse
                </div></div>
            </div>

            {{-- SMS --}}
            <div class="pf-pane" id="pane-sms">
                <div class="pf-card">
                    <div class="pf-card-h"><h3>پیامک‌های ارسال‌شده</h3><button type="button" class="pf-btn primary sm" data-sms-open>✉ پیامک جدید</button></div>
                    <div class="pf-card-b">
                        @if (count($sms))
                            <div class="pf-timeline">
                                @foreach ($sms as $s)
                                    <div class="pf-ev {{ $s['status'] }}">
                                        <div class="pf-ev-h">
                                            <strong>{{ $s['title'] }}</strong>
                                            <span>{{ $jdt($s['at']) }}{{ $s['by_name'] ? ' · ' . $s['by_name'] : '' }}</span>
                                        </div>
                                        @if ($s['text'])<p>{{ $s['text'] }}</p>@endif
                                        <div class="pf-chips">
                                            <span class="pf-chip {{ $s['status'] === 'sent' ? 'green' : ($s['status'] === 'pending' ? 'amber' : 'gray') }}">{{ $s['status'] === 'sent' ? 'ارسال شد' : ($s['status'] === 'pending' ? 'در صف ارسال' : 'لغو شد') }}</span>
                                            @if ($s['appointment'])<span class="pf-chip blue">نوبت {{ $jd($s['appointment'], true) }}</span>@endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="pf-empty">هنوز پیامکی برای این بیمار ثبت نشده است</div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Notes --}}
            <div class="pf-pane" id="pane-notes">
                <div class="pf-card" style="margin-bottom:14px">
                    <div class="pf-card-h"><h3>یادداشت جدید</h3></div>
                    <div class="pf-card-b">
                        <form method="post" action="{{ route('admin.patient_file.note', $user->id) }}" class="pf-form">
                            @csrf
                            <textarea name="text" class="pf-input" placeholder="مثلاً: تماس گرفت، برای ترمیم سؤال داشت؛ قرار شد هفته بعد پیگیری شود…" required>{{ old('text') }}</textarea>
                            <div style="display:flex;justify-content:space-between;align-items:center;margin-top:10px;gap:10px">
                                <span class="pf-help">یادداشت با نام شما و زمان ثبت ذخیره می‌شود.</span>
                                <button class="pf-btn primary" type="submit">ثبت یادداشت</button>
                            </div>
                        </form>
                    </div>
                </div>
                <div class="pf-card"><div class="pf-card-b">
                    @if (count($notes))
                        <div class="pf-timeline">
                            @foreach ($notes as $n)
                                <div class="pf-ev {{ $n['kind'] }}">
                                    <div class="pf-ev-h">
                                        <strong>{{ $n['kind'] === 'note' ? 'یادداشت' : ($n['kind'] === 'legacy' ? 'یادداشت پرونده (قدیمی)' : 'توضیح نوبت ' . $jd($n['appointment'] ?? '', true)) }}</strong>
                                        <span>{{ $n['at'] ? $jdt($n['at']) : '' }}{{ $n['by_name'] ? ' · ' . $n['by_name'] : '' }}</span>
                                    </div>
                                    <p>{{ $n['text'] }}</p>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="pf-empty">هنوز یادداشتی ثبت نشده است</div>
                    @endif
                </div></div>
            </div>

            {{-- Edit --}}
            <div class="pf-pane" id="pane-profile">
                <div class="pf-card">
                    <div class="pf-card-h"><h3>ویرایش اطلاعات بیمار</h3></div>
                    <div class="pf-card-b">
                        <form method="post" action="{{ route('admin.patient_file.profile', $user->id) }}" class="pf-form">
                            @csrf
                            <div class="pf-fields">
                                <div><label>نام</label><input class="pf-input" name="first_name" value="{{ old('first_name', $profile['first_name']) }}" required></div>
                                <div><label>نام خانوادگی</label><input class="pf-input" name="last_name" value="{{ old('last_name', $profile['last_name']) }}" required></div>
                                <div><label>شماره دوم</label><input class="pf-input pf-ltr" name="second_mobile" inputmode="numeric" value="{{ old('second_mobile', $profile['second_mobile']) }}" placeholder="09…"></div>
                                <div><label>کد ملی</label><input class="pf-input pf-ltr" name="national_code" inputmode="numeric" value="{{ old('national_code', $profile['national_code']) }}"></div>
                                <div><label>شماره پرونده</label><input class="pf-input" name="medical_record_number" value="{{ old('medical_record_number', $profile['medical_record_number']) }}"></div>
                                <div><label>موبایل اصلی</label><input class="pf-input pf-ltr" value="{{ $user->mobile }}" disabled><div class="pf-help">برای تغییر موبایل اصلی از «ویرایش کاربر» استفاده کنید.</div></div>
                                <div class="full"><label>آدرس (شهر / استان)</label><input class="pf-input" name="address" value="{{ old('address', $profile['address']) }}" placeholder="تهران / تهران"></div>
                            </div>
                            <div style="display:flex;justify-content:flex-end;margin-top:16px"><button class="pf-btn primary" type="submit">ذخیره تغییرات</button></div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        {{-- ===== Side column ===== --}}
        <div>
            <div class="pf-card" style="margin-bottom:14px">
                <div class="pf-card-h"><h3>نوبت‌های مهم</h3></div>
                <div class="pf-card-b">
                    <div class="pf-highlight">
                        <small>نوبت بعدی</small>
                        @if ($next)
                            <strong>{{ $jd($next['date']) }} · ساعت {{ $fa($next['time']) }}</strong>
                            <p>{{ $next['service'] ?: $next['part'] }}{{ $next['doctor']['name'] ? ' · ' . $next['doctor']['name'] : '' }}</p>
                        @else
                            <strong>نوبت آینده‌ای ندارد</strong>
                        @endif
                    </div>
                    <div class="pf-highlight muted">
                        <small>آخرین نوبت دریافتی</small>
                        @if ($last)
                            <strong>{{ $jd($last['date']) }} · ساعت {{ $fa($last['time']) }}</strong>
                            <p>{{ $last['service'] ?: $last['part'] }}</p>
                        @else
                            <strong>—</strong>
                        @endif
                    </div>
                </div>
            </div>
            <div class="pf-card" style="margin-bottom:14px">
                <div class="pf-card-h"><h3>مشخصات</h3></div>
                <div class="pf-card-b">
                    <dl class="pf-kv">
                        <dt>موبایل</dt><dd class="pf-ltr" style="text-align:right">{{ $fa($d['phone']) }}</dd>
                        <dt>شماره دوم</dt><dd class="pf-ltr" style="text-align:right">{{ $secondMobile ? $fa($secondMobile) : '—' }}</dd>
                        <dt>کد ملی</dt><dd>{{ $d['national_code'] ? $fa($d['national_code']) : '—' }}</dd>
                        <dt>شماره پرونده</dt><dd>{{ $fa($d['file_no'] ?: '—') }}</dd>
                        <dt>شهر / استان</dt><dd>{{ $d['city'] ?: '—' }}{{ $d['province'] ? ' / ' . $d['province'] : '' }}</dd>
                        <dt>آدرس</dt><dd>{{ $d['address'] ?: '—' }}</dd>
                        <dt>آنلاین</dt><dd>{{ $fa($d['appointments_online']) }} نوبت</dd>
                        @if (!empty($sum['tracking_code']))<dt>کد پیگیری</dt><dd>{{ $fa($sum['tracking_code']) }}</dd>@endif
                    </dl>
                </div>
            </div>
            @if ($zibayar)
                <div class="pf-card">
                    <div class="pf-card-h"><h3>زیبایار</h3></div>
                    <div class="pf-card-b">
                        <div class="pf-highlight" style="background:linear-gradient(135deg,#fffbeb,#fef3c7);border-color:#fde68a">
                            <small>تماس‌های این بیمار اول به این شخص وصل می‌شود</small>
                            <strong style="color:#92400e">{{ $zibayar['agent_name'] ?: '—' }}</strong>
                            <p>نوبت {{ $jd($zibayar['date']) }}</p>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

{{-- ===== SMS modal (uses the existing «پیامک استاندارد» of each appointment) ===== --}}
<div class="pf-modal" id="pf-sms" aria-hidden="true">
    <div class="pf-modal-box">
        <div class="pf-modal-h"><h3>ارسال پیامک به {{ $d['name'] ?: $d['phone'] }}</h3><button type="button" class="pf-x" data-sms-close>×</button></div>
        @if (count($d['appointments']))
            <form method="post" id="pf-sms-form" action="" class="pf-modal-b pf-form">
                @csrf
                <label>برای کدام نوبت؟</label>
                <select class="pf-input" id="pf-sms-appt">
                    @foreach ($apptOptions as $o)
                        <option value="{{ $o['id'] }}" data-time="{{ $o['time'] }}" {{ $o['id'] === $defaultAppt ? 'selected' : '' }}>{{ $o['label'] }}</option>
                    @endforeach
                </select>
                <div class="pf-help">تاریخ، روز، بخش و پزشکِ همین نوبت داخل متن پیامک قرار می‌گیرد.</div>

                <label style="margin-top:14px">متن پیامک</label>
                <div class="pf-tpls">
                    @foreach ($smsTemplates as $i => $t)
                        <label class="pf-tpl {{ $i === 0 ? 'on' : '' }}">
                            <input type="radio" name="template" value="{{ $t['key'] }}" {{ $i === 0 ? 'checked' : '' }}>
                            <b>{{ $t['title'] }}</b>
                            <p>{{ $t['text'] }}</p>
                        </label>
                    @endforeach
                </div>

                <div class="pf-fields" style="margin-top:14px">
                    <div><label>ساعت حضور</label><input class="pf-input pf-ltr" name="time_from" id="pf-sms-time" placeholder="10:00" required pattern="([01][0-9]|2[0-3]):[0-5][0-9]"></div>
                    <div>
                        <label>ارسال به</label>
                        <div class="pf-checks" style="padding-top:8px">
                            <label><input type="checkbox" name="send_sms_to_primary_mobile" value="1" checked> <span class="pf-ltr">{{ $fa($d['phone']) }}</span></label>
                            @if ($secondMobile)<label><input type="checkbox" name="send_sms_to_second_mobile" value="1"> <span class="pf-ltr">{{ $fa($secondMobile) }}</span></label>@endif
                        </div>
                    </div>
                </div>
                <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:18px">
                    <button type="button" class="pf-btn ghost" data-sms-close>انصراف</button>
                    <button type="submit" class="pf-btn primary">ارسال پیامک</button>
                </div>
            </form>
        @else
            <div class="pf-modal-b"><div class="pf-empty">پیامک‌های آماده به یک نوبت وابسته‌اند؛ این بیمار هنوز نوبتی ندارد.</div></div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var smsUrl = @json(route('admin.standard_sms.send', '__ID__'));
    // tabs (remembered in the address: #tab-sms, #tab-notes, #tab-profile)
    function tab(name) {
        document.querySelectorAll('.pf-tab').forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-tab') === name); });
        document.querySelectorAll('.pf-pane').forEach(function (p) { p.classList.toggle('on', p.id === 'pane-' + name); });
        if (history.replaceState) history.replaceState(null, '', '#tab-' + name);
    }
    document.querySelectorAll('.pf-tab').forEach(function (b) { b.addEventListener('click', function () { tab(b.getAttribute('data-tab')); }); });
    document.querySelectorAll('[data-tab-go]').forEach(function (a) {
        a.addEventListener('click', function (e) { e.preventDefault(); tab(a.getAttribute('data-tab-go')); var t = document.querySelector('#pane-notes textarea'); if (t) t.focus(); });
    });
    var m = /^#tab-(appts|sms|notes|profile)$/.exec(location.hash);
    if (m) tab(m[1]);

    // appointment filter
    document.querySelectorAll('.pf-chipbtn').forEach(function (b) {
        b.addEventListener('click', function () {
            var f = b.getAttribute('data-f');
            document.querySelectorAll('.pf-chipbtn').forEach(function (x) { x.classList.toggle('on', x === b); });
            document.querySelectorAll('.pf-appt').forEach(function (r) {
                r.style.display = f === 'all' || (' ' + r.getAttribute('data-k') + ' ').indexOf(' ' + f + ' ') >= 0 ? '' : 'none';
            });
        });
    });

    // SMS modal
    var modal = document.getElementById('pf-sms'), form = document.getElementById('pf-sms-form');
    var sel = document.getElementById('pf-sms-appt'), time = document.getElementById('pf-sms-time');
    function syncAppt() {
        if (!sel || !form) return;
        form.action = smsUrl.replace('__ID__', sel.value);
        var o = sel.options[sel.selectedIndex];
        if (o && o.getAttribute('data-time')) time.value = o.getAttribute('data-time');
    }
    if (sel) sel.addEventListener('change', syncAppt);
    document.querySelectorAll('[data-sms-open]').forEach(function (b) {
        b.addEventListener('click', function () {
            var id = b.getAttribute('data-appt');
            if (id && sel) sel.value = id;
            syncAppt();
            modal.classList.add('on');
        });
    });
    document.querySelectorAll('[data-sms-close]').forEach(function (b) { b.addEventListener('click', function () { modal.classList.remove('on'); }); });
    modal.addEventListener('click', function (e) { if (e.target === modal) modal.classList.remove('on'); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') modal.classList.remove('on'); });
    document.querySelectorAll('.pf-tpl input').forEach(function (r) {
        r.addEventListener('change', function () {
            document.querySelectorAll('.pf-tpl').forEach(function (l) { l.classList.toggle('on', l.contains(r) && r.checked); });
        });
    });
    if (form) form.addEventListener('submit', function (e) {
        if (!form.querySelector('input[type=checkbox]:checked')) { e.preventDefault(); alert('حداقل یک شماره را برای ارسال انتخاب کنید'); }
    });
})();
</script>
@endpush
