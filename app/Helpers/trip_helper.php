<?php

/**
 * View helpers for the public pages. They mirror the formatting functions in public/js/store.js and app.js
 * (rupiah, tanggal, cover, tripCard, ...) so server-rendered HTML is identical to what the JS draws.
 * Texts come from app/Language/{id,en}/Site.php; site_lang() holds the language of the current page.
 */

use App\Libraries\Trips;

function site_lang(?string $set = null): string
{
    static $lang = 'id';
    if ($set !== null) {
        $lang = $set === 'en' ? 'en' : 'id';
        $req = service('request');
        if (method_exists($req, 'setLocale')) { // not on a command-line request
            $req->setLocale($lang);
        }
    }

    return $lang;
}

/** Customer text from app/Language/<lang>/Site.php */
function t(string $key, array $args = [])
{
    return lang('Site.' . $key, $args);
}

/** Relative link for the current language: u('trip') is "trip" in Indonesian and "en/trip" in English. */
function u(string $path = ''): string
{
    if (site_lang() === 'en') {
        return $path === '' ? 'en' : 'en/' . $path;
    }

    return $path === '' ? './' : $path;
}

function e($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function rupiah($n): string
{
    return 'Rp ' . number_format((float) round((float) $n), 0, ',', '.');
}

/** Month and weekday names per language; the same lists go to the browser (store.js tanggal). */
function date_names(?string $lang = null): array
{
    return ($lang ?? site_lang()) === 'en'
        ? ['short' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
            'long' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
            'wd' => ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']]
        : ['short' => ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],
            'long' => ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'],
            'wd' => ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab']];
}

/** Indonesian output equals toLocaleDateString('id-ID', ...) used by the old site. */
function tanggal(string $iso, string $fmt = 'short'): string
{
    $n = date_names();
    $t = strtotime(substr($iso, 0, 10) . ' 00:00:00');
    $m = (int) date('n', $t) - 1;

    return match ($fmt) {
        'month' => $n['long'][$m] . ' ' . date('Y', $t),
        'full'  => $n['wd'][(int) date('w', $t)] . ', ' . date('j', $t) . ' ' . $n['long'][$m] . ' ' . date('Y', $t),
        default => date('j', $t) . ' ' . $n['short'][$m] . ' ' . date('Y', $t),
    };
}

/** Date and time, e.g. "17 Des 2026 14.30" / "17 Dec 2026 14:30". */
function tanggal_jam(string $dt): string
{
    return tanggal($dt) . ' ' . date(site_lang() === 'en' ? 'H:i' : 'H.i', strtotime($dt));
}

/** Departure to return day of a trip, e.g. "16 – 22 Mar 2027", "28 Mar – 3 Apr 2027", "29 Des 2026 – 4 Jan 2027". */
function date_range(string $iso, int $days): string
{
    $end = add_days($iso, max(0, $days - 1));
    if ($end === $iso) {
        return tanggal($iso);
    }
    [$a, $b] = [explode(' ', tanggal($iso)), explode(' ', tanggal($end))];
    if ($a[2] !== $b[2]) {
        return tanggal($iso) . ' – ' . tanggal($end);
    }

    return ($a[1] === $b[1] ? $a[0] : $a[0] . ' ' . $a[1]) . ' – ' . tanggal($end);
}

function add_days(string $iso, int $n): string
{
    return date('Y-m-d', strtotime($iso . ' 00:00:00 ' . ($n >= 0 ? '+' : '') . $n . ' days'));
}

function nights(int $d): string
{
    return t('nights', [$d, max(0, $d - 1)]);
}

function meals(int $n): string
{
    return $n > 0 ? t('meals', [$n]) : t('noMeals');
}

function dir_short(string $d): string
{
    return t('dirShort')[$d];
}

function dir_long(string $d): string
{
    return t('dirLong')[$d];
}

function upcoming(array $pkg): array
{
    $today = Trips::today();
    $deps  = array_values(array_filter($pkg['departures'], static fn ($d) => $d['date'] >= $today));
    usort($deps, static fn ($a, $b) => strcmp($a['date'], $b['date']));

    return $deps;
}

function seats_left(array $dep): int
{
    return max(0, $dep['seats'] - $dep['booked']);
}

function from_price(array $pkg): int
{
    $deps = upcoming($pkg);
    $t    = $deps ? min(array_map(static fn ($d) => Trips::depTicket($pkg, $d), $deps)) : $pkg['ticketPrice'];

    return $pkg['landPrice'] + $t;
}

function next_date(array $pkg): string
{
    return upcoming($pkg)[0]['date'] ?? '9';
}

/** Path of the photo an item shows (also used for og:image). */
function cover_src(array $item, array $dests): string
{
    $src = $item['image'] ?? '';
    if ($src === '' && isset($item['destIds'])) {
        foreach ($dests as $d) {
            if (in_array($d['id'], $item['destIds'], true) && $d['image']) {
                return $d['image'];
            }
        }
    }

    return $src;
}

function cover(array $item, array $dests, ?string $label = null, bool $wide = false): string
{
    $alt = e($label ?: ($item['title'] ?? $item['name'] ?? ''));
    $src = cover_src($item, $dests);
    if ($src !== '') {
        if (preg_match('#^img/trip/([\w-]+)\.webp$#', $src, $m)) {
            return '<img src="' . ($wide ? "img/trip/{$m[1]}-w.webp" : $src) . "\" srcset=\"img/trip/{$m[1]}.webp 800w, img/trip/{$m[1]}-w.webp 1600w\" sizes=\""
                . ($wide ? '100vw' : '(max-width: 600px) 92vw, 420px') . "\" alt=\"{$alt}\" loading=\"" . ($wide ? 'eager' : 'lazy') . '" decoding="async">';
        }

        return '<img src="' . e($src) . "\" alt=\"{$alt}\" loading=\"lazy\" decoding=\"async\">";
    }
    // No photo at all: app.js swaps this for the SVG poster from posters.js.
    $art = ($item['art'] ?? '') === 'photo' ? 'karst' : ($item['art'] ?? '');

    return '<svg data-poster="' . e($art) . "\" data-alt=\"{$alt}\"></svg>";
}

function dest_names(array $pkg, array $byId): array
{
    return array_values(array_filter(array_map(static fn ($id) => $byId[$id]['name'] ?? null, $pkg['destIds'])));
}

function country_of(array $pkg, array $byId): string
{
    return implode(', ', array_values(array_unique(array_filter(array_map(static fn ($id) => $byId[$id]['country'] ?? null, $pkg['destIds'])))));
}

function trip_card(array $p, array $dests): string
{
    $byId = array_column($dests, null, 'id');
    $next = upcoming($p)[0] ?? null;
    $left = $next ? seats_left($next) : 0;
    $meta = $next ? '<span>' . date_range($next['date'], $p['days']) . '</span><span class="' . ($left <= 5 ? 'seats-low' : '') . '">' . t('seatsLeft', [$left]) . '</span>' : '<span>' . t('tbd') . '</span>';

    return '<a class="card" href="' . u('trip/' . e($p['id'])) . '">
    <div class="cover">' . cover($p, $dests) . '<div class="badges"><span class="badge">' . t('openTrip') . '</span><span class="badge badge-sky">' . dir_short($p['direction']) . '</span></div></div>
    <div class="card-body">
      <h3 class="card-title">' . e($p['title']) . '</h3>
      <div class="route">' . e($p['origin']) . ' → ' . e(implode(' · ', dest_names($p, $byId))) . '</div>
      <div class="meta"><span>' . nights($p['days']) . '</span>' . $meta . '</div>
      <div class="price"><span><small>' . t('fromPerPerson') . '</small><strong>' . rupiah(from_price($p)) . '</strong></span><small>' . t('inclTicket') . '</small></div>
    </div></a>';
}

/**
 * One long card of the private trip list (app/Views/pages/privates.php): photo, place, name, length and rating,
 * the group rules as chips, and the price per person with a button to the package's private form.
 * $p carries 'pv' from Pages::privates (price, strike, country, names, rating).
 */
function private_card(array $p, array $dests): string
{
    $c    = $p['private'];
    $href = u('trip/' . rawurlencode($p['id'])) . '?mode=private#book';
    $rate = $p['pv']['rating'] ? '<span class="pd-rate">★ ' . number_format($p['pv']['rating'][0], 1, site_lang() === 'en' ? '.' : ',', '') . ' <small>(' . $p['pv']['rating'][1] . ')</small></span>' : '';
    $pin  = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>';
    $clk  = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>';
    $cal  = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>';
    $from = \App\Libraries\PrivateTrip::addDays(Trips::today(), $c['leadDays']);
    $chips = '<span>' . t('pvChipFrom', [tanggal($from)]) . '</span><span>' . t('pvChipPax', [$c['minPax'], $c['maxPax']]) . '</span>'
        . ($c['surcharge'] ? '<span>' . t('pvChipExtra', [rupiah($c['surcharge'])]) . '</span>' : '');

    return '<article class="pd pd-lg">
      <a class="pd-img" href="' . $href . '" tabindex="-1" aria-hidden="true">' . cover($p, $dests) . ($p['pv']['strike'] ? '<span class="pd-promo">' . t('pvPromo') . '</span>' : '') . '</a>
      <div class="pd-body">
        <div class="pd-loc">' . $pin . ' ' . e($p['pv']['country']) . ($p['pv']['names'] ? ' · ' . e(implode(', ', $p['pv']['names'])) : '') . '</div>
        <h3><a href="' . $href . '">' . e($p['title']) . '</a></h3>
        <div class="pd-meta"><span>' . $clk . ' ' . nights($p['days']) . '</span><span class="badge">' . t('pvBadge') . '</span>' . $rate . '</div>
        <div class="pd-chips">' . $cal . $chips . '</div>
      </div>
      <div class="pd-side"><small>' . t('pvFromLabel') . '</small>' . ($p['pv']['strike'] ? '<s class="pd-strike">' . rupiah($p['pv']['strike']) . '</s>' : '')
        . '<strong>' . rupiah($p['pv']['price']) . '</strong><small>' . t('pvPerPerson') . '</small><a class="btn btn-line btn-sm" href="' . $href . '">' . t('pvMore') . ' <span aria-hidden="true">↗</span></a></div>
    </article>';
}

function dest_tile(array $d, array $published, array $dests): string
{
    $n = count(array_filter($published, static fn ($p) => in_array($d['id'], $p['destIds'], true)));

    return '<a class="dest" href="' . u('trip?dest=' . e($d['id'])) . '"><div class="cover">' . cover($d, $dests, $d['name']) . '</div><div class="txt"><strong>' . e($d['name']) . '</strong><span>' . e($d['country']) . ' · ' . t('nTrips', [$n]) . '</span></div></a>';
}

function month_options(array $published, string $selected = ''): string
{
    $set = [];
    foreach ($published as $p) {
        foreach (upcoming($p) as $d) {
            $set[substr($d['date'], 0, 7)] = true;
        }
    }
    $months = array_keys($set);
    sort($months);

    return implode('', array_map(static fn ($m) => "<option value=\"{$m}\" " . ($m === $selected ? 'selected' : '') . '>' . tanggal($m . '-01', 'month') . '</option>', $months));
}

function sort_by_next(array $pkgs): array
{
    usort($pkgs, static fn ($a, $b) => strcmp(next_date($a), next_date($b)));

    return $pkgs;
}

function stars(int $n): string
{
    return '<span class="stars" role="img" aria-label="' . e(t('stars', [$n])) . '">' . str_repeat('★', $n) . '<span>' . str_repeat('★', 5 - $n) . '</span></span>';
}

/**
 * The customer's bookings in three groups (unpaid, paid, cancelled/expired) as one list per group, used by the
 * "Cek pesanan" and account pages. Each row says what is due next and links to the booking page.
 */
function order_groups(array $orders): string
{
    $groups = ['ordersUnpaid' => ['menunggu_pembayaran', 'permintaan'], 'ordersPaid' => ['lunas'], 'ordersClosed' => ['dibatalkan', 'kedaluwarsa']];
    $h      = '';
    foreach ($groups as $title => $statuses) {
        $rows = array_values(array_filter($orders, static fn ($o) => in_array($o['status'], $statuses, true)));
        if (! $rows) {
            continue;
        }
        $h .= '<section class="block order-group"><h2>' . t($title) . ' <span class="muted">(' . count($rows) . ')</span></h2><ul class="orders-list">';
        foreach ($rows as $o) {
            $url  = u('pesanan/' . rawurlencode($o['id']));
            $name = $o['kind'] === 'private' ? ((string) $o['title'] !== '' ? $o['title'] : t('bPrivate')) : $o['title'];
            $meta = [e($o['id']), $o['date'] ? tanggal($o['date']) : t('dateTbd'), t($o['kind'] === 'open' ? 'ticketsN' : 'paxN', [$o['people']])];
            [$due, $cls] = match ($o['status']) {
                'menunggu_pembayaran' => [t('dueFull', [rupiah($o['total'])]) . ($o['expiresAt'] ? ' · ' . t('payBefore', [tanggal_jam($o['expiresAt'])]) : ''), 'due'],
                'permintaan'          => [t('awaitConfirm'), 'muted'],
                'lunas'               => [t('paidFull'), 'ok'],
                default               => ['', 'muted'],
            };
            $btn = $o['status'] === 'menunggu_pembayaran' ? '<a class="btn btn-sun btn-sm" href="' . $url . '">' . t('btnPay') . '</a>' : '<a class="btn btn-line btn-sm" href="' . $url . '">' . t('btnView') . '</a>';
            $h .= '<li class="order-row"><div><a class="order-title" href="' . $url . '">' . e($name) . '</a><div class="muted order-meta">' . implode(' · ', $meta) . '</div>'
                . ($due !== '' ? '<div class="order-due ' . $cls . '">' . $due . '</div>' : '') . '</div>'
                . '<div class="order-side"><span class="badge' . ($cls === 'ok' ? ' badge-sea' : '') . '">' . e(t('status')[$o['status']] ?? $o['status']) . '</span><strong class="order-total">' . rupiah($o['total']) . '</strong>' . $btn . '</div></li>';
        }
        $h .= '</ul></section>';
    }

    return $h;
}

/** Midtrans payment_type as customers know it. */
function pay_method(string $type): string
{
    return ['bank_transfer' => 'Transfer bank (VA)', 'echannel' => 'Mandiri Bill', 'permata' => 'Permata VA', 'qris' => 'QRIS', 'gopay' => 'GoPay',
        'shopeepay' => 'ShopeePay', 'credit_card' => 'Kartu kredit/debit', 'cstore' => 'Indomaret/Alfamart', 'akulaku' => 'Akulaku', 'kredivo' => 'Kredivo'][$type] ?? $type;
}

/** Link to the sign-in (or sign-up) page that comes back to the current page afterwards. */
function login_url(string $hash = '', string $page = 'masuk'): string
{
    return u($page) . '?next=' . rawurlencode(uri_string() . $hash);
}

/** Clock time of a "Y-m-d H:i" value: "22.40" (id) / "22:40" (en). */
function jam(string $dt): string
{
    return date(site_lang() === 'en' ? 'H:i' : 'H.i', strtotime($dt));
}

/** "CGK 22.40 → NRT 07.55 (+1)": local airport times, +N when landing on a later day. */
function flight_route(array $f): string
{
    $days = $f['arr'] ? (int) round((strtotime(substr($f['arr'], 0, 10)) - strtotime(substr($f['dep'], 0, 10))) / 86400) : 0;

    return e($f['from']) . ' ' . jam($f['dep']) . ' → ' . e($f['to']) . ($f['arr'] ? ' ' . jam($f['arr']) : '') . ($days > 0 ? " (+{$days})" : '');
}

/** Group flights (outbound/return) of a booking with schedule and live status from Flights. */
function flight_cards(array $flights): string
{
    $h = '';
    foreach (['go', 'back'] as $leg) {
        $f = $flights[$leg] ?? null;
        if (! $f) {
            continue;
        }
        $h .= '<div class="flight"><strong>' . t('flightLeg')[$leg] . ' · ' . e($f['no']) . ' · ' . tanggal($f['date'], 'full') . '</strong>';
        if (! $f['dep']) {
            $h .= '<span class="muted">' . t('flightTbd') . '</span></div>';

            continue;
        }
        $h .= '<span>' . flight_route($f) . '</span>';
        if ($f['delay'] > 0 && $f['status'] !== 'cancelled') {
            $h .= '<span class="warn">' . t('flightDelay', [$f['delay'], jam($f['estDep'])]) . '</span>';
        } elseif ($f['status'] !== '') {
            $h .= '<span class="' . ($f['status'] === 'cancelled' ? 'warn' : 'muted') . '">' . t('flightSt')[$f['status']] . '</span>';
        }
        $extra = array_filter([$f['terminal'] !== '' ? t('flightTerm', [e($f['terminal'])]) : '', $f['gate'] !== '' ? t('flightGate', [e($f['gate'])]) : '',
            $f['checkedAt'] && $f['status'] !== '' ? t('flightChecked', [tanggal_jam($f['checkedAt'])]) : '']);
        $h .= ($extra ? '<small class="muted">' . implode(' · ', $extra) . '</small>' : '') . '</div>';
    }

    return $h;
}

/**
 * Price breakdown of the booking widget. public/js/app.js (openBreakdown) builds the same markup when
 * the customer changes date, tickets, ticket mode or promo code.
 */
function open_breakdown(array $q, string $date, int $discount, ?string $code, int $points = 0): string
{
    $payable = $q['total'] - $discount - $points;
    $h = '
      <div><span>' . t('landX', [rupiah($q['landUnit']), $q['qty']]) . '</span><span>' . rupiah($q['land']) . '</span></div>
      <div><span>' . ($q['ticketMode'] === 'self' ? t('ticketSelf') : t('ticketX', [rupiah($q['ticket']), $q['qty']])) . '</span><span>' . rupiah($q['tickets']) . '</span></div>';
    if ($discount) {
        $h .= '
      <div><span>' . t('discount', [e($code)]) . '</span><span>− ' . rupiah($discount) . '</span></div>';
    }
    if ($points) {
        $h .= '
      <div><span>' . t('pointsOffLine') . '</span><span>− ' . rupiah($points) . '</span></div>';
    }
    $h .= '
      <div class="muted"><span>' . t('date') . '</span><span>' . tanggal($date) . '</span></div>
      <div class="total"><span>' . t('total') . '</span><span>' . rupiah($payable) . '</span></div>
      <div><span>' . t('payFullLine') . '</span><span>' . rupiah($payable) . '</span></div>';

    return $h;
}

/** Estimate of a private trip (same markup as privateBreakdown() in public/js/app.js). The owner sends the final price. */
function private_breakdown(array $q, string $date = ''): string
{
    $h = '
      <div><span>' . t('landX', [rupiah($q['landUnit']), $q['pax']]) . '</span><span>' . rupiah($q['land']) . '</span></div>
      <div><span>' . ($q['ticketMode'] === 'self' ? t('ticketSelf') : t('ticketX', [rupiah($q['ticket']), $q['pax']])) . '</span><span>' . rupiah($q['tickets']) . '</span></div>';
    if ($q['surcharge']) {
        $h .= '
      <div><span>' . t('pvSurchargeLine') . '</span><span>' . rupiah($q['surcharge']) . '</span></div>';
    }
    if ($date !== '') {
        $h .= '
      <div class="muted"><span>' . t('date') . '</span><span>' . date_range($date, (int) $q['days']) . '</span></div>';
    }

    return $h . '
      <div class="total"><span>' . t('estTotal') . '</span><span>' . rupiah($q['total']) . '</span></div>';
}

/** Round profile picture of a customer: the uploaded photo, else the first letter of the name. */
function account_avatar(array $me, string $cls = 'ac-av'): string
{
    if ($me['photo'] !== '') {
        return '<img class="' . $cls . '" src="' . e($me['photo']) . '" alt="" width="52" height="52">';
    }

    return '<span class="' . $cls . '" aria-hidden="true">' . e(mb_strtoupper(mb_substr($me['name'], 0, 1)) ?: '?') . '</span>';
}

/**
 * Trips to suggest above the footer: bookable ones (an upcoming departure with seats left), not the trip being viewed.
 * Trips that share a destination with it come first, then the same direction, then the soonest departure.
 */
function recommend_trips(array $pkgs, ?array $current, int $n = 3): array
{
    $pool = array_values(array_filter($pkgs, static fn ($p) => (! $current || $p['id'] !== $current['id'])
        && array_filter(upcoming($p), static fn ($d) => seats_left($d) > 0)));
    $score = static fn ($p) => $current ? (array_intersect($p['destIds'], $current['destIds']) ? 2 : 0) + ($p['direction'] === $current['direction'] ? 1 : 0) : 0;
    usort($pool, static fn ($a, $b) => $score($b) <=> $score($a) ?: strcmp(next_date($a), next_date($b)));

    return array_slice($pool, 0, $n);
}
