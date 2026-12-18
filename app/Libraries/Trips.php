<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * All reads and writes of trip data. Shapes match what public/js/store.js and owner.js expect.
 * Prices, discounts and seat counts are always recomputed here; numbers sent by the browser are never trusted.
 *
 * Language: the owner edits Indonesian texts plus optional English ones (*En fields). Public reads with
 * $lang = 'en' return the English text where filled in, otherwise the Indonesian one.
 */
class Trips
{
    public const STATUS   = ['menunggu_pembayaran', 'lunas', 'dibatalkan', 'kedaluwarsa', 'permintaan'];
    public const PRIVATE_MAX_DAYS = 30;
    private const INACTIVE = ['dibatalkan', 'kedaluwarsa']; // seats are given back
    public const CANCELLABLE = ['menunggu_pembayaran', 'permintaan']; // the customer may cancel these (nothing paid)
    private const ID_RE    = '/^[A-Za-z0-9-]{1,40}$/';

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    // ---------- reads ----------

    public function state(bool $owner, string $lang = 'id'): array
    {
        $this->expireStale();
        $dests = $this->destinations();
        $pkgs  = $this->packages($owner ? null : true);
        if (! $owner) {
            return [
                // the owner's notification channel and numbers are not for visitors
                'settings'     => array_diff_key($this->settings(), array_flip(['notifyChannel', 'notifyChat', 'notifyEmail'])),
                'destinations' => array_map(fn ($d) => $this->localDest($d, $lang), $dests),
                'packages'     => array_map(fn ($p) => $this->localPkg($p, $lang), $pkgs),
                'custom'       => array_map(fn ($c) => $this->localCustom($c, $lang), $this->customCountries(true)),
                'bookings'     => [],
            ];
        }

        $parts = [];
        foreach ($this->db->table('participants')->orderBy('position')->get()->getResultArray() as $r) {
            $parts[$r['booking_id']][] = $this->participantOut($r, false);
        }

        return [
            'settings'     => $this->settings(),
            'destinations' => $dests,
            'packages'     => $pkgs,
            'custom'       => $this->customCountries(),
            'bookings'     => array_map(fn ($r) => $this->bookingOut($r) + ['participants' => $parts[$r['id']] ?? []],
                $this->db->table('bookings')->orderBy('created_at', 'DESC')->get()->getResultArray()),
            'promos'       => $this->promos(),
            'faqs'         => $this->faqs(),
            'waitlist'     => array_map(static fn ($r) => ['id' => (int) $r['id'], 'packageId' => $r['package_id'], 'departureId' => $r['departure_id'],
                'title' => $r['title'], 'date' => $r['date'], 'qty' => (int) $r['qty'], 'name' => $r['name'], 'wa' => $r['wa'], 'status' => $r['status'],
                'lang' => $r['lang'], 'createdAt' => $r['created_at']], $this->db->table('waitlist')->orderBy('created_at', 'DESC')->get()->getResultArray()),
            'reviews'      => array_map([$this, 'reviewOut'], $this->db->table('reviews')->orderBy('created_at', 'DESC')->get()->getResultArray()),
        ];
    }

    public function settings(): array
    {
        $s = ['brand' => 'Jelajah Awan', 'whatsapp' => '', 'email' => '', 'phone' => '', 'instagram' => '', 'tiktok' => '', 'facebook' => '', 'youtube' => '',
            'privateMinPax' => 2, 'privateDestPerDay' => 0, 'privateHero' => '', 'notifyChannel' => 'off', 'notifyChat' => '', 'notifyEmail' => '', 'sample' => false,
            'payExpiryHours' => 24];
        foreach ($this->db->table('settings')->get()->getResultArray() as $r) {
            $s[$r['k']] = $r['v'];
        }
        $s['privateMinPax']  = max(1, (int) $s['privateMinPax']);
        $s['privateDestPerDay'] = max(0, (int) $s['privateDestPerDay']); // 0 = no limit
        $s['sample']         = (bool) $s['sample'];
        $s['payExpiryHours'] = max(1, (int) $s['payExpiryHours']);

        return $s;
    }

    /** Raw destinations with both languages (owner shape). */
    public function destinations(): array
    {
        $rows = $this->db->table('destinations')->orderBy('position')->get()->getResultArray();
        // rating of a destination = approved reviews of the packages that visit it
        $rate = [];
        foreach ($this->db->query('SELECT pd.destination_id id, AVG(r.rating) avg, COUNT(*) n FROM reviews r JOIN package_destinations pd ON pd.package_id = r.package_id
            WHERE r.approved = 1 GROUP BY pd.destination_id')->getResultArray() as $x) {
            $rate[$x['id']] = [round((float) $x['avg'], 1), (int) $x['n']];
        }

        return array_map(static fn ($r) => [
            'rating' => $rate[$r['id']][0] ?? null, 'ratingN' => $rate[$r['id']][1] ?? 0, 'privateStrike' => (int) ($r['private_price_strike'] ?? 0),
            'id' => $r['id'], 'name' => $r['name'], 'nameEn' => $r['name_en'], 'country' => $r['country'], 'countryEn' => $r['country_en'],
            'lat' => $r['lat'] === null ? null : (float) $r['lat'], 'lon' => $r['lon'] === null ? null : (float) $r['lon'], 'airport' => (string) $r['airport'],
            'direction' => $r['direction'], 'days' => (int) $r['days'], 'privatePrice' => (int) $r['private_price'], 'privateTicket' => (int) $r['private_ticket'],
            'art' => $r['art'], 'image' => $r['image'], 'bgImage' => (string) $r['bg_image'], 'desc' => (string) $r['description'], 'descEn' => (string) $r['description_en'],
            'requirements' => (string) $r['requirements'], 'requirementsEn' => (string) $r['requirements_en'],
        ], $rows);
    }

    /** @param bool|null $published null = all packages (owner), true = only what the website shows */
    public function packages(?bool $published = null, ?string $id = null): array
    {
        $q = $this->db->table('packages')->orderBy('position');
        if ($published !== null) {
            $q->where('published', $published ? 1 : 0);
        }
        if ($id !== null) {
            $q->where('id', $id);
        }
        $rows = $q->get()->getResultArray();
        if (! $rows) {
            return [];
        }
        $ids = array_column($rows, 'id');

        $dests = [];
        foreach ($this->db->table('package_destinations')->whereIn('package_id', $ids)->orderBy('position')->get()->getResultArray() as $r) {
            $dests[$r['package_id']][] = $r['destination_id'];
        }
        $deps    = [];
        $depRows = $this->db->table('departures')->whereIn('package_id', $ids)->orderBy('date')->get()->getResultArray();
        $flights = (new Flights($this->db))->forDepartures(array_column($depRows, 'id'));
        $days    = array_column($rows, 'days', 'id');
        foreach ($depRows as $r) {
            $deps[$r['package_id']][] = $this->departureOut($r, $flights[$r['id']] ?? [], (int) $days[$r['package_id']]);
        }
        $j = static fn ($v) => json_decode($v ?: '[]', true) ?: [];

        return array_map(static fn ($r) => [
            'id' => $r['id'], 'title' => $r['title'], 'titleEn' => $r['title_en'], 'direction' => $r['direction'], 'origin' => $r['origin'],
            'destIds' => $dests[$r['id']] ?? [], 'days' => (int) $r['days'],
            'landPrice' => (int) $r['land_price'], 'ticketPrice' => (int) $r['ticket_price'],
            'lodging' => $r['lodging'], 'lodgingEn' => $r['lodging_en'], 'mealsPerDay' => (int) $r['meals_per_day'], 'art' => $r['art'], 'image' => $r['image'],
            'allowSelfTicket' => (bool) $r['allow_self_ticket'], 'published' => (bool) $r['published'], 'private' => PrivateTrip::cfg($r['private_cfg'] ?? null),
            'includes' => $j($r['includes']), 'excludes' => $j($r['excludes']), 'includesEn' => $j($r['includes_en']), 'excludesEn' => $j($r['excludes_en']),
            'itinerary' => $j($r['itinerary']), 'meetingPoint' => $r['meeting_point'], 'meetingPointEn' => $r['meeting_point_en'], 'gallery' => $j($r['gallery']),
            'departures' => $deps[$r['id']] ?? [],
        ], $rows);
    }

    private static function pick(string $id, string $en, string $lang): string
    {
        return $lang === 'en' && trim($en) !== '' ? $en : $id;
    }

    /** Background of the Destinasi page: the owner's upload, else the 1600px version of a bundled photo, else the card photo. */
    public static function destBg(array $d): string
    {
        if ($d['bgImage'] !== '') {
            return $d['bgImage'];
        }
        if (preg_match('#^img/trip/([\w-]+)\.webp$#', $d['image'], $m) && is_file(FCPATH . "img/trip/{$m[1]}-w.webp")) {
            return "img/trip/{$m[1]}-w.webp";
        }

        return $d['image'];
    }

    private function localDest(array $d, string $lang): array
    {
        return [
            'id' => $d['id'], 'name' => self::pick($d['name'], $d['nameEn'], $lang), 'country' => self::pick($d['country'], $d['countryEn'], $lang),
            'countryId' => $d['country'], 'lat' => $d['lat'], 'lon' => $d['lon'], 'airport' => $d['airport'], 'direction' => $d['direction'], 'days' => $d['days'], 'privatePrice' => $d['privatePrice'],
            'privateStrike' => $d['privateStrike'], 'rating' => $d['rating'], 'ratingN' => $d['ratingN'],
            'privateTicket' => $d['privateTicket'], 'art' => $d['art'], 'image' => $d['image'], 'bg' => self::destBg($d),
            'desc' => self::pick($d['desc'], $d['descEn'], $lang), 'requirements' => self::pick($d['requirements'], $d['requirementsEn'], $lang),
        ];
    }

    private function localPkg(array $p, string $lang): array
    {
        $en = $lang === 'en';
        $out = $p;
        $out['title']        = self::pick($p['title'], $p['titleEn'], $lang);
        $out['lodging']      = self::pick($p['lodging'], $p['lodgingEn'], $lang);
        $out['includes']     = $en && $p['includesEn'] ? $p['includesEn'] : $p['includes'];
        $out['excludes']     = $en && $p['excludesEn'] ? $p['excludesEn'] : $p['excludes'];
        $out['meetingPoint'] = self::pick($p['meetingPoint'], $p['meetingPointEn'], $lang);
        $out['itinerary']    = array_map(static fn ($d) => ['title' => self::pick($d['title'] ?? '', $d['titleEn'] ?? '', $lang), 'desc' => self::pick($d['desc'] ?? '', $d['descEn'] ?? '', $lang)], $p['itinerary']);
        unset($out['titleEn'], $out['lodgingEn'], $out['includesEn'], $out['excludesEn'], $out['meetingPointEn']);

        return $out;
    }

    /** $fl: flights of this departure by leg; flightGo/flightBack/flightBackDate are the owner form fields (date only when not the default last day). */
    private function departureOut(array $r, array $fl = [], int $days = 1): array
    {
        $back = $fl['back'] ?? null;

        return ['id' => $r['id'], 'date' => $r['date'], 'seats' => (int) $r['seats'], 'booked' => (int) $r['booked'],
            'ticketPrice' => $r['ticket_price'] === null ? null : (int) $r['ticket_price'],
            'flights' => ['go' => $fl['go'] ?? null, 'back' => $back],
            'flightGo' => $fl['go']['no'] ?? '', 'flightBack' => $back['no'] ?? '',
            'flightBackDate' => $back && $back['date'] !== self::lastDay($r['date'], $days) ? $back['date'] : ''];
    }

    /** Last day of a trip = default date of the return flight. */
    public static function lastDay(string $date, int $days): string
    {
        return date('Y-m-d', strtotime($date . ' +' . max(0, $days - 1) . ' days'));
    }

    /** Full booking for the owner panel. */
    private function bookingOut(array $r): array
    {
        return [
            'id' => $r['id'], 'createdAt' => $r['created_at'], 'status' => $r['status'], 'kind' => $r['kind'],
            'packageId' => $r['package_id'], 'departureId' => $r['departure_id'], 'title' => $r['title'], 'date' => $r['date'],
            'qty' => $r['qty'] === null ? null : (int) $r['qty'], 'pax' => $r['pax'] === null ? null : (int) $r['pax'],
            'direction' => $r['direction'], 'destIds' => json_decode($r['dest_ids'] ?: '[]', true),
            'ticketMode' => $r['ticket_mode'], 'quote' => json_decode($r['quote'] ?: '{}', true),
            'subtotal' => (int) $r['subtotal'], 'discount' => (int) $r['discount'], 'promoCode' => $r['promo_code'], 'pointsUsed' => (int) $r['points_used'], 'total' => (int) $r['total'],
            'expiresAt' => $r['expires_at'], 'paidAt' => $r['paid_at'], 'payMethod' => $r['pay_method'], 'payNote' => $r['pay_note'],
            'name' => $r['name'], 'wa' => $r['wa'], 'email' => $r['email'], 'note' => (string) $r['note'], 'lang' => $r['lang'],
            'ownerNote' => (string) ($r['owner_note'] ?? ''),
        ];
    }

    private function participantOut(array $r, bool $masked): array
    {
        return ['name' => $r['full_name'], 'passport' => $masked ? '•••' . substr($r['passport_no'], -3) : $r['passport_no'],
            'passportExpiry' => $r['passport_expiry'], 'birthDate' => $r['birth_date']];
    }

    private function reviewOut(array $r): array
    {
        return ['id' => (int) $r['id'], 'bookingId' => $r['booking_id'], 'packageId' => $r['package_id'], 'name' => $r['name'],
            'rating' => (int) $r['rating'], 'body' => $r['body'], 'approved' => (bool) $r['approved'], 'createdAt' => $r['created_at']];
    }

    /**
     * What anyone holding the booking code may see: no phone, email, note, or full passport numbers.
     * mine = $viewerId is the account that made it (only then pay, traveller data and review are offered).
     */
    public function publicBooking(string $id, ?int $viewerId = null): ?array
    {
        $this->expireStale();
        $r = $this->db->table('bookings')->where('id', strtoupper($id))->get()->getRowArray();
        if (! $r) {
            return null;
        }
        $b = $this->bookingOut($r);
        unset($b['name'], $b['wa'], $b['email'], $b['note'], $b['payNote']);
        $b['mine'] = $viewerId !== null && (int) $r['customer_id'] === $viewerId;
        $b['participants'] = array_map(fn ($p) => $this->participantOut($p, true),
            $this->db->table('participants')->where('booking_id', $b['id'])->orderBy('position')->get()->getResultArray());
        $b['reviewed']  = $this->db->table('reviews')->where('booking_id', $b['id'])->countAllResults() > 0;
        $b['canReview'] = ! $b['reviewed'] && $this->reviewable($b);
        $pkg            = $b['packageId'] ? ($this->packages(null, $b['packageId'])[0] ?? null) : null;
        $b['days']      = $pkg['days'] ?? null;
        $b['flights']   = $b['departureId'] ? ((new Flights($this->db))->forDepartures([$b['departureId']])[$b['departureId']] ?? []) : [];

        return $b;
    }

    /** Approved reviews of one package, newest first. */
    public function reviews(string $packageId): array
    {
        return array_map([$this, 'reviewOut'], $this->db->table('reviews')->where('package_id', $packageId)->where('approved', 1)
            ->orderBy('created_at', 'DESC')->get()->getResultArray());
    }

    /** Average approved rating per package: [packageId => [avg, count]]. */
    public function packageRatings(): array
    {
        $out = [];
        foreach ($this->db->query('SELECT package_id id, AVG(rating) avg, COUNT(*) n FROM reviews WHERE approved = 1 GROUP BY package_id')->getResultArray() as $r) {
            $out[$r['id']] = [round((float) $r['avg'], 1), (int) $r['n']];
        }

        return $out;
    }

    /** Countries that have at least one destination, with a URL slug per language. */
    public function countries(string $lang): array
    {
        $out = [];
        foreach ($this->destinations() as $d) {
            $name = self::pick($d['country'], $d['countryEn'], $lang);
            $slug = self::slug($name);
            if ($slug !== '' && ! isset($out[$slug])) {
                $out[$slug] = ['slug' => $slug, 'name' => $name, 'countryId' => $d['country'],
                    'slugId' => self::slug($d['country']), 'slugEn' => self::slug(self::pick($d['country'], $d['countryEn'], 'en'))];
            }
        }

        return array_values($out);
    }

    public static function slug(string $s): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-');
    }

