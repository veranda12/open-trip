<?php

namespace App\Controllers;

use App\Libraries\Customers;
use App\Libraries\CustomerData;
use App\Libraries\GoogleAuth;
use App\Libraries\Points;
use App\Libraries\PrivateTrip;
use App\Libraries\Tickets;
use App\Libraries\Trips;

/**
 * Public pages rendered on the server (real URLs, indexable), in Indonesian at the root and English under /en.
 * public/js/app.js only adds the interactive parts: intro, booking widget, custom trip builder, forms, modals.
 */
class Pages extends BaseController
{
    protected $helpers = ['trip', 'url'];

    /** Texts from app/Language/<lang>/Site.php that public/js needs (sent as #i18n, placeholders {0} filled in JS). */
    private const JS_KEYS = ['dirLong', 'status', 'privateTrip', 'privH1', 'privLead', 'privDest', 'privDestHint', 'summary', 'paxLabel', 'startDate',
        'ticketLabel', 'byUs', 'estTicketHint', 'self', 'name', 'wa', 'note', 'notePh', 'sendRequest', 'minus', 'plus', 'estTotal', 'total',
        'landX', 'ticketX', 'ticketSelf', 'estTicketX', 'date', 'discount', 'payFullLine', 'destLabel', 'lengthLabel', 'daysN',
        'noBookableDep', 'promoOk', 'payTitle', 'paySaved', 'payBox', 'payOff', 'payUnavailable', 'payFailed', 'payPending', 'payDone', 'payWith', 'close', 'myBookings', 'waTodo', 'waitTitle', 'waitLead', 'waitQty',
        'waitBtn', 'waitDone', 'fDir', 'needNameWa', 'seatsShort', 'pickDest', 'connErr', 'serverError', 'partSaved', 'partWarn', 'reviewThanks', 'cancel',
        'privSort', 'privSortDefault', 'privSortRating', 'privSortLow', 'privSortHigh', 'privFilterRating', 'privRatingAll', 'privSelect', 'privSelected', 'privFrom', 'privPerPerson', 'privNoMatch', 'privCount', 'privSearchLabel', 'privSearchPh', 'privFilterCountry', 'privFilterPrice',
        'pointsOffLine', 'favAdd', 'favAdded', 'favRemove', 'travelerSaved', 'travelerDeleteAsk', 'travelerEdit', 'travelerAdd', 'delete',
        'loginToRequest', 'noAccount', 'toRegister', 'profileSaved', 'pwChanged', 'authPwShort', 'privDestMax', 'privDestOver', 'rmOut', 'rmIn', 'rmNote', 'daysLabel', 'cancelAsk', 'cancelYes', 'cancelled',
        // custom trip builder (rule texts come from public/js/customtrip.js keys)
        'customTrip', 'ctH1', 'ctLead', 'ctPickCountry', 'ctNoCountries', 'ctChooseFirst', 'ctRules', 'ctRuleDay', 'ctRuleRegion1', 'ctRuleRegion2', 'ctRuleRegionAlways1',
        'ctRuleAirport', 'ctRuleLead', 'ctRuleFar', 'ctRuleFarBlock', 'ctDayN', 'ctCity', 'ctCityPick', 'ctSpotsIn', 'ctNoSpots', 'ctMeter', 'ctLegLine', 'ctTravelDay',
        'ctAddDay', 'ctRemoveDay', 'ctFreeDay', 'ctHoursN', 'ctStay', 'ctSpotsCost', 'ctLegsCost', 'ctFixFirst', 'ctAirportTag', 'ctRegionOf', 'ctSpotPrice',
        'ctDaysRange', 'ctPaxRange', 'ctDateNeed', 'ctDateLead', 'badDate', 'ctDayNoCity', 'ctFirstAirport', 'ctLastAirport', 'ctNoLeg', 'ctLegBlocked',
        'ctTravelDaySpots', 'ctSpotWrongCity', 'ctSpotTwice', 'ctSpotsMax', 'ctHoursMax', 'ctTwoRegions', 'ctOneRegionShort', 'ctOneRegion',
        'ctNeedAirport', 'ctNoLegShort', 'ctTooFar', 'ctOtherRegion', 'ctTakenOn', 'ctFull', 'ctFullTravel', 'ctNoTime', 'ctEarliest', 'ctApprovalNote', 'ctOtherRegionMove', 'ctMovedRegion',
        // private trip of a package (rule texts come from public/js/privatetrip.js keys)
        'pvSurchargeLine', 'pvChecking', 'pvFree', 'pvCheckFirst', 'pvOff', 'pvPaxRange', 'pvDateNeed', 'pvDateLead', 'pvBlackout', 'pvFull', 'noSelfTicket'];

