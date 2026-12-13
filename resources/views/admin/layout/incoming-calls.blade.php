{{-- پاپ‌آپ تماس ورودی: رویدادها از مرکز تماس (وب‌هوک) → Pusher → این صفحه. بدون Pusher هر چند ثانیه polling. --}}
@if (config('incoming-calls.enabled'))
@php
    $icpPusher = config('incoming-calls.pusher');
    $icpConfig = [
        'activeUrl' => route('admin.incoming_calls.active'),
        'authUrl' => route('admin.incoming_calls.pusher_auth'),
        'createUrl' => route('admin.user.create'),
        'csrf' => csrf_token(),
        'pollMs' => config('incoming-calls.poll_seconds', 4) * 1000,
        'channel' => config('incoming-calls.channel'),
        'event' => config('incoming-calls.event'),
        'pusher' => \App\Support\PusherClient::configured() ? array_filter([
            'key' => $icpPusher['key'],
            'cluster' => $icpPusher['cluster'] ?: 'mt1',
            'host' => $icpPusher['host'] ?: null,
            'port' => $icpPusher['port'] ? (int) $icpPusher['port'] : null,
            'tls' => ($icpPusher['scheme'] ?: 'https') === 'https',
        ], function ($v) { return $v !== null; }) : null,
    ];