    // ---------- pricing (same rules as store.js) ----------

    public static function today(): string
    {
        return date('Y-m-d');
    }

    public static function depTicket(array $pkg, array $dep): int
    {
        return $dep['ticketPrice'] !== null ? (int) $dep['ticketPrice'] : (int) $pkg['ticketPrice'];
    }

    public static function quoteOpen(array $pkg, array $dep, int $qty, string $mode): array
    {
        $ticket  = self::depTicket($pkg, $dep);
        $land    = $pkg['landPrice'] * $qty;
        $tickets = $mode === 'self' ? 0 : $ticket * $qty;

        return ['qty' => $qty, 'ticket' => $ticket, 'landUnit' => $pkg['landPrice'], 'land' => $land, 'tickets' => $tickets, 'total' => $land + $tickets, 'ticketMode' => $mode];
    }

    public static function promoDiscount(array $promo, int $subtotal): int
    {
        $d = $promo['kind'] === 'percent' ? (int) round($subtotal * min(100, $promo['value']) / 100) : (int) $promo['value'];

        return max(0, min($subtotal, $d));
    }

    // ---------- FAQ ----------

    public const FAQ_CATEGORIES = ['open', 'private', 'price', 'payment', 'after'];

    /** All FAQs in the owner's order. With $lang: the page's language only ({id, category, question, answer}), English falling back to Indonesian. */
    public function faqs(?string $lang = null): array
    {
        $rows = $this->db->table('faqs')->orderBy('position')->orderBy('id')->get()->getResultArray();
        if ($lang !== null) {
            return array_map(static fn ($r) => ['id' => (int) $r['id'], 'category' => $r['category'],
                'question' => self::pick($r['question'], $r['question_en'], $lang), 'answer' => self::pick($r['answer'], (string) $r['answer_en'], $lang)], $rows);
        }

        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'category' => $r['category'], 'question' => $r['question'], 'answer' => $r['answer'],
            'questionEn' => $r['question_en'], 'answerEn' => (string) $r['answer_en']], $rows);
    }

    public function saveFaq(?int $id, array $in): void
    {
        $cat = (string) ($in['category'] ?? '');
        $q   = trim((string) ($in['question'] ?? ''));
        $a   = trim((string) ($in['answer'] ?? ''));
        if (! in_array($cat, self::FAQ_CATEGORIES, true)) {
            throw new TripException('Pilih kategori FAQ.');
        }
        if ($q === '' || $a === '') {
            throw new TripException('Isi pertanyaan dan jawaban (bahasa Indonesia) dulu.');
        }
        $row = ['category' => $cat, 'question' => mb_substr($q, 0, 255), 'answer' => mb_substr($a, 0, 5000),
            'question_en' => mb_substr(trim((string) ($in['questionEn'] ?? '')), 0, 255), 'answer_en' => mb_substr(trim((string) ($in['answerEn'] ?? '')), 0, 5000),
            'updated_at' => date('Y-m-d H:i:s')];
        if ($id !== null) {
            if (! $this->db->table('faqs')->where('id', $id)->countAllResults()) {
                throw new TripException('FAQ tidak ditemukan.', 404);
            }
            $this->db->table('faqs')->where('id', $id)->update($row);

            return;
        }
        $max = (int) ($this->db->table('faqs')->selectMax('position')->get()->getRow()->position ?? 0);
        $this->db->table('faqs')->insert($row + ['position' => $max + 1, 'created_at' => date('Y-m-d H:i:s')]);
    }

    public function deleteFaq(int $id): void
    {
        $this->db->table('faqs')->where('id', $id)->delete();
    }

    /** Moves a FAQ one place up (-1) or down (1) in the overall order. */
    public function moveFaq(int $id, int $dir): void
    {
        $ids = array_map('intval', array_column($this->db->table('faqs')->select('id')->orderBy('position')->orderBy('id')->get()->getResultArray(), 'id'));
        $i   = array_search($id, $ids, true);
        $j   = $i === false ? false : $i + ($dir < 0 ? -1 : 1);
        if ($i === false || $j < 0 || $j >= count($ids)) {
            return;
        }
        [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        $this->db->transStart();
        foreach ($ids as $pos => $fid) { // renumbered, so equal positions can never make the order ambiguous
            $this->db->table('faqs')->where('id', $fid)->update(['position' => $pos + 1]);
        }
        $this->db->transComplete();
    }

    // ---------- promo ----------

    private function promos(): array
    {
        $used = [];
        foreach ($this->db->query("SELECT promo_code, COUNT(*) n FROM bookings WHERE promo_code IS NOT NULL AND status NOT IN ('dibatalkan','kedaluwarsa') GROUP BY promo_code")->getResultArray() as $r) {
            $used[$r['promo_code']] = (int) $r['n'];
        }

        return array_map(static fn ($r) => ['code' => $r['code'], 'kind' => $r['kind'], 'value' => (int) $r['value'], 'validUntil' => $r['valid_until'],
            'quota' => $r['quota'] === null ? null : (int) $r['quota'], 'active' => (bool) $r['active'], 'used' => $used[$r['code']] ?? 0],
            $this->db->table('promos')->orderBy('created_at', 'DESC')->get()->getResultArray());
    }

    /** Valid promo for a customer, or an exception with the reason. $lock = inside a booking transaction. */
    public function promo(string $code, bool $lock = false): array
    {
        $code = strtoupper(trim($code));
        $r    = $lock ? $this->db->query('SELECT * FROM promos WHERE code = ? FOR UPDATE', [$code])->getRowArray()
            : $this->db->table('promos')->where('code', $code)->get()->getRowArray();
        if (! $r || ! $r['active']) {
            throw new TripException(lang('Site.promoInvalid'));
        }
        if ($r['valid_until'] !== null && $r['valid_until'] < self::today()) {
            throw new TripException(lang('Site.promoExpired'));
        }
        if ($r['quota'] !== null) {
            $used = $this->db->table('bookings')->where('promo_code', $code)->whereNotIn('status', self::INACTIVE)->countAllResults();
            if ($used >= (int) $r['quota']) {
                throw new TripException(lang('Site.promoUsedUp'));
            }
        }

        return ['code' => $r['code'], 'kind' => $r['kind'], 'value' => (int) $r['value']];
    }

    // ---------- customer bookings ----------

    /** $customer: the logged-in account placing the order (Customers::current()). */
    public function createBooking(array $in, string $lang, array $customer): array
    {
        $this->expireStale();
        $name  = trim((string) ($in['name'] ?? ''));
        $wa    = trim((string) ($in['wa'] ?? ''));
        $email = trim((string) ($in['email'] ?? '')) ?: $customer['email'];
        $mode  = ($in['ticketMode'] ?? 'owner') === 'self' ? 'self' : 'owner';
        if ($name === '' || strlen(preg_replace('/\D/', '', $wa)) < 8) {
            throw new TripException(lang('Site.needNameWa'));
        }
        if (mb_strlen($name) > 120 || strlen($wa) > 30) {
            throw new TripException(lang('Site.tooLong'));
        }
        if ($email !== '' && (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160)) {
            throw new TripException(lang('Site.badEmail'));
        }

        if (($customer['wa'] ?? '') === '') { // every account ends up with a WhatsApp number: the one given with the first booking
            $this->db->table('customers')->where('id', $customer['id'])->update(['wa' => $wa, 'updated_at' => date('Y-m-d H:i:s')]);
        }
        $row = ['id' => $this->newBookingCode(), 'customer_id' => $customer['id'], 'ticket_mode' => $mode, 'name' => $name, 'wa' => $wa, 'email' => $email,
            'lang' => $lang === 'en' ? 'en' : 'id', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')];

        // private trip of a package (kind 'private' with packageId); custom trip requests (kind 'custom'; the old private
        // trip builder sent kind 'private' without a package, and those still go through the custom trip rules)
        $kind = $in['kind'] ?? '';
        if ($kind === 'private' && (string) ($in['packageId'] ?? '') !== '') {
            return $this->createPrivate($in, $row);
        }

        return in_array($kind, ['custom', 'private'], true) ? $this->createCustom($in, $row) : $this->createOpen($in, $row);
    }

    private function createOpen(array $in, array $row): array
    {
        $pkg = $this->packages(true, (string) ($in['packageId'] ?? ''))[0] ?? null;
        if (! $pkg) {
            throw new TripException(lang('Site.pkgNotFound'), 404);
        }
        $qty = (int) ($in['qty'] ?? 0);
        if ($qty < 1) {
            throw new TripException(lang('Site.qtyMin'));
        }
        if ($row['ticket_mode'] === 'self' && ! $pkg['allowSelfTicket']) {
            throw new TripException(lang('Site.noSelfTicket'));
        }
        $code     = trim((string) ($in['promoCode'] ?? ''));
        $settings = $this->settings();

        $this->db->transException(true)->transStart();
        try {
            // Lock the departure row so two customers cannot take the last seats at the same time.
            $dep = $this->db->query('SELECT * FROM departures WHERE id = ? AND package_id = ? FOR UPDATE', [(string) ($in['departureId'] ?? ''), $pkg['id']])->getRowArray();
            if (! $dep || $dep['date'] < self::today()) {
                throw new TripException(lang('Site.depUnavailable'));
            }
            $dep = $this->departureOut($dep);
            if ($dep['seats'] - $dep['booked'] < $qty) {
                throw new TripException(lang('Site.seatsShort'), 409);
            }
            $quote    = self::quoteOpen($pkg, $dep, $qty, $row['ticket_mode']);
            $promo    = $code !== '' ? $this->promo($code, true) : null;
            $discount = $promo ? self::promoDiscount($promo, $quote['total']) : 0;
            $payable  = $quote['total'] - $discount;
            $points   = 0;
            if (! empty($in['usePoints']) && $row['customer_id']) {
                // the account row is locked so two bookings made at once cannot spend the same points twice
                $this->db->query('SELECT id FROM customers WHERE id = ? FOR UPDATE', [$row['customer_id']]);
                $points  = Points::maxUse($payable, (new Points($this->db))->balance((int) $row['customer_id']));
                $payable -= $points;
            }

            $this->db->table('departures')->where('id', $dep['id'])->set('booked', 'booked + ' . $qty, false)->update();
            $this->db->table('bookings')->insert($row + [
                'kind' => 'open', 'status' => 'menunggu_pembayaran', 'package_id' => $pkg['id'], 'departure_id' => $dep['id'],
                'title' => $pkg['title'], 'date' => $dep['date'], 'qty' => $qty, 'quote' => json_encode($quote),
                'subtotal' => $quote['total'], 'discount' => $discount, 'promo_code' => $promo['code'] ?? null, 'points_used' => $points, 'total' => $payable,
                'dp_amount' => $payable, 'expires_at' => date('Y-m-d H:i:s', time() + $settings['payExpiryHours'] * 3600), 'balance_due' => null,
            ]);
            $this->db->transComplete();
        } catch (TripException $e) {
            $this->db->transRollback();
            throw $e;
        }

        return $this->publicBooking($row['id'], $row['customer_id']) + ['booked' => $dep['booked'] + $qty];
    }

    /**
     * Custom trip request: one country, one city per day, attractions of that city only, within the owner's limits
     * (app/Libraries/CustomTrip.php, same rules as the builder). Saved as kind 'private' with status 'permintaan': the owner
     * approves it by sending the final price (setPrivatePrice) or turns it down (rejectRequest). Only then can the customer pay.
     */
    private function createCustom(array $in, array $row): array
    {
        $lang = $row['lang'];
        $c    = null;
        foreach ($this->customCountries(true) as $x) {
            if ($x['id'] === (string) ($in['countryId'] ?? '')) {
                $c = $x;
            }
        }
        if (! $c) {
            throw new TripException(lang('Site.ctNoCountry'));
        }
        $days = array_slice(array_values(array_filter((array) ($in['days'] ?? []), 'is_array')), 0, self::PRIVATE_MAX_DAYS + 1);
        $plan = ['days' => array_map(static fn ($d) => ['cityId' => (string) ($d['cityId'] ?? ''), 'spotIds' => array_slice(array_map('strval', (array) ($d['spotIds'] ?? [])), 0, 20)], $days),
            'pax' => (int) ($in['pax'] ?? 0), 'date' => (string) ($in['date'] ?? '')];
        $local   = $this->localCustom($c, $lang);
        $checked = CustomTrip::check($local, $plan, self::today());
        if ($checked['errors']) {
            throw new TripException(self::ctMessage($checked['errors'][0], $lang));
        }
        $quote = CustomTrip::quote($local, $plan, $row['ticket_mode']) + ['custom' => true, 'countryId' => $c['id'], 'country' => $local['name'],
            'itinerary' => CustomTrip::snapshot($checked)];
        $this->db->table('bookings')->insert($row + [
            'kind' => 'private', 'status' => 'permintaan', 'direction' => $c['direction'], 'dest_ids' => '[]', 'pax' => $plan['pax'],
            'title' => mb_substr('Custom trip ' . $local['name'], 0, 160), 'date' => $plan['date'], 'quote' => json_encode($quote, JSON_UNESCAPED_UNICODE),
            'subtotal' => $quote['total'], 'total' => $quote['total'], 'note' => mb_substr(trim((string) ($in['note'] ?? '')), 0, 2000),
        ]);
        Notify::privateRequest($row['id']); // tells the owner (Telegram/email, per Pengaturan); never fails the request

        return $this->publicBooking($row['id'], $row['customer_id']);
    }

    /**
     * Private trip of a published package: same itinerary, one group, the customer's own date (app/Libraries/PrivateTrip.php,
     * same rules as the form on the package page). Saved as kind 'private' with status 'permintaan' and the package id;
     * the owner approves it with the final price (setPrivatePrice, which checks the date is still free) or rejects it.
     */
    private function createPrivate(array $in, array $row): array
    {
        $pkg = $this->packages(true, (string) $in['packageId'])[0] ?? null;
        if (! $pkg || ! $pkg['private']['enabled']) {
            throw new TripException(lang('Site.pvOff'), 404);
        }
        $plan = ['date' => (string) ($in['date'] ?? ''), 'pax' => (int) ($in['pax'] ?? 0), 'ticketMode' => $row['ticket_mode']];
        $checked = PrivateTrip::check($pkg, $plan, self::today(), $this->privateBusy($pkg['id']));
        if ($checked['errors']) {
            throw new TripException(self::pvMessage($checked['errors'][0], $row['lang']), 409);
        }
        $local = $this->localPkg($pkg, $row['lang']);
        $quote = PrivateTrip::quote($pkg, $plan) + ['packageId' => $pkg['id'], 'end' => $checked['end']];
        $this->db->table('bookings')->insert($row + [
            'kind' => 'private', 'status' => 'permintaan', 'package_id' => $pkg['id'], 'direction' => $pkg['direction'],
            'dest_ids' => json_encode($pkg['destIds']), 'pax' => $plan['pax'], 'title' => mb_substr('Private · ' . $local['title'], 0, 160),
            'date' => $plan['date'], 'quote' => json_encode($quote, JSON_UNESCAPED_UNICODE), 'subtotal' => $quote['total'], 'total' => $quote['total'],
            'note' => mb_substr(trim((string) ($in['note'] ?? '')), 0, 2000),
        ]);
        Notify::privateRequest($row['id']);

        return $this->publicBooking($row['id'], $row['customer_id']);
    }

    /**
     * Days already taken by approved private groups of a package (awaiting payment or paid), as {from, to}.
     * Requests still waiting for the owner do not block a date: the owner decides between them.
     * $except: a booking to leave out (the one being approved).
     */
    public function privateBusy(string $packageId, string $except = ''): array
    {
        $q = $this->db->table('bookings')->select('id, date, quote')->where('kind', 'private')->where('package_id', $packageId)
            ->whereIn('status', ['menunggu_pembayaran', 'lunas'])->where('date >=', date('Y-m-d', strtotime(self::today() . ' -400 days')));
        if ($except !== '') {
            $q->where('id !=', $except);
        }
        $out = [];
        foreach ($q->get()->getResultArray() as $r) {
            $days  = max(1, (int) ((json_decode($r['quote'] ?: '{}', true) ?: [])['days'] ?? 1));
            $out[] = ['from' => $r['date'], 'to' => PrivateTrip::addDays($r['date'], $days - 1)];
        }

        return $out;
    }

    /** What the package page needs to check a date: the taken ranges only (no names or codes) and today on the server. */
    public function privateAvailability(string $packageId): array
    {
        $pkg = $this->packages(true, $packageId)[0] ?? null;
        if (! $pkg || ! $pkg['private']['enabled']) {
            throw new TripException(lang('Site.pvOff'), 404);
        }

        return ['today' => self::today(), 'busy' => $this->privateBusy($pkg['id']), 'private' => $pkg['private']];
    }

    /** Owner's private settings of a package, checked (a crossed-out price must be above the price it crosses out). */
    private static function privateCfg(array $in, int $landPrice): array
    {
        $c = PrivateTrip::cfg($in);
        if ($c['enabled'] && $c['strike'] > 0 && $c['strike'] <= ($c['price'] ?: $landPrice)) {
            throw new TripException('Harga coret private harus lebih besar dari harga private per orang. Kosongkan kalau tidak ada.');
        }

        return $c;
    }

    /** One rule error from PrivateTrip as a sentence in the page language (dates written out). */
    public static function pvMessage(array $e, string $lang): string
    {
        helper('trip');
        $prev = site_lang();
        site_lang($lang);
        try {
            $args = array_map(static fn ($a) => is_string($a) && PrivateTrip::validDate($a) ? tanggal($a) : $a, $e['args']);

            return lang('Site.' . $e['key'], $args, $lang);
        } finally {
            site_lang($prev);
        }
    }

    /** One rule error from CustomTrip as a sentence in the page language (hours with a decimal comma in Indonesian). */
    public static function ctMessage(array $e, string $lang): string
    {
        $args = array_map(static fn ($a) => is_float($a) ? self::hours($a, $lang) : $a, $e['args']);

        return lang('Site.' . $e['key'], $args, $lang);
    }

    /** Hours with one decimal at most: "4,5" in Indonesian, "4.5" in English, "4" rather than "4,0". */
    public static function hours(float $h, ?string $lang = null): string
    {
        $lang ??= site_lang();

        return rtrim(rtrim(number_format($h, 1, $lang === 'en' ? '.' : ',', ''), '0'), '.,');
    }

    /** JA + 8 random characters (no 0/O/1/I), hard to guess unlike the old time-based code. */
    private function newBookingCode(): string
    {
        $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = 'JA';
            for ($i = 0; $i < 8; $i++) {
                $code .= $abc[random_int(0, 31)];
            }
        } while ($this->db->table('bookings')->where('id', $code)->countAllResults() > 0);

        return $code;
    }

    /**
     * Unpaid open-trip bookings past their payment deadline become "kedaluwarsa" and give their seats back.
     * Runs on every page/API read (cheap indexed query) and from `php spark bookings:expire` for cron.
     */
    public function expireStale(): int
    {
        $ids = array_column($this->db->table('bookings')->select('id')->where('status', 'menunggu_pembayaran')
            ->where('expires_at IS NOT NULL')->where('expires_at <', date('Y-m-d H:i:s'))->get()->getResultArray(), 'id');
        $n = 0;
        foreach ($ids as $id) {
            $this->db->transException(true)->transStart();
            $b = $this->db->query('SELECT * FROM bookings WHERE id = ? FOR UPDATE', [$id])->getRowArray();
            if ($b && $b['status'] === 'menunggu_pembayaran' && $b['expires_at'] < date('Y-m-d H:i:s')) {
                $this->moveSeats($b, 'kedaluwarsa');
                $this->db->table('bookings')->where('id', $id)->update(['status' => 'kedaluwarsa', 'updated_at' => date('Y-m-d H:i:s')]);
                $n++;
            }
            $this->db->transComplete();
        }

        return $n;
    }

    /** Gives seats back or takes them again when a booking moves between active and inactive statuses. Call inside a transaction with $b locked. */
    public function moveSeats(array $b, string $to): void
    {
        $was = in_array($b['status'], self::INACTIVE, true);
        $now = in_array($to, self::INACTIVE, true);
        if ($b['kind'] !== 'open' || $was === $now || ! $b['departure_id']) {
            return;
        }
        $dep = $this->db->query('SELECT * FROM departures WHERE id = ? FOR UPDATE', [$b['departure_id']])->getRowArray();
        if (! $dep) {
            return;
        }
        $qty = (int) $b['qty'];
        if (! $now && $dep['seats'] - $dep['booked'] < $qty) {
            throw new TripException('Kursi di tanggal itu sudah tidak cukup untuk mengaktifkan pesanan ini lagi.', 409);
        }
        $this->db->table('departures')->where('id', $dep['id'])->update(['booked' => $now ? max(0, $dep['booked'] - $qty) : $dep['booked'] + $qty]);
    }

    /**
     * The customer cancels their own booking while nothing is paid yet (awaiting payment, or a private trip request).
     * Seats go back at once; paid bookings are cancelled by the owner (refund is handled outside the site).
     */
    public function cancelBooking(string $code, int $customerId): void
    {
        $this->db->transException(true)->transStart();
        try {
            $b = $this->db->query('SELECT * FROM bookings WHERE id = ? FOR UPDATE', [strtoupper($code)])->getRowArray();
            if (! $b) {
                throw new TripException(lang('Site.bookingNotFound'), 404);
            }
            if ((int) $b['customer_id'] !== $customerId) {
                throw new TripException(lang('Site.authNotYours'), 403);
            }
            if (! in_array($b['status'], self::CANCELLABLE, true)) {
                throw new TripException(lang('Site.cancelNotAllowed'), 409);
            }
            $this->moveSeats($b, 'dibatalkan');
            $this->db->table('bookings')->where('id', $b['id'])->update(['status' => 'dibatalkan', 'updated_at' => date('Y-m-d H:i:s')]);
            $this->db->transComplete();
        } catch (TripException $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** Customer fills in traveller data (passport) for a booking. Empty passport field = keep the saved one. */
    public function saveParticipants(string $code, array $list, int $customerId): array
    {
        $b = $this->db->table('bookings')->where('id', strtoupper($code))->get()->getRowArray();
        if (! $b) {
            throw new TripException(lang('Site.bookingNotFound'), 404);
        }
        if ((int) $b['customer_id'] !== $customerId) {
            throw new TripException(lang('Site.authNotYours'), 403);
        }
        if (in_array($b['status'], self::INACTIVE, true)) {
            throw new TripException(lang('Site.bookingInactive'));
        }
        $max = (int) ($b['kind'] === 'open' ? $b['qty'] : $b['pax']);
        $old = $this->db->table('participants')->where('booking_id', $b['id'])->orderBy('position')->get()->getResultArray();
        $rows   = [];
        $warn   = [];
        $toSave = [];
        foreach (array_slice(array_values($list), 0, $max) as $i => $p) {
            $name = trim((string) ($p['name'] ?? ''));
            $pass = strtoupper(preg_replace('/\s+/', '', (string) ($p['passport'] ?? '')));
            $exp  = (string) ($p['passportExpiry'] ?? '');
            $born = (string) ($p['birthDate'] ?? '');
            if ($name === '' && $pass === '' && $exp === '' && $born === '') {
                continue;
            }
            if ($pass === '' && isset($old[$i])) {
                $pass = $old[$i]['passport_no'];
            }
            $n = $i + 1;
            if ($name === '' || mb_strlen($name) > 120) {
                throw new TripException(lang('Site.partNameErr', [$n]));
            }
            if (! preg_match('/^[A-Z0-9]{6,20}$/', $pass)) {
                throw new TripException(lang('Site.partPassportErr', [$n]));
            }
            if (! self::validDate($exp) || ! self::validDate($born) || $born >= self::today()) {
                throw new TripException(lang('Site.partDatesErr', [$n]));
            }
            if ($b['date'] && $exp < date('Y-m-d', strtotime($b['date'] . ' +6 months'))) {
                $warn[] = $n;
            }
            $rows[] = ['booking_id' => $b['id'], 'position' => $i, 'full_name' => $name, 'passport_no' => $pass,
                'passport_expiry' => $exp, 'birth_date' => $born, 'updated_at' => date('Y-m-d H:i:s')];
            if (! empty($p['save'])) {
                $toSave[] = ['name' => $name, 'passport' => $pass, 'passportExpiry' => $exp, 'birthDate' => $born];
            }
        }
        $this->db->transException(true)->transStart();
        $this->db->table('participants')->where('booking_id', $b['id'])->delete();
        if ($rows) {
            $this->db->table('participants')->insertBatch($rows);
        }
        $this->db->transComplete();
        foreach ($toSave as $t) { // "save to my travellers": a limit or duplicate there must not fail the booking's own data
            try {
                (new CustomerData($this->db))->saveTraveler($customerId, null, $t);
            } catch (TripException $e) {
                // not saved to the list; the booking data above is already stored
            }
        }

        return ['participants' => array_map(fn ($r) => $this->participantOut($r, true), $rows), 'warn' => $warn];
    }

    private function reviewable(array $b): bool
    {
        if ($b['kind'] !== 'open' || $b['status'] !== 'lunas' || ! $b['date'] || ! $b['packageId']) {
            return false;
        }
        $pkg  = $this->packages(null, $b['packageId'])[0] ?? null;
        $days = $pkg['days'] ?? 1;

        return date('Y-m-d', strtotime($b['date'] . ' +' . max(0, $days - 1) . ' days')) < self::today();
    }

    /** Only travellers of a paid, finished trip can review; the owner approves before it shows. */
    public function createReview(string $code, array $in, int $customerId): void
    {
        $b = $this->publicBooking($code, $customerId);
        if (! $b) {
            throw new TripException(lang('Site.bookingNotFound'), 404);
        }
        if (! $b['mine']) {
            throw new TripException(lang('Site.authNotYours'), 403);
        }
        if (! $b['canReview']) {
            throw new TripException(lang('Site.reviewNotAllowed'));
        }
        $name   = trim((string) ($in['name'] ?? ''));
        $rating = (int) ($in['rating'] ?? 0);
        $body   = trim((string) ($in['body'] ?? ''));
        if ($name === '' || mb_strlen($name) > 80 || $rating < 1 || $rating > 5 || mb_strlen($body) < 10) {
            throw new TripException(lang('Site.reviewInvalid'));
        }
        $this->db->table('reviews')->insert(['booking_id' => $b['id'], 'package_id' => $b['packageId'], 'name' => $name, 'rating' => $rating,
            'body' => mb_substr($body, 0, 2000), 'approved' => 0, 'created_at' => date('Y-m-d H:i:s')]);
    }

    /** Waiting list for a full departure. */
    public function joinWaitlist(array $in, string $lang): void
    {
        $pkg = $this->packages(true, (string) ($in['packageId'] ?? ''))[0] ?? null;
        $dep = null;
        foreach ($pkg['departures'] ?? [] as $d) {
            if ($d['id'] === ($in['departureId'] ?? '')) {
                $dep = $d;
            }
        }
        if (! $pkg || ! $dep || $dep['date'] < self::today()) {
            throw new TripException(lang('Site.depUnavailable'));
        }
        $name = trim((string) ($in['name'] ?? ''));
        $wa   = trim((string) ($in['wa'] ?? ''));
        $qty  = (int) ($in['qty'] ?? 1);
        if ($name === '' || mb_strlen($name) > 120 || strlen(preg_replace('/\D/', '', $wa)) < 8 || strlen($wa) > 30) {
            throw new TripException(lang('Site.needNameWa'));
        }
        if ($qty < 1 || $qty > 60) {
            throw new TripException(lang('Site.qtyMin'));
        }
        $this->db->table('waitlist')->insert(['package_id' => $pkg['id'], 'departure_id' => $dep['id'], 'title' => $pkg['title'], 'date' => $dep['date'],
            'qty' => $qty, 'name' => $name, 'wa' => $wa, 'lang' => $lang === 'en' ? 'en' : 'id', 'created_at' => date('Y-m-d H:i:s')]);
    }

    // ---------- owner writes ----------

    public function savePackage(string $id, array $p): void
    {
        self::checkId($id);
        $title = trim((string) ($p['title'] ?? ''));
        $dir   = ($p['direction'] ?? '') === 'in' ? 'in' : 'out';
        if ($title === '' || mb_strlen($title) > 160) {
            throw new TripException('Isi nama paket dulu.');
        }
        $destIds = array_values(array_unique(array_map('strval', (array) ($p['destIds'] ?? []))));
        if (! $destIds) {
            throw new TripException('Pilih minimal satu destinasi.');
        }
        $known = array_column($this->destinations(), 'direction', 'id');
        foreach ($destIds as $d) {
            if (($known[$d] ?? null) !== $dir) {
                throw new TripException('Ada destinasi yang tidak cocok dengan arah perjalanan.');
            }
        }
        $deps = [];
        foreach ((array) ($p['departures'] ?? []) as $d) {
            if (! self::validDate((string) ($d['date'] ?? ''))) {
                throw new TripException('Ada tanggal keberangkatan yang kosong.');
            }
            $backDate = (string) ($d['flightBackDate'] ?? '');
            if ($backDate !== '' && (! self::validDate($backDate) || $backDate < $d['date'])) {
                throw new TripException("Tanggal pesawat pulang untuk keberangkatan {$d['date']} tidak valid.");
            }
            $deps[] = [
                'flightGo' => Flights::number((string) ($d['flightGo'] ?? ''), "pergi ({$d['date']})"),
                'flightBack' => Flights::number((string) ($d['flightBack'] ?? ''), "pulang ({$d['date']})"), 'flightBackDate' => $backDate,
                'id' => preg_match(self::ID_RE, (string) ($d['id'] ?? '')) ? (string) $d['id'] : self::newId('d'),
                'date' => $d['date'], 'seats' => max(0, (int) ($d['seats'] ?? 0)), 'booked' => max(0, (int) ($d['booked'] ?? 0)),
                'bookedWas' => isset($d['bookedWas']) ? max(0, (int) $d['bookedWas']) : null,
                'ticket_price' => ($d['ticketPrice'] ?? null) === null || $d['ticketPrice'] === '' ? null : max(0, (int) $d['ticketPrice']),
            ];
        }
        $itinerary = [];
        foreach ((array) ($p['itinerary'] ?? []) as $d) {
            $day = ['title' => self::str($d['title'] ?? '', 160), 'desc' => self::str($d['desc'] ?? '', 2000),
                'titleEn' => self::str($d['titleEn'] ?? '', 160), 'descEn' => self::str($d['descEn'] ?? '', 2000)];
            if (implode('', $day) !== '') {
                $itinerary[] = $day;
            }
        }
        $gallery = array_values(array_filter(array_map(static fn ($g) => self::checkImage((string) $g), (array) ($p['gallery'] ?? []))));
        $row = [
            'title' => $title, 'title_en' => self::str($p['titleEn'] ?? '', 160), 'direction' => $dir, 'origin' => self::str($p['origin'] ?? '', 120),
            'days' => min(365, max(1, (int) ($p['days'] ?? 1))), 'land_price' => max(0, (int) ($p['landPrice'] ?? 0)),
            'ticket_price' => max(0, (int) ($p['ticketPrice'] ?? 0)), 'lodging' => self::str($p['lodging'] ?? '', 255), 'lodging_en' => self::str($p['lodgingEn'] ?? '', 255),
            'meals_per_day' => min(3, max(0, (int) ($p['mealsPerDay'] ?? 0))), 'art' => mb_substr((string) ($p['art'] ?? ''), 0, 20),
            'image' => self::checkImage((string) ($p['image'] ?? '')),
            'allow_self_ticket' => empty($p['allowSelfTicket']) ? 0 : 1, 'published' => empty($p['published']) ? 0 : 1,
            'private_cfg' => json_encode(self::privateCfg((array) ($p['private'] ?? []), max(0, (int) ($p['landPrice'] ?? 0)))),
            'includes' => json_encode(self::lines($p['includes'] ?? [])), 'excludes' => json_encode(self::lines($p['excludes'] ?? [])),
            'includes_en' => json_encode(self::lines($p['includesEn'] ?? [])), 'excludes_en' => json_encode(self::lines($p['excludesEn'] ?? [])),
            'itinerary' => json_encode($itinerary, JSON_UNESCAPED_UNICODE), 'meeting_point' => self::str($p['meetingPoint'] ?? '', 255),
            'meeting_point_en' => self::str($p['meetingPointEn'] ?? '', 255), 'gallery' => json_encode(array_slice($gallery, 0, 24)),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        $this->db->transException(true)->transStart();
        $exists = $this->db->table('packages')->where('id', $id)->countAllResults() > 0;
        if ($exists) {
            $this->db->table('packages')->where('id', $id)->update($row);
        } else {
            $min = (int) ($this->db->table('packages')->selectMin('position')->get()->getRow()->position ?? 0);
            $this->db->table('packages')->insert($row + ['id' => $id, 'position' => $min - 1, 'created_at' => date('Y-m-d H:i:s')]);
        }
        $this->db->table('package_destinations')->where('package_id', $id)->delete();
        foreach ($destIds as $i => $d) {
            $this->db->table('package_destinations')->insert(['package_id' => $id, 'destination_id' => $d, 'position' => $i]);
        }

        $current = array_column($this->db->query('SELECT id, booked FROM departures WHERE package_id = ? FOR UPDATE', [$id])->getResultArray(), 'booked', 'id');
        $keep    = [];
        $flights = new Flights($this->db);
        foreach ($deps as $d) {
            $data = ['date' => $d['date'], 'seats' => $d['seats'], 'ticket_price' => $d['ticket_price']];
            if (isset($current[$d['id']])) {
                // Apply the owner's change to "Terisi" as a difference, so seats booked by customers
                // while the form was open are not lost.
                $delta          = $d['bookedWas'] === null ? 0 : $d['booked'] - $d['bookedWas'];
                $data['booked'] = max(0, (int) $current[$d['id']] + $delta);
                $this->db->table('departures')->where('id', $d['id'])->update($data);
            } else {
                if ($this->db->table('departures')->where('id', $d['id'])->countAllResults() > 0) {
                    $d['id'] = self::newId('d');
                }
                $this->db->table('departures')->insert($data + ['id' => $d['id'], 'package_id' => $id, 'booked' => $d['booked']]);
            }
            $flights->save($d['id'], 'go', $d['flightGo'], $d['date']);
            $flights->save($d['id'], 'back', $d['flightBack'], $d['flightBackDate'] ?: self::lastDay($d['date'], $row['days']));
            $keep[] = $d['id'];
        }
        $drop = array_diff(array_keys($current), $keep);
        if ($drop) {
            $this->db->table('departures')->whereIn('id', $drop)->delete();
        }
        $this->db->transComplete();
    }

    public function deletePackage(string $id): void
    {
        // Bookings keep their own copy of title/date, so they stay after the package is gone.
        $this->db->table('packages')->where('id', $id)->delete();
    }

    public function saveDestination(string $id, array $d): void
    {
        self::checkId($id);
        $name = trim((string) ($d['name'] ?? ''));
        $dir  = ($d['direction'] ?? '') === 'in' ? 'in' : 'out';
        if ($name === '' || mb_strlen($name) > 120) {
            throw new TripException('Isi nama destinasi dulu.');
        }
        $image = self::checkImage((string) ($d['image'] ?? ''));
        if ($image === '') {
            throw new TripException('Tambahkan foto destinasi dulu.');
        }
        // map position for the home route map: both or neither
        $lat = trim((string) ($d['lat'] ?? ''));
        $lon = trim((string) ($d['lon'] ?? ''));
        if (($lat === '') !== ($lon === '') || ($lat !== '' && (! is_numeric($lat) || ! is_numeric($lon) || abs((float) $lat) > 90 || abs((float) $lon) > 180))) {
            throw new TripException('Lokasi peta: isi lintang (-90 sampai 90) dan bujur (-180 sampai 180), atau kosongkan keduanya.');
        }
        $airport = strtoupper(trim((string) ($d['airport'] ?? '')));
        if ($airport !== '' && ! preg_match('/^[A-Z]{3}$/', $airport)) {
            throw new TripException('Kode bandara 3 huruf, misalnya HND.');
        }
        $clash = $this->db->table('package_destinations pd')->join('packages p', 'p.id = pd.package_id')
            ->where('pd.destination_id', $id)->where('p.direction !=', $dir)->countAllResults();
        if ($clash) {
            throw new TripException('Destinasi ini dipakai paket dengan arah lain. Ubah paketnya dulu.');
        }
        $strike = max(0, (int) ($d['privateStrike'] ?? 0));
        if ($strike > 0 && $strike <= (int) ($d['privatePrice'] ?? 0)) {
            throw new TripException('Harga coret harus lebih besar dari harga private. Kosongkan kalau tidak ada.');
        }
        $row = [
            'private_price_strike' => $strike ?: null,
            'name' => $name, 'name_en' => self::str($d['nameEn'] ?? '', 120), 'country' => self::str($d['country'] ?? '', 80),
            'country_en' => self::str($d['countryEn'] ?? '', 80), 'direction' => $dir,
            'lat' => $lat === '' ? null : round((float) $lat, 4), 'lon' => $lon === '' ? null : round((float) $lon, 4), 'airport' => $airport ?: null,
            'days' => min(365, max(1, (int) ($d['days'] ?? 1))), 'private_price' => max(0, (int) ($d['privatePrice'] ?? 0)),
            'private_ticket' => max(0, (int) ($d['privateTicket'] ?? 0)), 'art' => mb_substr((string) ($d['art'] ?? ''), 0, 20),
            'image' => $image, 'bg_image' => self::checkImage((string) ($d['bgImage'] ?? '')), 'description' => self::str($d['desc'] ?? '', 2000), 'description_en' => self::str($d['descEn'] ?? '', 2000),
            'requirements' => self::str($d['requirements'] ?? '', 2000), 'requirements_en' => self::str($d['requirementsEn'] ?? '', 2000),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($this->db->table('destinations')->where('id', $id)->countAllResults() > 0) {
            $this->db->table('destinations')->where('id', $id)->update($row);
        } else {
            $max = (int) ($this->db->table('destinations')->selectMax('position')->get()->getRow()->position ?? 0);
            $this->db->table('destinations')->insert($row + ['id' => $id, 'position' => $max + 1, 'created_at' => date('Y-m-d H:i:s')]);
        }
    }

    // ---------- custom trip catalogue ----------

    /**
     * Countries of the custom trip with their regions, cities, attractions and city-to-city travel times, as flat lists
     * (the shape app/Libraries/CustomTrip.php and public/js/customtrip.js read). Both languages (owner shape).
     */
    public function customCountries(bool $onlyActive = false): array
    {
        $q = $this->db->table('ct_countries')->orderBy('position')->orderBy('name');
        if ($onlyActive) {
            $q->where('active', 1);
        }
        $rows = $q->get()->getResultArray();
        if (! $rows) {
            return [];
        }
        $ids = array_column($rows, 'id');
        $by  = static function (array $list, string $key): array {
            $out = [];
            foreach ($list as $x) {
                $out[$x[$key]][] = $x;
            }

            return $out;
        };
        $regions = $by($this->db->table('ct_regions')->whereIn('country_id', $ids)->orderBy('position')->get()->getResultArray(), 'country_id');
        $cities  = $by($this->db->table('ct_cities')->whereIn('country_id', $ids)->orderBy('position')->get()->getResultArray(), 'country_id');
        $legs    = $by($this->db->table('ct_legs')->whereIn('country_id', $ids)->orderBy('id')->get()->getResultArray(), 'country_id');
        $cityIds = array_column(array_merge([], ...array_values($cities)), 'id');
        $spots   = $cityIds ? $by($this->db->table('ct_spots')->whereIn('city_id', $cityIds)->orderBy('position')->get()->getResultArray(), 'city_id') : [];

        return array_map(static function ($r) use ($regions, $cities, $legs, $spots) {
            $cs = $cities[$r['id']] ?? [];

            return [
                'id' => $r['id'], 'name' => $r['name'], 'nameEn' => $r['name_en'], 'iso2' => (string) ($r['iso2'] ?? ''), 'direction' => $r['direction'], 'active' => (bool) $r['active'],
                'image' => $r['image'], 'desc' => (string) $r['description'], 'descEn' => (string) $r['description_en'], 'ticketPrice' => (int) $r['ticket_price'],
                'minDays' => (int) $r['min_days'], 'maxDays' => (int) $r['max_days'], 'minPax' => (int) $r['min_pax'], 'leadDays' => (int) $r['lead_days'],
                'maxHoursDay' => (float) $r['max_hours_day'], 'maxSpotsDay' => (int) $r['max_spots_day'], 'longLegHours' => (float) $r['long_leg_hours'],
                'longLegMode' => $r['long_leg_mode'], 'travelDaySpots' => (int) $r['travel_day_spots'], 'twoRegionDays' => (int) $r['two_region_days'],
                'regions' => array_map(static fn ($x) => ['id' => $x['id'], 'name' => $x['name'], 'nameEn' => $x['name_en'], 'geoCode' => (string) ($x['geo_code'] ?? '')], $regions[$r['id']] ?? []),
                'cities' => array_map(static fn ($x) => ['id' => $x['id'], 'regionId' => $x['region_id'], 'name' => $x['name'], 'nameEn' => $x['name_en'],
                    'intlAirport' => (bool) $x['intl_airport'], 'airport' => (string) $x['airport'], 'dayPrice' => (int) $x['day_price'],
                    'geoId' => isset($x['geo_id']) ? (int) $x['geo_id'] : null, 'lat' => isset($x['lat']) ? (float) $x['lat'] : null, 'lon' => isset($x['lon']) ? (float) $x['lon'] : null], $cs),
                'spots' => array_merge([], ...array_map(static fn ($c) => array_map(static fn ($x) => ['id' => $x['id'], 'cityId' => $x['city_id'], 'name' => $x['name'],
                    'nameEn' => $x['name_en'], 'hours' => (float) $x['hours'], 'price' => (int) $x['price']], $spots[$c['id']] ?? []), $cs)),
                'legs' => array_map(static fn ($x) => ['a' => $x['city_a'], 'b' => $x['city_b'], 'hours' => (float) $x['hours'], 'price' => (int) $x['price'],
                    'mode' => $x['mode'], 'modeEn' => $x['mode_en']], $legs[$r['id']] ?? []),
            ];
        }, $rows);
    }

    /** A custom trip country in one language (what visitors get). */
    private function localCustom(array $c, string $lang): array
    {
        $p   = static fn (array $x) => ['name' => self::pick($x['name'], $x['nameEn'], $lang)] + $x;
        $out = $p($c);
        $out['desc']    = self::pick($c['desc'], $c['descEn'], $lang);
        $out['regions'] = array_map($p, $c['regions']);
        $out['cities']  = array_map($p, $c['cities']);
        $out['spots']   = array_map($p, $c['spots']);
        $out['legs']    = array_map(static fn ($l) => ['mode' => self::pick($l['mode'], $l['modeEn'], $lang)] + $l, $c['legs']);
        foreach (['regions', 'cities', 'spots'] as $k) {
            $out[$k] = array_map(static function ($x) { unset($x['nameEn']); return $x; }, $out[$k]);
        }
        $out['legs'] = array_map(static function ($x) { unset($x['modeEn']); return $x; }, $out['legs']);
        unset($out['nameEn'], $out['descEn']);

        return $out;
    }

    /**
     * Owner saves one country with everything in it (regions, cities, attractions, travel times, limits). The country's old
     * regions/cities/attractions/legs are replaced in one transaction; ids sent by the panel are kept, so nothing else moves.
     */
    public function saveCustomCountry(string $id, array $in): void
    {
        self::checkId($id);
        $name = self::str($in['name'] ?? '', 80);
        if ($name === '') {
            throw new TripException('Isi nama negara dulu.');
        }
        $int   = static fn ($k, $min, $max, $def) => min($max, max($min, (int) ($in[$k] ?? $def)));
        $hours = static fn ($v, $min, $max) => is_numeric($v) && (float) $v >= $min && (float) $v <= $max ? round((float) $v, 1) : null;
        $minDays = $int('minDays', 1, self::PRIVATE_MAX_DAYS, 4);
        $maxDays = $int('maxDays', 1, self::PRIVATE_MAX_DAYS, 10);
        if ($maxDays < $minDays) {
            throw new TripException('Lama trip maksimal tidak boleh kurang dari minimal.');
        }
        $maxHours = $hours($in['maxHoursDay'] ?? 8, 1, 16);
        $longLeg  = $hours($in['longLegHours'] ?? 4, 0.5, 24);
        if ($maxHours === null) {
            throw new TripException('Batas jam per hari antara 1 dan 16 jam.');
        }
        if ($longLeg === null) {
            throw new TripException('Batas perjalanan jauh antara 0,5 dan 24 jam.');
        }
        $maxSpots = $int('maxSpotsDay', 1, 10, 4);
        $twoReg   = $int('twoRegionDays', 0, self::PRIVATE_MAX_DAYS, 7);
        if ($twoReg === 1) {
            throw new TripException('Dua wilayah: isi lama trip minimal 2 hari, atau 0 kalau selalu satu wilayah.');
        }
        $row = [
            'name' => $name, 'name_en' => self::str($in['nameEn'] ?? '', 80), 'iso2' => preg_match('/^[A-Z]{2}$/', (string) ($in['iso2'] ?? '')) ? $in['iso2'] : '', 'direction' => ($in['direction'] ?? '') === 'in' ? 'in' : 'out',
            'active' => empty($in['active']) ? 0 : 1, 'image' => self::checkImage((string) ($in['image'] ?? '')),
            'description' => self::str($in['desc'] ?? '', 2000), 'description_en' => self::str($in['descEn'] ?? '', 2000),
            'ticket_price' => max(0, (int) ($in['ticketPrice'] ?? 0)), 'min_days' => $minDays, 'max_days' => $maxDays,
            'min_pax' => $int('minPax', 1, CustomTrip::MAX_PAX, 2), 'lead_days' => $int('leadDays', 0, 365, 30),
            'max_hours_day' => $maxHours, 'max_spots_day' => $maxSpots, 'long_leg_hours' => $longLeg,
            'long_leg_mode' => ($in['longLegMode'] ?? '') === 'block' ? 'block' : 'travel',
            'travel_day_spots' => $int('travelDaySpots', 0, $maxSpots, 1), 'two_region_days' => $twoReg, 'updated_at' => date('Y-m-d H:i:s'),
        ];

        // regions, cities, attractions, travel times: ids must be valid, unique, and not belong to another country
        $taken = fn (string $table, string $col, array $ids) => $ids ? array_column(
            $this->db->table($table)->select('id')->whereIn('id', $ids)->where($col . ' !=', $id)->get()->getResultArray(), 'id') : [];
        $regions = [];
        foreach ((array) ($in['regions'] ?? []) as $r) {
            $rid = (string) ($r['id'] ?? '');
            self::checkId($rid);
            $rn = self::str($r['name'] ?? '', 120);
            if ($rn === '') {
                throw new TripException('Setiap wilayah perlu nama.');
            }
            if (isset($regions[$rid])) {
                throw new TripException('Ada wilayah ganda.');
            }
            $regions[$rid] = ['id' => $rid, 'country_id' => $id, 'position' => count($regions), 'name' => $rn, 'name_en' => self::str($r['nameEn'] ?? '', 120),
                'geo_code' => preg_match('/^[A-Z]{2}\.[\w-]{1,20}$/', (string) ($r['geoCode'] ?? '')) ? $r['geoCode'] : ''];
        }
        if (! $regions) {
            throw new TripException('Tambahkan minimal satu wilayah.');
        }
        $cities = [];
        foreach ((array) ($in['cities'] ?? []) as $c) {
            $cid = (string) ($c['id'] ?? '');
            self::checkId($cid);
            $cn = self::str($c['name'] ?? '', 120);
            if ($cn === '') {
                throw new TripException('Setiap kota perlu nama.');
            }
            if (! isset($regions[(string) ($c['regionId'] ?? '')])) {
                throw new TripException("Kota {$cn} belum masuk wilayah mana pun.");
            }
            if (isset($cities[$cid])) {
                throw new TripException('Ada kota ganda.');
            }
            $ap = strtoupper(trim((string) ($c['airport'] ?? '')));
            if ($ap !== '' && ! preg_match('/^[A-Z]{3}$/', $ap)) {
                throw new TripException("Kode bandara {$cn} harus 3 huruf, misalnya PEK.");
            }
            $cities[$cid] = ['id' => $cid, 'country_id' => $id, 'region_id' => (string) $c['regionId'], 'position' => count($cities), 'name' => $cn,
                'name_en' => self::str($c['nameEn'] ?? '', 120), 'intl_airport' => empty($c['intlAirport']) ? 0 : 1, 'airport' => $ap, 'day_price' => max(0, (int) ($c['dayPrice'] ?? 0)),
                // link to the free city list (GeoNames) and its coordinates, for the distance hint in the owner panel
                'geo_id' => isset($c['geoId']) && is_numeric($c['geoId']) && $c['geoId'] > 0 ? (int) $c['geoId'] : null,
                'lat' => self::coord($c['lat'] ?? null, 90), 'lon' => self::coord($c['lon'] ?? null, 180)];
        }
        if (! array_filter($cities, static fn ($c) => $c['intl_airport'])) {
            throw new TripException('Minimal satu kota harus punya bandara internasional, karena hari pertama dan terakhir harus di kota seperti itu.');
        }
        foreach ($regions as $r) {
            if (! array_filter($cities, static fn ($c) => $c['region_id'] === $r['id'])) {
                throw new TripException("Wilayah {$r['name']} belum punya kota.");
            }
        }
        $spots = [];
        foreach ((array) ($in['spots'] ?? []) as $sp) {
            $sid = (string) ($sp['id'] ?? '');
            self::checkId($sid);
            $sn = self::str($sp['name'] ?? '', 120);
            if ($sn === '' || ! isset($cities[(string) ($sp['cityId'] ?? '')])) {
                throw new TripException('Setiap destinasi wisata perlu nama dan kota.');
            }
            $h = $hours($sp['hours'] ?? null, 0.5, 16);
            if ($h === null) {
                throw new TripException("Lama kunjungan {$sn} antara 0,5 dan 16 jam.");
            }
            if (isset($spots[$sid])) {
                throw new TripException('Ada destinasi wisata ganda.');
            }
            $spots[$sid] = ['id' => $sid, 'city_id' => (string) $sp['cityId'], 'position' => count($spots), 'name' => $sn, 'name_en' => self::str($sp['nameEn'] ?? '', 120),
                'hours' => $h, 'price' => max(0, (int) ($sp['price'] ?? 0))];
        }
        $legs = [];
        foreach ((array) ($in['legs'] ?? []) as $l) {
            $a = (string) ($l['a'] ?? '');
            $b = (string) ($l['b'] ?? '');
            if (! isset($cities[$a], $cities[$b]) || $a === $b) {
                throw new TripException('Waktu tempuh: pilih dua kota yang berbeda.');
            }
            [$a, $b] = strcmp($a, $b) < 0 ? [$a, $b] : [$b, $a];
            $h = $hours($l['hours'] ?? null, 0.1, 48);
            if ($h === null) {
                throw new TripException("Waktu tempuh {$cities[$a]['name']} ke {$cities[$b]['name']} antara 0,1 dan 48 jam.");
            }
            if (isset($legs["{$a}|{$b}"])) {
                throw new TripException("Waktu tempuh {$cities[$a]['name']} ke {$cities[$b]['name']} diisi dua kali.");
            }
            $legs["{$a}|{$b}"] = ['country_id' => $id, 'city_a' => $a, 'city_b' => $b, 'hours' => $h, 'price' => max(0, (int) ($l['price'] ?? 0)),
                'mode' => self::str($l['mode'] ?? '', 60), 'mode_en' => self::str($l['modeEn'] ?? '', 60)];
        }
        if ($taken('ct_regions', 'country_id', array_keys($regions)) || $taken('ct_cities', 'country_id', array_keys($cities))) {
            throw new TripException('ID wilayah atau kota sudah dipakai negara lain. Muat ulang panel lalu coba lagi.');
        }
        if ($spots) {
            $other = $this->db->table('ct_spots s')->select('s.id')->join('ct_cities c', 'c.id = s.city_id')->whereIn('s.id', array_keys($spots))
                ->where('c.country_id !=', $id)->countAllResults();
            if ($other) {
                throw new TripException('ID destinasi wisata sudah dipakai negara lain. Muat ulang panel lalu coba lagi.');
            }
        }

        $this->db->transException(true)->transStart();
        $exists = $this->db->table('ct_countries')->where('id', $id)->countAllResults() > 0;
        if ($exists) {
            $this->db->table('ct_countries')->where('id', $id)->update($row);
        } else {
            $max = (int) ($this->db->table('ct_countries')->selectMax('position')->get()->getRow()->position ?? 0);
            $this->db->table('ct_countries')->insert($row + ['id' => $id, 'position' => $max + 1, 'created_at' => date('Y-m-d H:i:s')]);
        }
        $this->clearCustomCountry($id);
        $this->db->table('ct_regions')->insertBatch(array_values($regions));
        $this->db->table('ct_cities')->insertBatch(array_values($cities));
        if ($spots) {
            $this->db->table('ct_spots')->insertBatch(array_values($spots));
        }
        if ($legs) {
            $this->db->table('ct_legs')->insertBatch(array_values($legs));
        }
        $this->db->transComplete();
    }

    private static function coord($v, int $max): ?float
    {
        return is_numeric($v) && abs((float) $v) <= $max ? round((float) $v, 5) : null;
    }

    /** Removes the regions, cities, attractions and travel times of one country (children first, so no foreign key is in the way). */
    private function clearCustomCountry(string $id): void
    {
        $this->db->table('ct_legs')->where('country_id', $id)->delete();
        $cityIds = array_column($this->db->table('ct_cities')->select('id')->where('country_id', $id)->get()->getResultArray(), 'id');
        if ($cityIds) {
            $this->db->table('ct_spots')->whereIn('city_id', $cityIds)->delete();
        }
        $this->db->table('ct_cities')->where('country_id', $id)->delete();
        $this->db->table('ct_regions')->where('country_id', $id)->delete();
    }

    /** Requests already made keep their own copy of the itinerary, so a country can go at any time. */
    public function deleteCustomCountry(string $id): void
    {
        $this->db->transException(true)->transStart();
        $this->clearCustomCountry($id);
        $this->db->table('ct_countries')->where('id', $id)->delete();
        $this->db->transComplete();
    }

    /** Loads the sample custom trip countries (China, South Korea) from custom-trip-data.json, replacing countries with the same id. */
    public function loadCustomDemo(): void
    {
        $data = json_decode(file_get_contents(APPPATH . 'Database/Seeds/custom-trip-data.json'), true);
        foreach ($data['countries'] as $c) {
            $this->saveCustomCountry($c['id'], $c);
        }
    }

    public function deleteDestination(string $id): void
    {
        $d    = $this->db->table('destinations')->where('id', $id)->get()->getRowArray();
        $used = $this->db->table('package_destinations')->where('destination_id', $id)->countAllResults();
        if ($d && $used) {
            throw new TripException("{$d['name']} masih dipakai di {$used} paket. Lepas dulu dari paket itu.", 409);
        }
        $this->db->table('destinations')->where('id', $id)->delete();
    }

    /**
     * Owner approves a custom trip request with its final price: the customer can then pay it through Midtrans.
     * Allowed while nothing is paid (request or awaiting payment); a new price also drops an unused Snap token,
     * because Midtrans keeps the old amount on it.
     */
    public function setPrivatePrice(string $id, int $total): void
    {
        if ($total < 10000 || $total > 10_000_000_000) {
            throw new TripException('Isi harga final antara Rp 10.000 dan Rp 10 miliar.');
        }
        $this->db->transException(true)->transStart();
        try {
            $b = $this->db->query('SELECT * FROM bookings WHERE id = ? FOR UPDATE', [$id])->getRowArray();
            if (! $b) {
                throw new TripException('Pesanan tidak ditemukan.', 404);
            }
            if ($b['kind'] !== 'private' || ! in_array($b['status'], self::CANCELLABLE, true) || $b['paid_at']) {
                throw new TripException('Harga final hanya untuk private trip yang belum dibayar.', 409);
            }
            $this->checkPrivateStillFree($b);
            $now = date('Y-m-d H:i:s');
            $this->db->table('bookings')->where('id', $id)->update(['total' => $total, 'dp_amount' => $total, 'status' => 'menunggu_pembayaran',
                'expires_at' => date('Y-m-d H:i:s', time() + $this->settings()['payExpiryHours'] * 3600), 'pay_token' => null, 'pay_token_until' => null, 'updated_at' => $now]);
            $this->db->transComplete();
        } catch (TripException $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Before the owner approves a private trip of a package: the date must still be free (another group may have been
     * approved for the same days since the request came in). Custom trips have no package and are not checked here.
     */
    private function checkPrivateStillFree(array $b): void
    {
        $q = json_decode($b['quote'] ?: '{}', true) ?: [];
        if (empty($q['private']) || ! $b['package_id']) {
            return;
        }
        $row = $this->db->query('SELECT * FROM packages WHERE id = ? FOR UPDATE', [$b['package_id']])->getRowArray(); // one approval at a time per package
        if (! $row) {
            return;
        }
        $pkg = ['days' => (int) ($q['days'] ?? $row['days']), 'private' => PrivateTrip::cfg($row['private_cfg'])];
        $max = $pkg['private']['groups'];
        helper('trip');
        if ($max > 0 && PrivateTrip::taken($pkg, $b['date'], $this->privateBusy($b['package_id'], $b['id'])) >= $max) {
            throw new TripException('Tanggal ' . tanggal($b['date']) . ' sudah terisi rombongan private lain yang disetujui untuk paket ini (batas ' . $max
                . ' rombongan sekaligus). Tolak permintaan ini atau ubah batasnya di menu Private trip.', 409);
        }
    }

    /** Owner turns down a custom trip or private trip request that is not paid; the reason is shown to the customer on the booking page. */
    public function rejectRequest(string $id, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new TripException('Tulis alasan penolakan (maksimal 500 huruf). Alasan ini tampil ke customer.');
        }
        $this->db->transException(true)->transStart();
        try {
            $b = $this->db->query('SELECT * FROM bookings WHERE id = ? FOR UPDATE', [$id])->getRowArray();
            if (! $b) {
                throw new TripException('Pesanan tidak ditemukan.', 404);
            }
            if ($b['kind'] !== 'private' || ! in_array($b['status'], self::CANCELLABLE, true) || $b['paid_at']) {
                throw new TripException('Hanya permintaan custom trip atau private trip yang belum dibayar yang bisa ditolak.', 409);
            }
            $this->db->table('bookings')->where('id', $id)->update(['status' => 'dibatalkan', 'owner_note' => $reason, 'pay_token' => null, 'pay_token_until' => null,
                'updated_at' => date('Y-m-d H:i:s')]);
            $this->db->transComplete();
        } catch (TripException $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function setBookingStatus(string $id, string $status): void
    {
        if (! in_array($status, self::STATUS, true)) {
            throw new TripException('Status tidak dikenal.');
        }
        $this->db->transException(true)->transStart();
        try {
            $b = $this->db->query('SELECT * FROM bookings WHERE id = ? FOR UPDATE', [$id])->getRowArray();
            if (! $b) {
                throw new TripException('Pesanan tidak ditemukan.', 404);
            }
            $this->moveSeats($b, $status);
            $data = ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')];
            // Owner re-opens an unpaid booking: give the customer a fresh payment deadline so it does not expire again at once.
            if ($status === 'menunggu_pembayaran' && $b['status'] !== $status) {
                $data['expires_at'] = date('Y-m-d H:i:s', time() + $this->settings()['payExpiryHours'] * 3600);
            }
            $this->db->table('bookings')->where('id', $id)->update($data);
            $this->db->transComplete();
        } catch (TripException $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function saveSettings(array $in): void
    {
        $email = trim((string) ($in['email'] ?? ''));
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new TripException('Email admin tidak valid.');
        }
        $channel = (string) ($in['notifyChannel'] ?? 'off');
        if (! in_array($channel, Notify::CHANNELS, true)) {
            throw new TripException('Saluran notifikasi tidak dikenal.');
        }
        $notifyChat = trim((string) ($in['notifyChat'] ?? ''));
        if ($notifyChat !== '' && ! preg_match('/^(-?\d{5,20}|@[A-Za-z][A-Za-z0-9_]{4,31})$/', $notifyChat)) {
            throw new TripException('Chat ID Telegram berupa angka (grup diawali tanda minus) atau @namakanal.');
        }
        $notifyEmail = trim((string) ($in['notifyEmail'] ?? ''));
        if ($notifyEmail !== '' && ! filter_var($notifyEmail, FILTER_VALIDATE_EMAIL)) {
            throw new TripException('Email untuk notifikasi tidak valid.');
        }
        $phone = trim((string) ($in['phone'] ?? ''));
        if ($phone !== '' && ! preg_match('/^\+?[0-9][0-9 ()-]{5,24}$/', $phone)) {
            throw new TripException('Nomor telepon hanya boleh berisi angka, spasi, tanda + dan -.');
        }
        $vals = [
            'brand' => mb_substr(trim((string) ($in['brand'] ?? '')), 0, 60) ?: 'Jelajah Awan',
            'whatsapp' => mb_substr(trim((string) ($in['whatsapp'] ?? '')), 0, 30), 'email' => $email,
            'payExpiryHours' => (string) min(720, max(1, (int) ($in['payExpiryHours'] ?? 24))),
            'notifyChannel' => $channel, 'notifyChat' => $notifyChat, 'notifyEmail' => $notifyEmail,
            'phone' => $phone, 'privateHero' => self::checkImage(trim((string) ($in['privateHero'] ?? ''))),
            'instagram' => self::social((string) ($in['instagram'] ?? ''), 'Instagram', 'https://www.instagram.com/{h}/', ['instagram.com']),
            'tiktok' => self::social((string) ($in['tiktok'] ?? ''), 'TikTok', 'https://www.tiktok.com/@{h}', ['tiktok.com']),
            'facebook' => self::social((string) ($in['facebook'] ?? ''), 'Facebook', 'https://www.facebook.com/{h}', ['facebook.com', 'fb.com']),
            'youtube' => self::social((string) ($in['youtube'] ?? ''), 'YouTube', 'https://www.youtube.com/@{h}', ['youtube.com', 'youtu.be']),
        ];
        foreach ($vals as $k => $v) {
            $this->db->table('settings')->replace(['k' => $k, 'v' => $v]);
        }
    }

    public function savePromo(string $code, array $in): void
    {
        $code = strtoupper(trim($code));
        if (! preg_match('/^[A-Z0-9]{3,30}$/', $code)) {
            throw new TripException('Kode promo 3 sampai 30 huruf atau angka, tanpa spasi.');
        }
        $kind  = ($in['kind'] ?? '') === 'fixed' ? 'fixed' : 'percent';
        $value = max(0, (int) ($in['value'] ?? 0));
        if ($value < 1 || ($kind === 'percent' && $value > 100)) {
            throw new TripException($kind === 'percent' ? 'Diskon persen harus 1 sampai 100.' : 'Isi nominal diskon.');
        }
        $until = (string) ($in['validUntil'] ?? '');
        if ($until !== '' && ! self::validDate($until)) {
            throw new TripException('Tanggal berlaku tidak valid.');
        }
        $quota = ($in['quota'] ?? '') === '' || $in['quota'] === null ? null : max(1, (int) $in['quota']);
        $row   = ['kind' => $kind, 'value' => $value, 'valid_until' => $until ?: null, 'quota' => $quota, 'active' => empty($in['active']) ? 0 : 1];
        if ($this->db->table('promos')->where('code', $code)->countAllResults() > 0) {
            $this->db->table('promos')->where('code', $code)->update($row);
        } else {
            $this->db->table('promos')->insert($row + ['code' => $code, 'created_at' => date('Y-m-d H:i:s')]);
        }
    }

    public function deletePromo(string $code): void
    {
        $this->db->table('promos')->where('code', strtoupper($code))->delete();
    }

    public function setWaitStatus(int $id, string $status): void
    {
        $this->db->table('waitlist')->where('id', $id)->update(['status' => $status === 'dihubungi' ? 'dihubungi' : 'baru']);
    }

    public function deleteWait(int $id): void
    {
        $this->db->table('waitlist')->where('id', $id)->delete();
    }

    public function setReviewApproved(int $id, bool $ok): void
    {
        $this->db->table('reviews')->where('id', $id)->update(['approved' => $ok ? 1 : 0]);
    }

    public function deleteReview(int $id): void
    {
        $this->db->table('reviews')->where('id', $id)->delete();
    }

    /** Wipe catalog, bookings and related data, and load the sample data again (users are kept). */
    public function resetDemo(): void
    {
        $data = json_decode(file_get_contents(APPPATH . 'Database/Seeds/demo-data.json'), true);
        $this->db->transException(true)->transStart();
        foreach (['reviews', 'waitlist', 'participants', 'promos', 'bookings', 'departures', 'package_destinations', 'packages', 'destinations', 'settings',
            'ct_legs', 'ct_spots', 'ct_cities', 'ct_regions', 'ct_countries'] as $t) {
            $this->db->table($t)->emptyTable();
        }
        foreach ($data['settings'] as $k => $v) {
            $this->db->table('settings')->insert(['k' => $k, 'v' => is_bool($v) ? ($v ? '1' : '0') : (string) $v]);
        }
        foreach ($data['destinations'] as $d) {
            $this->saveDestination($d['id'], $d);
        }
        foreach (array_reverse($data['packages']) as $p) {
            $this->savePackage($p['id'], $p);
        }
        foreach ($data['promos'] ?? [] as $p) {
            $this->savePromo($p['code'], $p);
        }
        $this->loadCustomDemo();
        $this->db->transComplete();
    }

    // ---------- helpers ----------

    public static function newId(string $prefix): string
    {
        return $prefix . '-' . bin2hex(random_bytes(4));
    }

    public static function checkId(string $id): void
    {
        if (! preg_match(self::ID_RE, $id)) {
            throw new TripException('ID tidak valid.');
        }
    }

    /** Only bundled photos (img/...) or files uploaded through the panel (uploads/...). */
    private static function checkImage(string $src): string
    {
        if ($src === '' || preg_match('#^(img|uploads)/[A-Za-z0-9/_.-]+$#', $src) && ! str_contains($src, '..')) {
            return $src;
        }
        throw new TripException('Alamat gambar tidak valid. Unggah ulang fotonya.');
    }

    /**
     * Social profile as a full https link: the owner may type "@akun", "akun" or paste a link, which must point to
     * that platform (so the footer can never link to another site or a javascript: URL). '' = not shown.
     */
    private static function social(string $v, string $label, string $pattern, array $hosts): string
    {
        $v = trim($v);
        if ($v === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $v)) {
            $host = strtolower((string) parse_url($v, PHP_URL_HOST));
            foreach ($hosts as $h) {
                if (($host === $h || str_ends_with($host, '.' . $h)) && strlen($v) <= 255) {
                    return 'https://' . substr($v, strpos($v, '://') + 3);
                }
            }
            throw new TripException("Link {$label} harus alamat {$hosts[0]}, atau tulis nama akunnya saja.");
        }
        $handle = ltrim($v, '@');
        if (! preg_match('/^[A-Za-z0-9._-]{1,60}$/', $handle)) {
            throw new TripException("Nama akun {$label} tidak valid. Contoh: @jelajahawan.");
        }

        return str_replace('{h}', $handle, $pattern);
    }

    private static function str($v, int $max): string
    {
        return mb_substr(trim((string) $v), 0, $max);
    }

    private static function lines($v): array
    {
        $v = is_array($v) ? $v : explode("\n", (string) $v);

        return array_values(array_filter(array_map(static fn ($x) => mb_substr(trim((string) $x), 0, 255), $v), 'strlen'));
    }

    public static function validDate(string $s): bool
    {
        $d = \DateTime::createFromFormat('!Y-m-d', $s);

        return $d && $d->format('Y-m-d') === $s;
    }
}