    private string $lang = 'id';
    private ?array $state = null;

    private function boot(): void
    {
        $this->lang = $this->request->getUri()->getSegment(1) === 'en' ? 'en' : 'id';
        site_lang($this->lang);
    }

    private function state(): array
    {
        return $this->state ??= (new Trips())->state(false, $this->lang);
    }

    /** Absolute URL of a page in a given language. */
    private function abs(string $path, ?string $lang = null): string
    {
        return ($lang ?? $this->lang) === 'en' ? base_url('en' . ($path === '' ? '' : '/' . $path)) : base_url($path);
    }

    /**
     * @param string $path  page path without language prefix, for canonical and hreflang ('' = home)
     * @param array  $vars  view variables; 'seo' may set noindex, image, type, jsonld, alt (other-language path)
     */
    private function render(string $view, string $page, string $title, string $desc, string $path, array $vars = [], int $status = 200): string
    {
        $s   = $this->state();
        $seo = ($vars['seo'] ?? []) + ['canonical' => $this->abs($path)];
        $alt = $seo['alt'] ?? $path;
        $seo['alternates'] = ['id' => $this->abs($this->lang === 'id' ? $path : $alt, 'id'), 'en' => $this->abs($this->lang === 'en' ? $path : $alt, 'en')];
        $this->response->setStatusCode($status);
        $js = [];
        foreach (self::JS_KEYS as $k) {
            $js[$k] = t($k);
        }
        $me = Customers::current();
        if ($me) {
            // pages carry the customer's own name and contact: never store them in a shared cache
            $this->response->setHeader('Cache-Control', 'no-store, private');
        }

        return view($view, ['seo' => $seo] + $vars + [
            'page'      => $page,
            'lang'      => $this->lang,
            'title'     => $title,
            'desc'      => $desc,
            'state'     => $s,
            'me'        => $me,
            'settings'  => $s['settings'],
            'published' => $s['packages'],
            'data'      => json_encode($s + ['me' => $me], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'i18n'      => json_encode($js + ['dates' => date_names()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    private function brand(): string
    {
        return $this->state()['settings']['brand'] ?: 'Jelajah Awan';
    }

    public function home()
    {
        $this->boot();

        return $this->render('pages/home', 'home', t('tHome', [$this->brand()]), t('dHome'), '', ['faqs' => array_slice((new Trips())->faqs($this->lang), 0, 5)]);
    }

    public function faq()
    {
        $this->boot();
        $faqs = (new Trips())->faqs($this->lang);
        $ld   = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(static fn ($f) => ['@type' => 'Question', 'name' => $f['question'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['answer']]], $faqs)];

        return $this->render('pages/faq', 'faq', t('tFaq', [$this->brand()]), t('dFaq'), 'faq', ['faqs' => $faqs, 'seo' => ['jsonld' => $ld]]);
    }

    public function trips()
    {
        $this->boot();
        $g = fn ($k) => trim((string) $this->request->getGet($k));
        $f = ['dir' => $g('dir'), 'country' => $g('country'), 'month' => $g('month'), 'dest' => $g('dest'), 'sort' => $g('sort') ?: 'date'];
        $s    = $this->state();
        $byId = array_column($s['destinations'], null, 'id');
        $list = array_values(array_filter($s['packages'], static fn ($p) => (! $f['dir'] || $p['direction'] === $f['dir'])
            && (! $f['country'] || str_contains(country_of($p, $byId), $f['country']))
            && (! $f['dest'] || in_array($f['dest'], $p['destIds'], true))
            && (! $f['month'] || array_filter(upcoming($p), static fn ($d) => str_starts_with($d['date'], $f['month'])))));
        if ($f['sort'] === 'price') {
            usort($list, static fn ($a, $b) => from_price($a) <=> from_price($b));
        } else {
            $list = sort_by_next($list);
        }
        $dname = $f['dest'] ? ($byId[$f['dest']]['name'] ?? '') : '';
        // Only the plain list and one-destination lists are worth indexing; other filter combinations point to them.
        $path = $f['dest'] && $dname && ! $f['dir'] && ! $f['country'] && ! $f['month'] && $f['sort'] === 'date' ? 'trip?dest=' . rawurlencode($f['dest']) : 'trip';

        return $this->render('pages/trips', 'trips', $dname ? t('tTripsTo', [$dname, $this->brand()]) : t('tTrips', [$this->brand()]),
            $dname ? t('dTripsTo', [$dname]) : t('dTrips'), $path, ['list' => $list, 'f' => $f, 'dname' => $dname, 'dest' => $dname ? $byId[$f['dest']] : null]);
    }

    public function destinations()
    {
        $this->boot();

        return $this->render('pages/dests', 'dests', t('tDests', [$this->brand()]), t('dDests'), 'destinasi',
            ['countries' => (new Trips())->countries($this->lang)]);
    }

    /** /open-trip/jepang (Indonesian slug) or /en/open-trip/japan (English slug). */
    public function country(string $slug)
    {
        $this->boot();
        $c = null;
        foreach ((new Trips())->countries($this->lang) as $x) {
            if ($x['slug'] === $slug) {
                $c = $x;
            }
        }
        if (! $c) {
            return $this->notFound();
        }
        $s     = $this->state();
        $dests = array_values(array_filter($s['destinations'], static fn ($d) => $d['countryId'] === $c['countryId']));
        $ids   = array_column($dests, 'id');
        $pkgs  = sort_by_next(array_values(array_filter($s['packages'], static fn ($p) => array_intersect($p['destIds'], $ids))));
        $min   = $pkgs ? min(array_map('from_price', $pkgs)) : 0;

        return $this->render('pages/country', 'country', t('tCountry', [$c['name'], $this->brand()]),
            $pkgs ? t('dCountry', [$c['name'], count($pkgs), rupiah($min)]) : t('countryNoPkg', [$c['name']]),
            'open-trip/' . $c['slug'], ['c' => $c, 'dests' => $dests, 'pkgs' => $pkgs, 'min' => $min,
                'seo' => ['alt' => 'open-trip/' . ($this->lang === 'en' ? $c['slugId'] : $c['slugEn'])]]);
    }

    public function trip(string $id)
    {
        $this->boot();
        $s = $this->state();
        $p = null;
        foreach ($s['packages'] as $x) {
            if ($x['id'] === $id) {
                $p = $x;
            }
        }
        $path = 'trip/' . rawurlencode($id);
        if (! $p) {
            return $this->render('pages/trip', 'trip', t('pkgNotFound') . ' · ' . $this->brand(), t('pkgNotFound'), $path, ['p' => null, 'seo' => ['noindex' => true]], 404);
        }
        $me      = Customers::current();
        $byId    = array_column($s['destinations'], null, 'id');
        $names   = implode(', ', dest_names($p, $byId));
        $url     = $this->abs($path);
        $img     = cover_src($p, $s['destinations']);
        $img     = preg_replace('#^img/trip/([\w-]+)\.webp$#', 'img/trip/$1-w.webp', $img) ?: 'img/hero-1600.jpg';
        $deps    = array_values(array_filter(upcoming($p), static fn ($d) => seats_left($d) > 0));
        $reviews = (new Trips())->reviews($p['id']);
        $jsonld  = [
            '@context' => 'https://schema.org', '@type' => 'TouristTrip', 'name' => $p['title'], 'url' => $url, 'inLanguage' => $this->lang,
            'description' => nights($p['days']) . ', ' . $p['origin'] . ' → ' . $names . '. ' . $p['lodging'] . ', ' . meals($p['mealsPerDay']) . '.',
            'image' => base_url($img), 'touristType' => 'Open trip',
            'itinerary' => ['@type' => 'ItemList', 'itemListElement' => array_map(static fn ($n, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'item' => ['@type' => 'Place', 'name' => $n]], dest_names($p, $byId), array_keys(dest_names($p, $byId)))],
            'offers' => array_map(static fn ($d) => ['@type' => 'Offer', 'price' => Trips::quoteOpen($p, $d, 1, 'owner')['total'], 'priceCurrency' => 'IDR',
                'availability' => 'https://schema.org/InStock', 'validThrough' => $d['date'], 'url' => $url], $deps),
        ];
        if ($reviews) {
            // Only real, owner-approved reviews from travellers of paid, finished trips.
            $jsonld['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => round(array_sum(array_column($reviews, 'rating')) / count($reviews), 1), 'reviewCount' => count($reviews)];
        }

        return $this->render('pages/trip', 'trip', t('tTrip', [$p['title'], $names, $this->brand()]),
            t('dTrip', [$p['title'], nights($p['days']), $p['origin'], $names, rupiah(from_price($p))]), $path,
            ['p' => $p, 'reviews' => $reviews, 'hasBar' => true, 'seo' => ['image' => $img, 'jsonld' => $jsonld, 'type' => 'product'],
                'pvMode' => $p['private']['enabled'] && $this->request->getGet('mode') === 'private',
                'fav' => $me && in_array($p['id'], (new CustomerData())->favoriteIds($me['id']), true), 'points' => $me ? (new Points())->balance($me['id']) : 0]);
    }

    /**
     * Private trip list: published packages whose owner offers them as a private trip (one group, own date). Filters are
     * a plain GET form (search, direction, country, length, price per person, rating, sort), so every result is a real URL.
     */
    public function privates()
    {
        $this->boot();
        $g    = fn ($k) => $this->request->getGet($k);
        $list = static fn ($v) => array_values(array_filter(array_map(static fn ($x) => trim((string) $x), is_array($v) ? $v : ($v === null || $v === '' ? [] : [$v])), 'strlen'));
        $f    = ['q' => mb_substr(trim((string) $g('q')), 0, 80), 'dir' => in_array($g('dir'), ['in', 'out'], true) ? $g('dir') : '', 'country' => $list($g('country')),
            'len' => array_intersect($list($g('len')), ['s', 'm', 'l']), 'price' => in_array($g('price'), ['1', '2', '3', '4'], true) ? $g('price') : '',
            'rating' => in_array($g('rating'), ['3', '4', '5'], true) ? (int) $g('rating') : 0, 'sort' => in_array($g('sort'), ['low', 'high', 'days', 'rating'], true) ? $g('sort') : ''];
        $s     = $this->state();
        $byId  = array_column($s['destinations'], null, 'id');
        $rates = (new Trips())->packageRatings();
        $all   = array_values(array_filter($s['packages'], static fn ($p) => $p['private']['enabled']));
        foreach ($all as &$p) {
            $p['pv'] = ['price' => PrivateTrip::fromPrice($p), 'strike' => $p['private']['strike'] > 0 ? $p['private']['strike'] + (int) $p['ticketPrice'] : 0,
                'country' => country_of($p, $byId), 'names' => dest_names($p, $byId), 'rating' => $rates[$p['id']] ?? null];
        }
        unset($p);
        $countries = array_values(array_filter(array_unique(array_merge([], ...array_map(static fn ($p) => array_map('trim', explode(',', $p['pv']['country'])), $all))), 'strlen'));
        sort($countries);
        $bands = ['1' => [0, 10_000_000], '2' => [10_000_000, 20_000_000], '3' => [20_000_000, 30_000_000], '4' => [30_000_000, PHP_INT_MAX]];
        $q     = mb_strtolower($f['q']);
        $shown = array_values(array_filter($all, static function ($p) use ($f, $q, $bands) {
            $len = $p['days'] <= 4 ? 's' : ($p['days'] <= 7 ? 'm' : 'l');
            $hay = mb_strtolower($p['title'] . ' ' . $p['pv']['country'] . ' ' . implode(' ', $p['pv']['names']) . ' ' . $p['origin']);

            return (! $f['dir'] || $p['direction'] === $f['dir'])
                && ($q === '' || str_contains($hay, $q))
                && (! $f['country'] || array_intersect($f['country'], array_map('trim', explode(',', $p['pv']['country']))))
                && (! $f['len'] || in_array($len, $f['len'], true))
                && (! $f['price'] || ($p['pv']['price'] >= $bands[$f['price']][0] && $p['pv']['price'] < $bands[$f['price']][1]))
                && (! $f['rating'] || ($p['pv']['rating'] && $p['pv']['rating'][0] >= $f['rating']));
        }));
        $by = ['low' => static fn ($a, $b) => $a['pv']['price'] <=> $b['pv']['price'], 'high' => static fn ($a, $b) => $b['pv']['price'] <=> $a['pv']['price'],
            'days' => static fn ($a, $b) => $a['days'] <=> $b['days'], 'rating' => static fn ($a, $b) => ($b['pv']['rating'][0] ?? 0) <=> ($a['pv']['rating'][0] ?? 0)];
        if ($f['sort']) {
            usort($shown, $by[$f['sort']]);
        }
        $filtered = $f['q'] !== '' || $f['dir'] || $f['country'] || $f['len'] || $f['price'] || $f['rating'] || $f['sort'];
        $names    = array_slice(array_values(array_unique(array_merge([], ...array_map(static fn ($p) => $p['pv']['names'], $all)))), 0, 3);

        return $this->render('pages/privates', 'privates', t('tPrivates', [$this->brand()]), t('dPrivates'), 'private-trip',
            ['list' => $shown, 'total' => count($all), 'f' => $f, 'countries' => $countries, 'suggest' => $names,
                'hero' => $this->state()['settings']['privateHero'] ?: 'img/private-hero.webp', 'seo' => $filtered ? ['noindex' => true] : []]);
    }

    /**
     * Custom trip builder (replaced the private trip page): one country, one city per day. The server renders the banner and
     * the country list; public/js/app.js (initCustom) builds the days with the rules of public/js/customtrip.js.
     */
    public function custom()
    {
        $this->boot();
        $want = trim((string) $this->request->getGet('country'));

        return $this->render('pages/custom', 'custom', t('tCustom', [$this->brand()]), t('dCustom'), 'custom-trip',
            ['dir' => $this->request->getGet('dir') === 'in' ? 'in' : 'out', 'want' => $want, 'hero' => $this->state()['settings']['privateHero'] ?: 'img/private-hero.webp']);
    }

    /** /private was the old private trip page: send visitors and search engines to the private trip list. */
    public function privateMoved()
    {
        $this->boot();
        $q = $this->request->getGet('dir') === 'in' ? '?dir=in' : '';

        return redirect()->to($this->abs('private-trip') . $q, 301);
    }

    public function check()
    {
        $this->boot();
        $code = strtoupper(trim((string) $this->request->getGet('code')));
        if ($code !== '') {
            return redirect()->to($this->abs('pesanan/' . rawurlencode($code)));
        }

        $me = Customers::current();

        return $this->render('pages/check', 'check', t('tCheck', [$this->brand()]), t('dCheck'), 'cek-pesanan',
            ['orders' => $me ? (new Customers())->bookings($me['id']) : []] + ($me ? ['seo' => ['noindex' => true]] : []));
    }

    public function booking(string $code)
    {
        $this->boot();
        if ($denied = $this->guardBooking(strtoupper($code))) {
            return $denied;
        }
        $me = Customers::current();
        $b  = (new Trips())->publicBooking($code, $me['id'] ?? null);

        return $this->render('pages/booking', 'booking', ($b ? t('tBooking', [$b['id'], $this->brand()]) : t('bookingNF') . ' · ' . $this->brand()), t('bookingNF'),
            'pesanan/' . rawurlencode(strtoupper($code)), ['b' => $b, 'saved' => $b && $b['mine'] ? (new CustomerData())->travelers($me['id'], false) : [], 'seo' => ['noindex' => true]], $b ? 200 : 404);
    }

    /**
     * Target of the button in the invoice email: the booking, once the right account is signed in (see guardBooking).
     */
    public function pay(string $code)
    {
        $this->boot();
        $code = strtoupper($code);

        $denied = $this->guardBooking($code);
        if ($denied) {
            return $denied;
        }
        if (! db_connect()->table('bookings')->where('id', $code)->countAllResults()) {
            return $this->booking($code); // the normal "booking not found" page
        }

        return redirect()->to(base_url(($this->lang === 'en' ? 'en/' : '') . 'pesanan/' . $code));
    }

    /**
     * A booking belongs to the account that made it. Signed out: sign in first, then back to the booking. Signed in with ANOTHER
     * account: a short refusal (403) with a button to sign in with another account; no details of the booking are shown. Returns null
     * when the caller may go on (owner, an old booking that has no account, or a code that does not exist: the normal not-found page).
     */
    private function guardBooking(string $code)
    {
        $row = db_connect()->table('bookings')->select('id, customer_id')->where('id', $code)->get()->getRowArray();
        if (! $row || $row['customer_id'] === null) {
            return null;
        }
        $this->response->setHeader('Cache-Control', 'no-store, private')->setHeader('Referrer-Policy', 'no-referrer');
        $to = ($this->lang === 'en' ? 'en/' : '') . 'pesanan/' . $code;
        $me = Customers::current();
        if (! $me) {
            return redirect()->to($this->abs('masuk') . '?next=' . rawurlencode($to));
        }
        if ((int) $row['customer_id'] === $me['id']) {
            return null;
        }
        $owner = (string) (db_connect()->table('customers')->select('email')->where('id', (int) $row['customer_id'])->get()->getRow()->email ?? '');
        [$u, $d] = array_pad(explode('@', $owner, 2), 2, '');
        $mask   = $u === '' ? '***' : mb_substr($u, 0, 1) . '***@' . $d;

        return $this->render('pages/wrongacc', 'wrongacc', t('wrongAccTitle') . ' · ' . $this->brand(), t('wrongAccTitle'), 'pesanan/' . rawurlencode($code),
            ['code' => $code, 'ownerMask' => $mask, 'myEmail' => $me['email'], 'next' => $to, 'seo' => ['noindex' => true]], 403);
    }

    /** Where to go after signing in: a path inside this site from ?next=, otherwise the account page. */
    private function next(): string
    {
        return Customers::safeNext((string) $this->request->getGet('next'), $this->lang);
    }

    private function auth(string $mode, string $heading, array $vars = [])
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        $path = ['login' => 'masuk', 'register' => 'daftar', 'forgot' => 'lupa-password', 'reset' => 'reset-password', 'verify' => 'verifikasi-email'][$mode];
        // why the user came back from /auth/google without being signed in (see Auth::back)
        $e = (string) $this->request->getGet('e');

        return $this->render('pages/auth', 'auth', $heading . ' · ' . $this->brand(), $heading, $path,
            $vars + ['mode' => $mode, 'next' => $this->next(), 'notice' => in_array($e, ['googleFail', 'googleEmail', 'googleOff'], true) ? t('auth' . ucfirst($e)) : '',
                'google' => GoogleAuth::enabled(), 'seo' => ['noindex' => true]]);
    }

    public function login()
    {
        $this->boot();

        return Customers::current() ? redirect()->to(base_url($this->next())) : $this->auth('login', t('loginH1'));
    }

    public function register()
    {
        $this->boot();

        return Customers::current() ? redirect()->to(base_url($this->next())) : $this->auth('register', t('registerH1'));
    }

    public function forgot()
    {
        $this->boot();

        return $this->auth('forgot', t('forgotH1'));
    }

    public function reset()
    {
        $this->boot();
        $token = (string) $this->request->getGet('t');
        // the token is in the URL: do not pass it on to other sites through the Referer header
        $this->response->setHeader('Referrer-Policy', 'no-referrer');

        return $this->auth('reset', t('resetH1'), ['token' => $token, 'valid' => (new Customers())->validResetToken($token)]);
    }

    /** Link from the verification email: verifies, signs in, and goes on to where the customer was heading. */
    public function verify()
    {
        $this->boot();
        // the token is in the URL: do not pass it on to other sites through the Referer header
        $this->response->setHeader('Referrer-Policy', 'no-referrer');
        if ((new Customers())->verifyEmail((string) $this->request->getGet('t'))) {
            return redirect()->to(base_url($this->next()));
        }

        return $this->auth('verify', t('verifyH1'));
    }

    /** Account area; $section is the part of the URL after /akun ('' = dashboard). */
    public function account(string $section = '')
    {
        $this->boot();
        $me   = Customers::current();
        $path = $section === '' ? 'akun' : 'akun/' . $section;
        if (! $me) {
            return redirect()->to($this->abs('masuk') . '?next=' . rawurlencode(($this->lang === 'en' ? 'en/' : '') . $path));
        }
        $this->response->setHeader('Cache-Control', 'no-store, private');
        $key    = ['' => 'dashboard', 'pesanan' => 'orders', 'tiket' => 'tickets', 'ulasan' => 'reviews', 'favorit' => 'favorites', 'poin' => 'points',
            'traveler' => 'travelers', 'profil' => 'profile'][$section];
        $points = new Points();
        $data   = ['balance' => $points->balance($me['id'])];
        $s      = $this->state();
        if (in_array($key, ['dashboard', 'orders'], true)) {
            $data['orders'] = (new Customers())->bookings($me['id']);
        }
        if (in_array($key, ['dashboard', 'tickets', 'reviews'], true)) {
            $data['paid'] = (new Tickets())->forCustomer($me['id']); // paid bookings with their travellers, review state, flights
        }
        if ($key === 'reviews') {
            $data['reviews'] = db_connect()->query('SELECT r.*, b.title FROM reviews r JOIN bookings b ON b.id = r.booking_id WHERE b.customer_id = ? ORDER BY r.created_at DESC', [$me['id']])->getResultArray();
        }
        if ($key === 'favorites') {
            $ids  = (new CustomerData())->favoriteIds($me['id']);
            $byId = array_column($s['packages'], null, 'id');
            $data['favs'] = array_values(array_filter(array_map(static fn ($id) => $byId[$id] ?? null, $ids)));
        }
        if ($key === 'points') {
            $data['history'] = $points->history($me['id']);
        }
        if ($key === 'travelers') {
            $data['travelers'] = (new CustomerData())->travelers($me['id']);
        }
        $title = t('acc_' . $key);

        return $this->render('pages/account', 'account', $title . ' · ' . $this->brand(), t('accountH1'), $path,
            ['section' => $key, 'sdata' => $data, 'seo' => ['noindex' => true]]);
    }

    /** The ticket PDF of traveller $n; only the account that owns a paid booking gets it. */
    public function ticketPdf(string $code, string $n)
    {
        $this->boot();
        $me = Customers::current();
        if (! $me) {
            return redirect()->to($this->abs('masuk') . '?next=' . rawurlencode(($this->lang === 'en' ? 'en/' : '') . 'akun/tiket'));
        }
        $pdf = (new Tickets())->pdf(strtoupper($code), (int) $n, $me['id'], $this->lang);
        if ($pdf === null) {
            return $this->notFound();
        }

        return $this->response->setHeader('Cache-Control', 'no-store, private')->setHeader('Content-Disposition', 'inline; filename="tiket-' . strtoupper($code) . '-' . (int) $n . '.pdf"')
            ->setContentType('application/pdf')->setBody($pdf);
    }

    /** Page behind the QR code of a ticket: says whether it is valid, with only the traveller's first name. */
    public function ticketCheck(string $token)
    {
        $this->boot();
        $parsed = Tickets::parse($token);
        $t      = $parsed ? (new Tickets())->check($parsed[0], $parsed[1]) : null;
        $this->response->setHeader('Cache-Control', 'no-store')->setHeader('Referrer-Policy', 'no-referrer');

        return $this->render('pages/ticket', 'ticket', t('ticketCheckH1') . ' · ' . $this->brand(), t('ticketCheckH1'), 'tiket/cek/' . rawurlencode($token),
            ['t' => $t, 'seo' => ['noindex' => true]], $t ? 200 : 404);
    }

    public function owner()
    {
        $this->boot();

        return $this->render('pages/plain', 'owner', 'Panel owner · ' . $this->brand(), 'Panel owner.', 'owner', ['seo' => ['noindex' => true]]);
    }

    public function notFound()
    {
        $this->boot();

        return $this->render('pages/plain', 'notfound', t('tNotFound', [$this->brand()]), t('notFound'), '', ['seo' => ['noindex' => true]], 404);
    }

    public function sitemap()
    {
        $t     = new Trips();
        $s     = $t->state(false);
        $paths = ['', 'trip', 'private-trip', 'destinasi', 'custom-trip', 'faq'];
        foreach ($s['packages'] as $p) {
            $paths[] = 'trip/' . rawurlencode($p['id']);
        }
        foreach ($s['destinations'] as $d) {
            $paths[] = 'trip?dest=' . rawurlencode($d['id']);
        }
        $urls = [];
        foreach ($paths as $p) {
            $urls[] = [$this->abs($p, 'id'), $this->abs($p, 'en')];
        }
        foreach ($t->countries('id') as $c) {
            $urls[] = [$this->abs('open-trip/' . $c['slugId'], 'id'), $this->abs('open-trip/' . $c['slugEn'], 'en')];
        }
        $x   = static fn ($u) => htmlspecialchars($u, ENT_XML1);
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">';
        foreach ($urls as [$id, $en]) {
            $alts = '<xhtml:link rel="alternate" hreflang="id" href="' . $x($id) . '"/><xhtml:link rel="alternate" hreflang="en" href="' . $x($en) . '"/>';
            $xml .= '<url><loc>' . $x($id) . '</loc>' . $alts . '</url><url><loc>' . $x($en) . '</loc>' . $alts . '</url>';
        }

        return $this->response->setContentType('application/xml')->setBody($xml . '</urlset>');
    }

    public function robots()
    {
        return $this->response->setContentType('text/plain')
            ->setBody("User-agent: *\nDisallow: /owner\nDisallow: /api/\nDisallow: /pesanan/\nDisallow: /en/pesanan/\nDisallow: /akun\nDisallow: /en/akun\n\nSitemap: " . base_url('sitemap.xml') . "\n");
    }
}