@endphp
<style>
.icp-stack{position:fixed;left:24px;bottom:24px;width:360px;max-width:calc(100vw - 48px);max-height:calc(100vh - 48px);overflow-y:auto;overscroll-behavior:contain;scrollbar-width:none;z-index:20000;display:flex;flex-direction:column;gap:10px;font-family:inherit;color:#0f172a;direction:rtl;text-align:right}
.icp-stack:empty{display:none}
.icp-stack::-webkit-scrollbar{display:none}
.icp-stack *{box-sizing:border-box}
.icp-head{position:sticky;top:0;z-index:1;display:flex;align-items:center;justify-content:space-between;background:#fff;border:1px solid #e6ebf3;border-radius:14px;padding:8px 14px 8px 8px;box-shadow:0 8px 20px -8px rgba(15,23,42,.18);font-size:13px;font-weight:700;color:#334155}
.icp-head-btn{font-family:inherit;border:0;background:#f1f5f9;color:#475569;border-radius:10px;padding:6px 12px;font-size:12px;font-weight:700;cursor:pointer}
.icp-head-btn:hover{background:#e2e8f0}
.icp-card{flex-shrink:0;background:#fff;border-radius:22px;border:1px solid #e6ebf3;box-shadow:0 24px 48px -12px rgba(15,23,42,.22),0 4px 12px rgba(15,23,42,.06);overflow:hidden;animation:icpIn .35s cubic-bezier(.2,.9,.3,1.2)}
.icp-top{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:14px 16px 0}
.icp-stage{display:flex;align-items:center;gap:7px;font-size:12px;font-weight:700;border-radius:999px;padding:5px 12px;white-space:nowrap}
.icp-dot{width:7px;height:7px;border-radius:50%;animation:icpBlink 1.2s infinite}
.icp-timers{display:flex;align-items:stretch;gap:12px}
.icp-timer{display:flex;flex-direction:column;align-items:flex-end;gap:2px}
.icp-timer-label{font-size:10.5px;color:#94a3b8;font-weight:600;white-space:nowrap}
.icp-timer-val{font-size:16px;line-height:1;font-weight:800;font-variant-numeric:tabular-nums}
.icp-sep{width:1px;background:#eef2f7}
.icp-caller{display:flex;align-items:center;gap:14px;margin:10px 8px 0;padding:10px 8px}
.icp-avatar-wrap{position:relative;width:54px;height:54px;flex-shrink:0}
.icp-ring{position:absolute;inset:0;border-radius:50%;animation:icpRing 1.8s infinite ease-out}
.icp-ring2{animation-delay:.9s}
.icp-ring-static{position:absolute;inset:-3px;border-radius:50%;border:2px solid}
.icp-avatar{position:relative;width:54px;height:54px;border-radius:50%;background:linear-gradient(135deg,#6366f1,#2563eb);color:#fff;display:flex;align-items:center;justify-content:center;font-size:21px;font-weight:800}
.icp-avatar.unknown{background:linear-gradient(135deg,#fbbf24,#f59e0b)}
.icp-info{flex:1;min-width:0;display:flex;flex-direction:column;gap:3px;padding-right:6px}
.icp-name{font-size:16px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.icp-phone{font-size:13px;color:#64748b;text-align:right;font-weight:500;direction:ltr}
.icp-nofile{font-size:12px;color:#d97706;font-weight:600}
.icp-file{display:grid;grid-template-columns:auto auto minmax(0,1fr);margin:2px 16px 4px;border:1px solid #eef2f7;border-radius:12px;overflow:hidden}
.icp-file-cell{display:flex;flex-direction:column;gap:2px;padding:8px 12px;border-left:1px solid #eef2f7;min-width:0}
.icp-file-cell.grow{border-left:0}
.icp-k{font-size:10.5px;color:#94a3b8;font-weight:600}
.icp-v{font-size:13px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.icp-v.blue{color:#2563eb}
.icp-counts{display:flex;gap:6px;margin:4px 16px 2px}
.icp-count{flex:1;display:flex;align-items:center;justify-content:space-between;gap:6px;background:#f8fafc;border-radius:10px;padding:6px 10px}
.icp-count span{font-size:11px;color:#64748b;font-weight:600}
.icp-count b{font-size:13px;font-weight:800}
.icp-progress{padding:6px 16px 0;display:flex;flex-direction:column;gap:10px}
.icp-steps{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:5px}
.icp-step{display:flex;flex-direction:column;gap:6px;min-width:0;font-size:11px}
.icp-step span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.icp-bar{height:4px;border-radius:99px;transition:background .3s}
.icp-where{display:flex;align-items:center;gap:8px;font-size:12px;font-weight:600;color:#475569;background:#f8fafc;border:1px solid #eef2f7;border-radius:12px;padding:8px 10px}
.icp-where svg{flex-shrink:0}
.icp-where-text{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.icp-actions{display:flex;gap:10px;padding:12px 16px 16px}
.icp-btn{font-family:inherit;height:46px;border-radius:14px;font-size:14px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px;white-space:nowrap;text-decoration:none!important}
.icp-btn.ghost{flex:1;border:1px solid #e2e8f0;background:#fff;color:#475569}
.icp-btn.ghost:hover{background:#f8fafc}
.icp-btn.primary{flex:1.6;border:0;background:#2563eb;color:#fff!important;box-shadow:0 6px 14px rgba(37,99,235,.28)}
.icp-btn.primary:hover{background:#1d4ed8}
@keyframes icpIn{from{opacity:0;transform:translateY(24px) scale(.96)}to{opacity:1;transform:none}}
@keyframes icpRing{0%{transform:scale(1);opacity:.55}100%{transform:scale(1.9);opacity:0}}
@keyframes icpBlink{0%,100%{opacity:1}50%{opacity:.3}}
</style>
<div id="icp-stack" class="icp-stack"></div>
@if ($icpConfig['pusher'])
<script src="{{ asset('admin/files/vendor/pusher/pusher-8.4.0.min.js') }}"></script>
@endif
<script>
(function () {
    var CFG = @json($icpConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    var STAGES = [
        { key: 'ivr', label: 'منوی صوتی', color: '#6366f1', bg: '#eef2ff', soft: '#c7d2fe' },
        { key: 'queue', label: 'صف انتظار', color: '#d97706', bg: '#fffbeb', soft: '#fde68a' },
        { key: 'talking', label: 'در حال مکالمه', color: '#16a34a', bg: '#ecfdf3', soft: '#bbf7d0' },
        { key: 'survey', label: 'نظرسنجی', color: '#2563eb', bg: '#eff4ff', soft: '#bfdbfe' }
    ];
    var DISMISS_KEY = 'icp-dismissed';
    var root = document.getElementById('icp-stack');
    var calls = {};          // id -> state from server
    var skew = 0;            // server clock - browser clock (ms)
    var live = false;        // Pusher connected → no polling

    function fa(v) { return String(v == null ? '' : v).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); }
    function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function clock(ms) { var s = Math.max(0, Math.floor(ms / 1000)); return fa(Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2)); }
    function now() { return Date.now() + skew; }

    function dismissed() { try { return JSON.parse(localStorage.getItem(DISMISS_KEY) || '{}'); } catch (e) { return {}; } }
    function dismiss(id) {
        var d = dismissed(), cut = Date.now() - 6 * 3600e3;
        Object.keys(d).forEach(function (k) { if (d[k] < cut) delete d[k]; });
        d[id] = Date.now();
        try { localStorage.setItem(DISMISS_KEY, JSON.stringify(d)); } catch (e) {}
    }

    function upsert(c) {
        if (!c || !c.id) return;
        if (c.stage === 'ended') delete calls[c.id]; else calls[c.id] = c;
    }

    function cardHtml(c) {
        var t = now();
        var idx = Math.max(0, STAGES.map(function (s) { return s.key; }).indexOf(c.stage));
        var s = STAGES[idx], waiting = idx < 2, p = c.patient;
        var wait = clock((c.connectedAt || t) - c.startedAt);
        var talk = c.connectedAt ? clock((c.talkEndedAt || t) - c.connectedAt) : '—';
        var talkColor = idx === 2 ? '#16a34a' : idx === 3 ? '#64748b' : '#cbd5e1';
        var where;
        if (idx === 0) where = 'منوی صوتی · ' + (c.ivrLabel || 'در حال انتخاب گزینه');
        else if (idx === 1) where = 'صف ' + (c.queueName || '') + (c.queuePosition ? ' · نفر ' + fa(c.queuePosition) + ' در صف' : '');
        else if (idx === 2) where = [c.agentName, c.extension && 'داخلی ' + fa(c.extension)].filter(Boolean).join(' · ') || 'متصل به اپراتور';
        else where = 'در حال ثبت امتیاز رضایت';

        var steps = STAGES.map(function (st, k) {
            var bar = k < idx ? s.soft : k === idx ? s.color : '#eef2f7';
            var col = k === idx ? s.color : k < idx ? '#64748b' : '#94a3b8';
            return '<div class="icp-step"><div class="icp-bar" style="background:' + bar + '"></div><span style="color:' + col + ';font-weight:' + (k === idx ? 800 : 600) + '">' + st.label + '</span></div>';
        }).join('');

        var ring = waiting
            ? '<span class="icp-ring" style="background:' + s.color + '"></span><span class="icp-ring icp-ring2" style="background:' + s.color + '"></span>'
            : '<span class="icp-ring-static" style="border-color:' + s.color + '"></span>';

        var openUrl = p ? p.url : CFG.createUrl + '?mobile=' + encodeURIComponent(c.phone || '');

        return '<div class="icp-card" data-id="' + esc(c.id) + '">' +
            '<div class="icp-top">' +
                '<div class="icp-stage" style="color:' + s.color + ';background:' + s.bg + '"><span class="icp-dot" style="background:' + s.color + '"></span>' + s.label + '</div>' +
                '<div class="icp-timers">' +
                    '<div class="icp-timer"><span class="icp-timer-label">مدت انتظار</span><span class="icp-timer-val" dir="ltr" style="color:' + (waiting ? '#d97706' : '#64748b') + '">' + wait + '</span></div>' +
                    '<div class="icp-sep"></div>' +
                    '<div class="icp-timer"><span class="icp-timer-label">مدت مکالمه</span><span class="icp-timer-val" dir="ltr" style="color:' + talkColor + '">' + talk + '</span></div>' +
                '</div>' +
            '</div>' +
            '<div class="icp-caller">' +
                '<div class="icp-avatar-wrap">' + ring + '<div class="icp-avatar' + (p ? '' : ' unknown') + '">' + (p ? esc(p.name.charAt(0)) : '؟') + '</div></div>' +
                '<div class="icp-info">' +
                    '<div class="icp-name">' + (p ? esc(p.name) : 'شماره ناشناس') + '</div>' +
                    '<div class="icp-phone">' + esc(fa(c.phone)) + '</div>' +
                    (p ? '' : '<div class="icp-nofile">پرونده‌ای برای این شماره ثبت نشده</div>') +
                '</div>' +
            '</div>' +
            (p ? '<div class="icp-file">' +
                '<div class="icp-file-cell"><span class="icp-k">شماره پرونده</span><span class="icp-v">' + esc(fa(p.fileNo)) + '</span></div>' +
                '<div class="icp-file-cell"><span class="icp-k">نوبت دریافتی</span><span class="icp-v">' + fa(p.appointmentsCount) + ' نوبت</span></div>' +
                '<div class="icp-file-cell grow"><span class="icp-k">نوبت بعدی</span><span class="icp-v blue">' + (p.nextAppointment ? esc(fa(p.nextAppointment)) : '—') + '</span></div>' +
            '</div>' : '') +
            '<div class="icp-counts">' +
                '<div class="icp-count"><span>تماس امروز</span><b>' + fa(c.callsToday || 1) + '</b></div>' +
                '<div class="icp-count"><span>کل تماس‌ها</span><b>' + fa(c.callsTotal || 1) + '</b></div>' +
            '</div>' +
            '<div class="icp-progress"><div class="icp-steps">' + steps + '</div>' +
                '<div class="icp-where"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="' + s.color + '" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg><span class="icp-where-text">' + esc(where) + '</span></div>' +
            '</div>' +
            '<div class="icp-actions">' +
                '<button type="button" class="icp-btn ghost" data-close="' + esc(c.id) + '"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>بستن</button>' +
                '<a class="icp-btn primary" target="_blank" rel="noopener" href="' + esc(openUrl) + '"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>' + (p ? 'مشاهده پرونده' : 'ایجاد پرونده') + '</a>' +
            '</div>' +
        '</div>';
    }

    var lastIds = '';
    function render() {
        var d = dismissed();
        var list = Object.keys(calls).map(function (k) { return calls[k]; })
            .filter(function (c) { return !d[c.id]; })
            .sort(function (a, b) { return a.startedAt - b.startedAt; });
        var ids = list.map(function (c) { return c.id; }).join(',');
        var head = list.length > 1 ? '<div class="icp-head"><span>' + fa(list.length) + ' تماس ورودی</span><button type="button" class="icp-head-btn" data-close-all="1">بستن همه</button></div>' : '';
        if (ids !== lastIds) {
            root.innerHTML = head + list.map(cardHtml).join('');   // new/removed card → full redraw (plays the pop-in once)
            lastIds = ids;
        } else {
            // Same cards: patch each card in place so the entry animation does not replay every second.
            list.forEach(function (c) {
                var el = root.querySelector('.icp-card[data-id="' + (window.CSS && CSS.escape ? CSS.escape(c.id) : c.id) + '"]');
                if (!el) return;
                var tmp = document.createElement('div');
                tmp.innerHTML = cardHtml(c);
                var fresh = tmp.firstChild;
                // Tick only the timer numbers; rebuild the card only when something else changed,
                // so buttons are not replaced under the mouse.
                var oldT = el.querySelectorAll('.icp-timer-val'), newT = fresh.querySelectorAll('.icp-timer-val');
                for (var i = 0; i < oldT.length && i < newT.length; i++) {
                    if (oldT[i].textContent !== newT[i].textContent) oldT[i].textContent = newT[i].textContent;
                    if (oldT[i].getAttribute('style') !== newT[i].getAttribute('style')) oldT[i].setAttribute('style', newT[i].getAttribute('style'));
                }
                if (el.innerHTML !== fresh.innerHTML) el.innerHTML = fresh.innerHTML;
            });
            var h = root.querySelector('.icp-head');
            if (h && list.length > 1) h.firstChild.textContent = fa(list.length) + ' تماس ورودی';
        }
    }

    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-close],[data-close-all]');
        if (!b) return;
        if (b.hasAttribute('data-close-all')) Object.keys(calls).forEach(dismiss);
        else dismiss(b.getAttribute('data-close'));
        render();
    });
    window.addEventListener('storage', function (e) { if (e.key === DISMISS_KEY) render(); });   // closed in another tab

    function load() {
        return fetch(CFG.activeUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (j) {
                if (!j) return;
                skew = j.now - Date.now();
                calls = {};
                (j.calls || []).forEach(upsert);
                render();
            })
            .catch(function () {});
    }

    function poll() {
        if (!live && !document.hidden) load();
        setTimeout(poll, CFG.pollMs);
    }

    if (CFG.pusher && window.Pusher) {
        var opts = {
            cluster: CFG.pusher.cluster,
            forceTLS: CFG.pusher.tls,
            channelAuthorization: { endpoint: CFG.authUrl, transport: 'ajax', headers: { 'X-CSRF-TOKEN': CFG.csrf } }
        };
        if (CFG.pusher.host) {
            opts.wsHost = CFG.pusher.host; opts.httpHost = CFG.pusher.host;
            if (CFG.pusher.port) { opts.wsPort = CFG.pusher.port; opts.wssPort = CFG.pusher.port; }
            opts.enabledTransports = ['ws', 'wss'];
        }
        var pusher = new Pusher(CFG.pusher.key, opts);
        pusher.connection.bind('state_change', function (st) {
            var was = live;
            live = st.current === 'connected';
            if (live && !was) load();    // resync after (re)connect
        });
        pusher.subscribe(CFG.channel).bind(CFG.event, function (c) { upsert(c); render(); });
    }

    load();
    setTimeout(poll, CFG.pollMs);
    setInterval(function () { if (Object.keys(calls).length) render(); }, 1000);
})();
</script>
@endif
