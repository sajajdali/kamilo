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
@php
    // "1405/04/30" → ['d' => '۳۰', 'm' => 'تیر', 'y' => '۱۴۰۵', 'w' => 'سه شنبه']
    $tile = function ($date) use ($fa) {
        $p = array_map('intval', explode('/', (string) $date));
        if (count($p) !== 3 || !$p[0]) return ['d' => '—', 'm' => '', 'y' => '', 'w' => ''];
        $t = jmktime(12, 0, 0, $p[1], $p[2], $p[0]);
        return ['d' => jdate('j', $t), 'm' => jdate('F', $t), 'y' => jdate('Y', $t), 'w' => jdate('l', $t)];
    };
    // 754 → "۱۲ دقیقه و ۳۴ ثانیه" / 3720 → "۱ ساعت و ۲ دقیقه"
    $dur = function ($sec, $short = false) use ($fa) {
        $sec = (int) $sec;
        if ($sec <= 0) return $short ? '۰' : '—';
        $h = intdiv($sec, 3600); $m = intdiv($sec % 3600, 60); $s = $sec % 60;
        if ($short) return $fa(($h ? $h . ':' . str_pad($m, 2, '0', STR_PAD_LEFT) : $m) . ':' . str_pad($s, 2, '0', STR_PAD_LEFT));
        $p = [];
        if ($h) $p[] = $fa($h) . ' ساعت';
        if ($m) $p[] = $fa($m) . ' دقیقه';
        if ($s && !$h) $p[] = $fa($s) . ' ثانیه';
        return implode(' و ', $p);
    };
    $ago = function ($dt) {
        if (!$dt) return '';
        $days = (int) floor((strtotime(date('Y-m-d')) - strtotime($dt->format('Y-m-d'))) / 86400);
        if ($days <= 0) return 'امروز';
        if ($days === 1) return 'دیروز';
        if ($days < 30) return tr_num($days, 'fa') . ' روز پیش';
        if ($days < 365) return tr_num((int) floor($days / 30), 'fa') . ' ماه پیش';
        return tr_num((int) floor($days / 365), 'fa') . ' سال پیش';
    };
    $dot = ['amber' => '#e0a028', 'green' => '#37bc9b', 'red' => '#e5534b', 'gray' => '#a3aab4', 'blue' => '#4a89dc', 'violet' => '#967adc'];
@endphp
@section('content')
<style>
.pf{direction:rtl;text-align:right;color:#30363e;padding:20px 24px 48px;max-width:1240px;margin:0 auto;font-size:13px}
.pf *{box-sizing:border-box}
.pf a{text-decoration:none}
.pf .muted{color:#8a929c}
.pf .ltr{direction:ltr;unicode-bidi:isolate;display:inline-block}
.pf-note-bar{padding:10px 14px;border-radius:4px;margin-bottom:14px;font-weight:600;border-right:3px solid}
.pf-note-bar.ok{background:#eef8f5;color:#2a8a71;border-color:#37bc9b}
.pf-note-bar.err{background:#fcefee;color:#b8433c;border-color:#e5534b}
.pf-box{background:#fff;border:1px solid #e3e5e8;border-radius:6px}
.pf-box + .pf-box{margin-top:16px}
.pf-box-h{display:flex;align-items:center;justify-content:space-between;padding:13px 16px;border-bottom:1px solid #eef0f2}
.pf-box-h h4{margin:0;font-size:13.5px;font-weight:700;color:#30363e}
.pf-box-b{padding:16px}
/* header */
.pf-head{display:flex;align-items:center;gap:16px;padding:20px;flex-wrap:wrap}
.pf-av{width:58px;height:58px;border-radius:50%;background:#e9f6f2;color:#2a9479;display:flex;align-items:center;justify-content:center;font-size:24px;font-weight:700;flex-shrink:0}
.pf-who{flex:1;min-width:240px}
.pf-who h2{margin:0 0 6px;font-size:19px;font-weight:700;color:#262b31}
.pf-line{color:#6f7781;line-height:2}
.pf-line > span + span:before{content:"";display:inline-block;width:3px;height:3px;border-radius:50%;background:#c3c8ce;vertical-align:middle;margin:0 9px}
.pf-zb{display:inline-block;margin-top:4px;color:#a06c00;background:#fdf6e3;border:1px solid #f3e2b3;border-radius:3px;padding:1px 8px;font-size:12px}
.pf-acts{display:flex;gap:8px;flex-wrap:wrap}
.pf-b{font-family:inherit;display:inline-flex;align-items:center;gap:7px;height:36px;padding:0 14px;border-radius:4px;font-size:12.5px;font-weight:600;cursor:pointer;border:1px solid #d9dde1;background:#fff;color:#4a525c;white-space:nowrap}
.pf-b:hover{background:#f6f7f8;color:#30363e}
.pf-b.go{background:#37bc9b;border-color:#37bc9b;color:#fff}
.pf-b.go:hover{background:#2fa98a;border-color:#2fa98a;color:#fff}
.pf-b.xs{height:28px;padding:0 10px;font-size:12px}
.pf-b .fa{font-size:13px;opacity:.85}
.pf-nums{display:flex;border-top:1px solid #eef0f2}
.pf-nums div{flex:1;padding:12px 16px;border-left:1px solid #eef0f2}
.pf-nums div:last-child{border-left:0}
.pf-nums b{display:block;font-size:18px;font-weight:700;color:#262b31}
.pf-nums span{color:#8a929c;font-size:12px}
.pf-cols{display:grid;grid-template-columns:minmax(0,1fr) 310px;gap:16px;margin-top:16px;align-items:start}
/* tabs */
.pf-tabs{display:flex;gap:4px;border-bottom:1px solid #e3e5e8;padding:0 8px}
.pf-tab{font-family:inherit;background:none;border:0;border-bottom:2px solid transparent;margin-bottom:-1px;padding:13px 12px;color:#7a828c;font-size:13px;font-weight:600;cursor:pointer}
.pf-tab:hover{color:#30363e}
.pf-tab .n{color:#a3aab4;font-weight:400;margin-right:3px}
.pf-tab.on{color:#262b31;border-bottom-color:#37bc9b}
.pf-pane{display:none}.pf-pane.on{display:block}
.pf-filter{display:flex;gap:14px;padding:12px 16px;border-bottom:1px solid #f1f2f4}
.pf-chipbtn{font-family:inherit;background:none;border:0;padding:0;color:#8a929c;font-size:12.5px;cursor:pointer}
.pf-chipbtn.on{color:#2a9479;font-weight:700}
/* appointments */
.pf-row{display:flex;gap:16px;padding:16px;border-bottom:1px solid #f1f2f4}
.pf-row:last-child{border-bottom:0}
.pf-row.next{background:#f8fcfb}
.pf-cal{width:58px;flex-shrink:0;text-align:center;border:1px solid #e3e5e8;border-radius:5px;overflow:hidden;align-self:flex-start}
.pf-cal i{display:block;font-style:normal;background:#f4f5f6;color:#6f7781;font-size:11px;padding:3px 0}
.pf-cal b{display:block;font-size:20px;font-weight:700;color:#262b31;line-height:1.5;padding-top:2px}
.pf-cal small{display:block;color:#8a929c;font-size:11px;padding-bottom:4px}
.pf-row-main{flex:1;min-width:0}
.pf-row-t{display:flex;align-items:baseline;gap:10px;flex-wrap:wrap;margin-bottom:5px}
.pf-row-t strong{font-size:14px;color:#262b31}
.pf-st{font-size:12px;color:#5b636d;white-space:nowrap}
.pf-st:before{content:"";display:inline-block;width:7px;height:7px;border-radius:50%;background:var(--c);margin-left:5px;vertical-align:middle}
.pf-next{font-size:11px;color:#2a9479;border:1px solid #bfe7dc;border-radius:3px;padding:0 6px}
.pf-row .pf-line{font-size:12.5px;line-height:1.9}
.pf-row .pf-line b{font-weight:400;color:#a3aab4;margin-left:4px}
.pf-tags{margin-top:6px;display:flex;gap:6px;flex-wrap:wrap}
.pf-tg{font-size:11.5px;color:#5b636d;background:#f4f5f6;border-radius:3px;padding:1px 7px}
.pf-tg.zb{color:#a06c00;background:#fdf6e3}
.pf-cmt{margin-top:8px;padding:7px 10px;border-right:2px solid #d9dde1;background:#fafbfb;color:#4a525c;font-size:12.5px}
.pf-row-a{display:flex;flex-direction:column;gap:6px;align-items:stretch}
.pf-empty{text-align:center;color:#a3aab4;padding:36px 10px}
/* feed (sms / notes) */
.pf-feed > div{padding:14px 16px;border-bottom:1px solid #f1f2f4;display:flex;gap:12px}
.pf-feed > div:last-child{border-bottom:0}
.pf-ic{width:30px;height:30px;border-radius:50%;background:#f0f2f4;color:#7a828c;display:flex;align-items:center;justify-content:center;flex-shrink:0;font-size:13px}
.pf-ic.g{background:#e9f6f2;color:#2a9479}.pf-ic.a{background:#fdf3e1;color:#c0851a}.pf-ic.v{background:#f1edfb;color:#7d62c9}
.pf-feed-m{flex:1;min-width:0}
.pf-feed-h{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:4px}
.pf-feed-h strong{font-size:13px;color:#262b31}
.pf-feed-h span{color:#8a929c;font-size:12px}
.pf-feed p{margin:0;white-space:pre-line;line-height:1.95;color:#3f4650}
.pf-feed .pf-line{font-size:12px;margin-top:4px}
/* calls */
.pf-cstats{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));border-bottom:1px solid #f1f2f4}
.pf-cstats div{padding:12px 16px;border-left:1px solid #f1f2f4}
.pf-cstats div:last-child{border-left:0}
.pf-cstats span{display:block;color:#8a929c;font-size:11.5px;margin-bottom:3px}
.pf-cstats b{font-size:13.5px;color:#262b31;font-weight:700}
.pf-cstats b i{font-style:normal;color:#c3c8ce;margin:0 3px}
.pf-cstats b.r{color:#d04a42}
.pf-tbl{width:100%;border-collapse:collapse}
.pf-tbl th{font-weight:600;color:#8a929c;font-size:12px;text-align:right;padding:10px 16px;background:#fafbfb;border-bottom:1px solid #eef0f2;white-space:nowrap}
.pf-tbl td{padding:11px 16px;border-bottom:1px solid #f1f2f4;vertical-align:top;color:#3f4650}
.pf-tbl tr:last-child td{border-bottom:0}
.pf-tbl td b{font-weight:600;color:#262b31}
.pf-tbl td small{display:block;color:#8a929c;font-size:11.5px;margin-top:2px}
.pf-tbl td:first-child,.pf-tbl td:nth-child(2){white-space:nowrap}
.pf-tbl td.num{direction:ltr;text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}
.pf-tbl .pf-sumrow td{padding-top:0;color:#5b636d;font-size:12px;border-top:0}
.pf-tbl tr:has(+ .pf-sumrow) td{border-bottom:0}
.pf-dir{font-size:12px;margin-left:3px}.pf-dir.inbound{color:#37bc9b}.pf-dir.outbound{color:#4a89dc}
/* forms */
.pf-f label{display:block;font-size:12px;font-weight:600;color:#5b636d;margin-bottom:5px}
.pf-in{width:100%;font-family:inherit;font-size:13px;color:#262b31;border:1px solid #d9dde1;border-radius:4px;padding:8px 10px;background:#fff}
.pf-in:focus{outline:0;border-color:#37bc9b;box-shadow:0 0 0 2px rgba(55,188,155,.15)}
.pf-in[disabled]{background:#f6f7f8;color:#8a929c}
textarea.pf-in{min-height:86px;resize:vertical;line-height:1.9}
.pf-grid2{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.pf-grid2 .full{grid-column:1/-1}
.pf-help{font-size:11.5px;color:#a3aab4;margin-top:5px}
.pf-foot{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:12px}
/* side */
.pf-dl{margin:0}
.pf-dl div{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:1px dashed #eceef0}
.pf-dl div:last-child{border-bottom:0}
.pf-dl dt{color:#8a929c;font-weight:400}
.pf-dl dd{margin:0;color:#30363e;font-weight:600;text-align:left}
.pf-up{padding-right:10px;border-right:2px solid #37bc9b;margin-bottom:14px}
.pf-up.past{border-right-color:#d9dde1;margin-bottom:0}
.pf-up small{display:block;color:#8a929c;margin-bottom:2px}
.pf-up strong{display:block;font-size:13.5px;color:#262b31}
.pf-up span{color:#6f7781;font-size:12px}
/* modal */
.pf-modal{position:fixed;inset:0;z-index:30000;display:none;align-items:flex-start;justify-content:center;background:rgba(38,43,49,.45);padding:60px 16px 16px;overflow:auto}
.pf-modal.on{display:flex}
.pf-modal-box{width:600px;max-width:100%;background:#fff;border-radius:6px;box-shadow:0 12px 40px rgba(0,0,0,.18);direction:rtl;text-align:right}
.pf-x{background:none;border:0;color:#8a929c;font-size:20px;cursor:pointer;line-height:1}
.pf-tpls{border:1px solid #e3e5e8;border-radius:4px;max-height:250px;overflow:auto}
.pf-tpl{display:block;padding:10px 12px;border-bottom:1px solid #f1f2f4;cursor:pointer;margin:0;font-weight:400!important}
.pf-tpl:last-child{border-bottom:0}
.pf-tpl:hover{background:#fafbfb}
.pf-tpl.on{background:#f1faf7}
.pf-tpl input{margin:0 0 0 8px;vertical-align:middle}
.pf-tpl b{color:#262b31;font-size:13px}
.pf-tpl p{margin:4px 22px 0 0;color:#7a828c;font-size:12px;line-height:1.8;white-space:pre-line}
.pf-checks{display:flex;gap:16px;flex-wrap:wrap;padding-top:7px}
.pf-checks label{display:inline-flex;align-items:center;gap:6px;margin:0;font-weight:400;color:#30363e}
@media (max-width:1050px){.pf-cols{grid-template-columns:1fr}}
@media (max-width:900px){.pf-cstats{grid-template-columns:repeat(3,minmax(0,1fr))}.pf-tbl th:nth-child(5),.pf-tbl td:nth-child(5){display:none}}
@media (max-width:700px){.pf-nums{flex-wrap:wrap}.pf-nums div{flex:1 1 33%;border-bottom:1px solid #eef0f2}.pf-grid2{grid-template-columns:1fr}.pf-row{flex-wrap:wrap}.pf-row-a{flex-direction:row}}
</style>

<div class="pf yekan">
    @if (session('pf_ok') || session('successful'))
        <div class="pf-note-bar ok">{{ session('pf_ok') ?: session('successful') }}</div>
    @endif
    @if (session('sys_error'))
        <div class="pf-note-bar err">{{ session('sys_error') }}</div>
    @endif
    @if ($errors->any())
        <div class="pf-note-bar err">{{ implode(' · ', $errors->all()) }}</div>
    @endif

    {{-- header --}}
    <div class="pf-box">
        <div class="pf-head">
            <div class="pf-av">{{ $initial }}</div>
            <div class="pf-who">
                <h2>{{ $d['name'] ?: 'بدون نام' }}</h2>
                <div class="pf-line">
                    <span class="ltr">{{ $fa($d['phone']) }}</span>
                    <span>پرونده {{ $fa($d['file_no'] ?: $user->id) }}</span>
                    @if ($d['national_code'])<span>کد ملی {{ $fa($d['national_code']) }}</span>@endif
                    @if (!empty($sum['doctor']['name']))<span>{{ $sum['doctor']['name'] }}</span>@endif
                    <span>عضویت {{ jdate('j F Y', strtotime((string) $user->created_at)) }}</span>
                </div>
                @if ($zibayar)
                    <span class="pf-zb"><i class="fa fa-star"></i> زیبایار: {{ $zibayar['agent_name'] ?: '—' }}</span>
                @endif
            </div>
            <div class="pf-acts">
                <button type="button" class="pf-b go" data-sms-open><i class="fa fa-envelope-o"></i> ارسال پیامک</button>
                <a class="pf-b" href="#tab-notes" data-tab-go="notes"><i class="fa fa-sticky-note-o"></i> یادداشت</a>
                <a class="pf-b" href="{{ route('admin.user.edit', $user->id) }}"><i class="fa fa-user"></i> حساب کاربری</a>
            </div>
        </div>
        <div class="pf-nums">
            <div><b>{{ $fa($d['appointments_total']) }}</b><span>کل نوبت‌ها</span></div>
            <div><b>{{ $fa($d['appointments_received_count']) }}</b><span>دریافت شده</span></div>
            <div><b>{{ $fa($d['appointments_active_count']) }}</b><span>فعال</span></div>
            <div><b>{{ $fa($d['appointments_cancelled_count']) }}</b><span>کنسل</span></div>
            <div><b>{{ $fa($callStats['total']) }}</b><span>تماس</span></div>
            <div><b>{{ $fa(count($sms)) }}</b><span>پیامک</span></div>
        </div>
    </div>

    <div class="pf-cols">
        <div class="pf-box">
            <div class="pf-tabs" role="tablist">
                <button type="button" class="pf-tab on" data-tab="appts">نوبت‌ها <span class="n">{{ $fa(count($d['appointments'])) }}</span></button>
                <button type="button" class="pf-tab" data-tab="calls">تماس‌ها <span class="n">{{ $fa($callStats['total']) }}</span></button>
                <button type="button" class="pf-tab" data-tab="sms">پیامک‌ها <span class="n">{{ $fa(count($sms)) }}</span></button>
                <button type="button" class="pf-tab" data-tab="notes">یادداشت‌ها <span class="n">{{ $fa(count($notes)) }}</span></button>
                <button type="button" class="pf-tab" data-tab="profile">ویرایش اطلاعات</button>
            </div>

            {{-- appointments --}}
            <div class="pf-pane on" id="pane-appts">
                @if (count($d['appointments']))
                    <div class="pf-filter">
                        <button type="button" class="pf-chipbtn on" data-f="all">همه</button>
                        <button type="button" class="pf-chipbtn" data-f="active">فعال</button>
                        <button type="button" class="pf-chipbtn" data-f="received">دریافت شده</button>
                        <button type="button" class="pf-chipbtn" data-f="canceled">کنسل</button>
                    </div>
                @endif
                @forelse ($d['appointments'] as $a)
                    @php
                        $c = $tile($a['date']);
                        $isNext = $next && $next['id'] === $a['id'];
                        $f = in_array($a['status'], [2, 3]) ? 'canceled' : ($a['status'] === 1 ? 'received active' : 'active');
                        $zb = str_replace(['ي', ' ', "\u{200C}"], ['ی', '', ''], (string) $a['identifier_code']) === 'زیبایار';
                    @endphp
                    <div class="pf-row pf-appt {{ $isNext ? 'next' : '' }}" data-k="{{ $f }}">
                        <div class="pf-cal"><i>{{ $c['w'] }}</i><b>{{ $c['d'] }}</b><small>{{ $c['m'] }} {{ $c['y'] }}</small></div>
                        <div class="pf-row-main">
                            <div class="pf-row-t">
                                <strong>{{ $a['service'] ?: ($a['part'] ?: 'نوبت') }}</strong>
                                <span class="pf-st" style="--c:{{ $dot[$statusTone[$a['status']] ?? 'gray'] }}">{{ $a['status_label'] }}</span>
                                @if ($isNext)<span class="pf-next">نوبت بعدی</span>@endif
                            </div>
                            <div class="pf-line">
                                <span>ساعت {{ $fa($a['time']) }}</span>
                                @if ($a['doctor']['name'])<span>{{ $a['doctor']['name'] }}</span>@endif
                                @if ($a['part'] && $a['part'] !== $a['service'])<span>{{ $a['part'] }}</span>@endif
                                @if ($a['agent_name'])<span><b>ثبت</b>{{ $a['agent_name'] }}</span>@endif
                                @if ($a['tracking_code'])<span><b>پیگیری</b>{{ $fa($a['tracking_code']) }}</span>@endif
                                @if ($a['amount_paid'])<span><b>پرداخت</b>{{ $fa(number_format((float) $a['amount_paid'])) }}</span>@endif
                            </div>
                            <div class="pf-tags">
                                <span class="pf-tg">{{ $a['is_confirmed_label'] }}</span>
                                <span class="pf-tg">{{ $a['kind_label'] }}</span>
                                @if ($a['appointment_category_label'])<span class="pf-tg">{{ $a['appointment_category_label'] }}</span>@endif
                                @if ($a['visit_label'])<span class="pf-tg">{{ $a['visit_label'] }}</span>@endif
                                @if ($a['identifier_code'])<span class="pf-tg {{ $zb ? 'zb' : '' }}">معرف: {{ $a['identifier_code'] }}</span>@endif
                                <span class="pf-tg">ثبت {{ $jdt($a['created_at']) }}</span>
                            </div>
                            @if ($a['confirmed_comment'])<div class="pf-cmt">{{ $a['confirmed_comment'] }}</div>@endif
                        </div>
                        <div class="pf-row-a">
                            <button type="button" class="pf-b xs" data-sms-open data-appt="{{ $a['id'] }}"><i class="fa fa-envelope-o"></i> پیامک</button>
                            <a class="pf-b xs" href="{{ route('admin.appointment_user.edit', $a['id']) }}" target="_blank" rel="noopener"><i class="fa fa-pencil"></i> ویرایش</a>
                        </div>
                    </div>
                @empty
                    <div class="pf-empty">برای این بیمار نوبتی ثبت نشده است.</div>
                @endforelse
            </div>

            {{-- calls --}}
            <div class="pf-pane" id="pane-calls">
                @if ($callStats['total'])
                    <div class="pf-cstats">
                        <div><span>ورودی / خروجی</span><b>{{ $fa($callStats['inbound']) }} <i>/</i> {{ $fa($callStats['outbound']) }}</b></div>
                        <div><span>پاسخ داده</span><b>{{ $fa($callStats['answered']) }}</b></div>
                        <div><span>بی‌پاسخ (ورودی)</span><b class="{{ $callStats['missed'] ? 'r' : '' }}">{{ $fa($callStats['missed']) }}</b></div>
                        <div><span>کل مکالمه</span><b>{{ $dur($callStats['talk']) }}</b></div>
                        <div><span>میانگین مکالمه</span><b>{{ $dur($callStats['avg_talk']) }}</b></div>
                        <div><span>میانگین انتظار</span><b>{{ $dur($callStats['avg_wait']) }}</b></div>
                    </div>
                    <div class="pf-filter">
                        <button type="button" class="pf-chipbtn on" data-cf="all">همه</button>
                        <button type="button" class="pf-chipbtn" data-cf="inbound">ورودی</button>
                        <button type="button" class="pf-chipbtn" data-cf="outbound">خروجی</button>
                        <button type="button" class="pf-chipbtn" data-cf="answered">پاسخ داده</button>
                        <button type="button" class="pf-chipbtn" data-cf="missed">بی‌پاسخ</button>
                    </div>
                    <table class="pf-tbl">
                        <thead><tr><th>زمان</th><th>نوع</th><th>نتیجه</th><th>اپراتور / صف</th><th>انتظار</th><th>مکالمه</th></tr></thead>
                        <tbody>
                        @foreach ($calls as $c)
                            @php
                                $ok = in_array($c->status, ['answered', 'transferred']) && $c->talk_seconds > 0;
                                $tone = $ok ? 'green' : ($c->status === 'voicemail' ? 'blue' : ($c->direction === 'inbound' ? 'red' : 'gray'));
                            @endphp
                            <tr data-c="{{ $c->direction }} {{ $ok ? 'answered' : 'missed' }}">
                                <td>
                                    <b>{{ $c->started_at ? jdate('j F Y', $c->started_at->timestamp) : '—' }}</b>
                                    <small>{{ $c->started_at ? jdate('l · H:i', $c->started_at->timestamp) : '' }}</small>
                                </td>
                                <td><i class="fa {{ $c->direction === 'inbound' ? 'fa-long-arrow-left' : 'fa-long-arrow-right' }} pf-dir {{ $c->direction }}"></i> {{ $c->direction === 'inbound' ? 'ورودی' : ($c->is_callback ? 'تماس با بیمار' : 'خروجی') }}</td>
                                <td><span class="pf-st" style="--c:{{ $dot[$tone] }}">{{ $c->short_call ? 'کوتاه (زیر ۵ ثانیه)' : $c->status_label }}</span>
                                    @if ($c->has_recording)<i class="fa fa-microphone muted" title="ضبط شده"></i>@endif
                                    @if ($c->survey_score)<small>نظرسنجی {{ $fa($c->survey_score) }} از ۵</small>@endif
                                </td>
                                <td>
                                    @if ($c->operator_name || $c->operator_ext)<b>{{ $c->operator_name ?: 'داخلی' }}</b>@if ($c->operator_ext) <span class="muted">{{ $fa($c->operator_ext) }}</span>@endif @endif
                                    <small>{{ $c->queue }}{{ $c->called_number && $c->direction === 'inbound' ? ' · خط ' . $fa($c->called_number) : '' }}</small>
                                </td>
                                <td class="num">{{ $dur($c->wait_seconds, true) }}</td>
                                <td class="num"><b>{{ $dur($c->talk_seconds, true) }}</b></td>
                            </tr>
                            @if ($c->summary)
                                <tr class="pf-sumrow" data-c="{{ $c->direction }} {{ $ok ? 'answered' : 'missed' }}"><td colspan="6">{{ $c->summary }}</td></tr>
                            @endif
                        @endforeach
                        </tbody>
                    </table>
                @else
                    <div class="pf-empty">هنوز تماسی از این شماره در مرکز تماس ثبت نشده است.</div>
                @endif
            </div>

            {{-- sms --}}
            <div class="pf-pane" id="pane-sms">
                <div class="pf-filter" style="justify-content:space-between;align-items:center">
                    <span class="muted">پیامک‌های استاندارد و پیامک‌های صف ارسال</span>
                    <button type="button" class="pf-b xs go" data-sms-open><i class="fa fa-plus"></i> پیامک جدید</button>
                </div>
                @if (count($sms))
                    <div class="pf-feed">
                        @foreach ($sms as $s)
                            <div>
                                <span class="pf-ic {{ $s['status'] === 'sent' ? 'g' : ($s['status'] === 'pending' ? 'a' : '') }}"><i class="fa {{ $s['status'] === 'pending' ? 'fa-clock-o' : ($s['status'] === 'sent' ? 'fa-check' : 'fa-ban') }}"></i></span>
                                <div class="pf-feed-m">
                                    <div class="pf-feed-h">
                                        <strong>{{ $s['title'] }}</strong>
                                        <span>{{ $jdt($s['at']) }}</span>
                                    </div>
                                    @if ($s['text'])<p>{{ $s['text'] }}</p>@endif
                                    <div class="pf-line muted">
                                        <span>{{ $s['status'] === 'sent' ? 'ارسال شد' : ($s['status'] === 'pending' ? 'در صف ارسال' : 'لغو شد') }}</span>
                                        @if ($s['by_name'])<span>{{ $s['by_name'] }}</span>@endif
                                        @if ($s['appointment'])<span>نوبت {{ $jd($s['appointment'], true) }}</span>@endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="pf-empty">هنوز پیامکی برای این بیمار ثبت نشده است.</div>
                @endif
            </div>

            {{-- notes --}}
            <div class="pf-pane" id="pane-notes">
                <form method="post" action="{{ route('admin.patient_file.note', $user->id) }}" class="pf-f pf-box-b" style="border-bottom:1px solid #f1f2f4">
                    @csrf
                    <textarea name="text" class="pf-in" placeholder="یادداشت درباره این بیمار…" required>{{ old('text') }}</textarea>
                    <div class="pf-foot">
                        <span class="pf-help">با نام شما و تاریخ امروز ثبت می‌شود.</span>
                        <button class="pf-b go" type="submit">ثبت یادداشت</button>
                    </div>
                </form>
                @if (count($notes))
                    <div class="pf-feed">
                        @foreach ($notes as $n)
                            <div>
                                <span class="pf-ic {{ $n['kind'] === 'note' ? 'v' : '' }}"><i class="fa {{ $n['kind'] === 'appointment' ? 'fa-calendar-o' : 'fa-sticky-note-o' }}"></i></span>
                                <div class="pf-feed-m">
                                    <div class="pf-feed-h">
                                        <strong>{{ $n['by_name'] ?: ($n['kind'] === 'legacy' ? 'یادداشت پرونده' : 'یادداشت') }}</strong>
                                        <span>{{ $n['at'] ? $jdt($n['at']) : '' }}</span>
                                    </div>
                                    <p>{{ $n['text'] }}</p>
                                    @if ($n['kind'] === 'appointment')<div class="pf-line muted"><span>توضیح نوبت {{ $jd($n['appointment'] ?? '', true) }}</span></div>@endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="pf-empty">هنوز یادداشتی ثبت نشده است.</div>
                @endif
            </div>

            {{-- edit --}}
            <div class="pf-pane" id="pane-profile">
                <form method="post" action="{{ route('admin.patient_file.profile', $user->id) }}" class="pf-f pf-box-b">
                    @csrf
                    <div class="pf-grid2">
                        <div><label>نام</label><input class="pf-in" name="first_name" value="{{ old('first_name', $profile['first_name']) }}" required></div>
                        <div><label>نام خانوادگی</label><input class="pf-in" name="last_name" value="{{ old('last_name', $profile['last_name']) }}" required></div>
                        <div><label>موبایل</label><input class="pf-in" value="{{ $user->mobile }}" dir="ltr" disabled><div class="pf-help">تغییر موبایل از بخش «حساب کاربری».</div></div>
                        <div><label>شماره دوم</label><input class="pf-in" name="second_mobile" dir="ltr" inputmode="numeric" value="{{ old('second_mobile', $profile['second_mobile']) }}" placeholder="09"></div>
                        <div><label>کد ملی</label><input class="pf-in" name="national_code" dir="ltr" inputmode="numeric" value="{{ old('national_code', $profile['national_code']) }}"></div>
                        <div><label>شماره پرونده</label><input class="pf-in" name="medical_record_number" value="{{ old('medical_record_number', $profile['medical_record_number']) }}"></div>
                        <div class="full"><label>آدرس (شهر / استان)</label><input class="pf-in" name="address" value="{{ old('address', $profile['address']) }}" placeholder="تهران / تهران"></div>
                    </div>
                    <div class="pf-foot"><span></span><button class="pf-b go" type="submit">ذخیره</button></div>
                </form>
            </div>
        </div>

        {{-- side --}}
        <div>
            <div class="pf-box">
                <div class="pf-box-h"><h4>نوبت‌ها</h4></div>
                <div class="pf-box-b">
                    <div class="pf-up">
                        <small>نوبت بعدی</small>
                        @if ($next)
                            <strong>{{ $jd($next['date']) }}</strong>
                            <span>ساعت {{ $fa($next['time']) }} · {{ $next['service'] ?: $next['part'] }}</span>
                        @else
                            <strong class="muted" style="font-weight:400">نوبت آینده‌ای ندارد</strong>
                        @endif
                    </div>
                    <div class="pf-up past">
                        <small>آخرین مراجعه</small>
                        @if ($last)
                            <strong>{{ $jd($last['date']) }}</strong>
                            <span>ساعت {{ $fa($last['time']) }} · {{ $last['service'] ?: $last['part'] }}</span>
                        @else
                            <strong class="muted" style="font-weight:400">—</strong>
                        @endif
                    </div>
                </div>
            </div>
            <div class="pf-box">
                <div class="pf-box-h"><h4>تماس‌ها</h4>@if ($callStats['total'])<a href="#tab-calls" class="muted" data-tab-go="calls" style="font-size:12px">همه تماس‌ها</a>@endif</div>
                <div class="pf-box-b">
                    @if ($callStats['last'])
                        @php $lc = $callStats['last']; @endphp
                        <div class="pf-up">
                            <small>آخرین تماس · {{ $ago($lc->started_at) }}</small>
                            <strong>{{ jdate('l j F · H:i', $lc->started_at->timestamp) }}</strong>
                            <span>{{ $lc->direction === 'inbound' ? 'ورودی' : 'خروجی' }} · {{ $lc->status_label }}{{ $lc->talk_seconds ? ' · ' . $dur($lc->talk_seconds) : '' }}{{ $lc->operator_name ? ' · ' . $lc->operator_name : '' }}</span>
                        </div>
                        <dl class="pf-dl">
                            <div><dt>تعداد تماس</dt><dd>{{ $fa($callStats['total']) }} بار</dd></div>
                            <div><dt>کل مکالمه</dt><dd>{{ $dur($callStats['talk']) }}</dd></div>
                            <div><dt>بی‌پاسخ</dt><dd>{{ $fa($callStats['missed']) }}</dd></div>
                            @if ($callStats['last_answered'] && $callStats['last_answered']->id !== $lc->id)<div><dt>آخرین مکالمه</dt><dd>{{ jdate('j F', $callStats['last_answered']->started_at->timestamp) }}</dd></div>@endif
                            <div><dt>اولین تماس</dt><dd>{{ jdate('j F Y', $callStats['first']->started_at->timestamp) }}</dd></div>
                        </dl>
                    @else
                        <span class="muted">تماسی ثبت نشده است.</span>
                    @endif
                </div>
            </div>
            <div class="pf-box">
                <div class="pf-box-h"><h4>مشخصات</h4><a href="#tab-profile" class="muted" data-tab-go="profile"><i class="fa fa-pencil"></i></a></div>
                <div class="pf-box-b" style="padding-top:6px;padding-bottom:6px">
                    <dl class="pf-dl">
                        <div><dt>موبایل</dt><dd class="ltr">{{ $fa($d['phone']) }}</dd></div>
                        <div><dt>شماره دوم</dt><dd class="ltr">{{ $secondMobile ? $fa($secondMobile) : '—' }}</dd></div>
                        <div><dt>کد ملی</dt><dd>{{ $d['national_code'] ? $fa($d['national_code']) : '—' }}</dd></div>
                        <div><dt>شماره پرونده</dt><dd>{{ $fa($d['file_no'] ?: '—') }}</dd></div>
                        <div><dt>شهر</dt><dd>{{ $d['city'] ?: '—' }}{{ $d['province'] && $d['province'] !== $d['city'] ? '، ' . $d['province'] : '' }}</dd></div>
                        @if ($d['address'] && $d['address'] !== trim(($d['city'] ?? '') . ' / ' . ($d['province'] ?? ''), ' /'))<div><dt>آدرس</dt><dd>{{ $d['address'] }}</dd></div>@endif
                        <div><dt>نوبت حضوری</dt><dd>{{ $fa($d['appointments_in_person']) }}</dd></div>
                        <div><dt>نوبت آنلاین</dt><dd>{{ $fa($d['appointments_online']) }}</dd></div>
                        @if (!empty($sum['identifier_code']))<div><dt>معرف</dt><dd>{{ $sum['identifier_code'] }}</dd></div>@endif
                    </dl>
                </div>
            </div>
            @if ($zibayar)
                <div class="pf-box">
                    <div class="pf-box-h"><h4>زیبایار</h4></div>
                    <div class="pf-box-b">
                        <strong style="display:block;color:#262b31">{{ $zibayar['agent_name'] ?: '—' }}</strong>
                        <span class="muted" style="font-size:12px">تماس‌های این بیمار اول به داخلی ایشان وصل می‌شود · نوبت {{ $jd($zibayar['date']) }}</span>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

{{-- sms dialog (uses the existing standard SMS of each appointment) --}}
<div class="pf-modal" id="pf-sms" aria-hidden="true">
    <div class="pf-modal-box">
        <div class="pf-box-h"><h4>ارسال پیامک · {{ $d['name'] ?: $d['phone'] }}</h4><button type="button" class="pf-x" data-sms-close>&times;</button></div>
        @if (count($d['appointments']))
            <form method="post" id="pf-sms-form" action="" class="pf-box-b pf-f">
                @csrf
                <label>نوبت</label>
                <select class="pf-in" id="pf-sms-appt">
                    @foreach ($apptOptions as $o)
                        <option value="{{ $o['id'] }}" data-time="{{ $o['time'] }}" {{ $o['id'] === $defaultAppt ? 'selected' : '' }}>{{ $o['label'] }}</option>
                    @endforeach
                </select>
                <div class="pf-help">تاریخ، بخش و پزشک همین نوبت در متن پیامک می‌نشیند.</div>

                <label style="margin-top:14px">متن</label>
                <div class="pf-tpls">
                    @foreach ($smsTemplates as $i => $t)
                        <label class="pf-tpl {{ $i === 0 ? 'on' : '' }}">
                            <input type="radio" name="template" value="{{ $t['key'] }}" {{ $i === 0 ? 'checked' : '' }}><b>{{ $t['title'] }}</b>
                            <p>{{ $t['text'] }}</p>
                        </label>
                    @endforeach
                </div>

                <div class="pf-grid2" style="margin-top:14px">
                    <div><label>ساعت حضور</label><input class="pf-in" dir="ltr" name="time_from" id="pf-sms-time" placeholder="10:00" required pattern="([01][0-9]|2[0-3]):[0-5][0-9]"></div>
                    <div>
                        <label>گیرنده</label>
                        <div class="pf-checks">
                            <label><input type="checkbox" name="send_sms_to_primary_mobile" value="1" checked> <span class="ltr">{{ $fa($d['phone']) }}</span></label>
                            @if ($secondMobile)<label><input type="checkbox" name="send_sms_to_second_mobile" value="1"> <span class="ltr">{{ $fa($secondMobile) }}</span></label>@endif
                        </div>
                    </div>
                </div>
                <div class="pf-foot">
                    <span></span>
                    <span style="display:flex;gap:8px"><button type="button" class="pf-b" data-sms-close>انصراف</button><button type="submit" class="pf-b go">ارسال</button></span>
                </div>
            </form>
        @else
            <div class="pf-box-b"><div class="pf-empty">پیامک‌های آماده به یک نوبت وابسته‌اند و این بیمار هنوز نوبتی ندارد.</div></div>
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
        a.addEventListener('click', function (e) { e.preventDefault(); var n = a.getAttribute('data-tab-go'); tab(n); var t = document.querySelector('#pane-' + n + ' textarea, #pane-' + n + ' input:not([disabled])'); if (t) t.focus(); });
    });
    var m = /^#tab-(appts|calls|sms|notes|profile)$/.exec(location.hash);
    if (m) tab(m[1]);

    // appointment filter
    document.querySelectorAll('.pf-chipbtn[data-cf]').forEach(function (b) {
        b.addEventListener('click', function () {
            var f = b.getAttribute('data-cf');
            document.querySelectorAll('.pf-chipbtn[data-cf]').forEach(function (x) { x.classList.toggle('on', x === b); });
            document.querySelectorAll('.pf-tbl tbody tr').forEach(function (r) {
                r.style.display = f === 'all' || (' ' + r.getAttribute('data-c') + ' ').indexOf(' ' + f + ' ') >= 0 ? '' : 'none';
            });
        });
    });
    document.querySelectorAll('.pf-chipbtn[data-f]').forEach(function (b) {
        b.addEventListener('click', function () {
            var f = b.getAttribute('data-f');
            document.querySelectorAll('.pf-chipbtn[data-f]').forEach(function (x) { x.classList.toggle('on', x === b); });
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
