<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;

/** What a customer keeps in the account area: profile photo, favourite trips and saved travellers. */
class CustomerData
{
    public const MAX_TRAVELERS = 30;
    private const PHOTO_PX     = 320;

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    // ---------- photo ----------

    /** Square crop of the upload, resized and re-encoded as JPEG (so nothing but pixels is kept); the old photo is deleted. */
    public function setPhoto(int $id, ?UploadedFile $file): string
    {
        if (! $file || ! $file->isValid() || $file->getSize() > 5 * 1024 * 1024) {
            throw new TripException(lang('Site.photoBad'));
        }
        $info = @getimagesize($file->getTempName());
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] * $info[1] > 40_000_000) {
            throw new TripException(lang('Site.photoBad'));
        }
        $src = @imagecreatefromstring((string) file_get_contents($file->getTempName()));
        if (! $src) {
            throw new TripException(lang('Site.photoBad'));
        }
        $side = min($info[0], $info[1]);
        $out  = imagecreatetruecolor(self::PHOTO_PX, self::PHOTO_PX);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // flatten transparency onto white
        imagecopyresampled($out, $src, 0, 0, intdiv($info[0] - $side, 2), intdiv($info[1] - $side, 2), self::PHOTO_PX, self::PHOTO_PX, $side, $side);
        $dir = FCPATH . 'uploads/avatars';
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $rel = 'uploads/avatars/' . $id . '-' . bin2hex(random_bytes(6)) . '.jpg';
        imagejpeg($out, FCPATH . $rel, 85);
        $this->dropPhotoFile($id);
        $this->db->table('customers')->where('id', $id)->update(['photo' => $rel, 'updated_at' => date('Y-m-d H:i:s')]);

        return $rel;
    }

    public function removePhoto(int $id): void
    {
        $this->dropPhotoFile($id);
        $this->db->table('customers')->where('id', $id)->update(['photo' => null, 'updated_at' => date('Y-m-d H:i:s')]);
    }

    private function dropPhotoFile(int $id): void
    {
        $old = (string) ($this->db->table('customers')->select('photo')->where('id', $id)->get()->getRow()->photo ?? '');
        if (preg_match('#^uploads/avatars/[A-Za-z0-9._-]+$#', $old) && is_file(FCPATH . $old)) {
            @unlink(FCPATH . $old);
        }
    }

    // ---------- favourite trips ----------

    public function setFavorite(int $id, string $packageId, bool $on): void
    {
        if ($on) {
            if (! (new Trips($this->db))->packages(true, $packageId)) {
                throw new TripException(lang('Site.pkgNotFound'), 404);
            }
            $this->db->query('INSERT IGNORE INTO favorites (customer_id, package_id, created_at) VALUES (?, ?, ?)', [$id, $packageId, date('Y-m-d H:i:s')]);
        } else {
            $this->db->table('favorites')->where(['customer_id' => $id, 'package_id' => $packageId])->delete();
        }
    }

    /** Package ids, newest favourite first. */
    public function favoriteIds(int $id): array
    {
        return array_column($this->db->table('favorites')->where('customer_id', $id)->orderBy('created_at', 'DESC')->get()->getResultArray(), 'package_id');
    }

    // ---------- saved travellers ----------

    /** $mask: show only the end of the passport number (lists); false gives the full number (filling a booking form for its owner). */
    public function travelers(int $id, bool $mask = true): array
    {
        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'name' => $r['full_name'], 'passport' => $mask ? '•••' . substr($r['passport_no'], -3) : $r['passport_no'],
            'passportExpiry' => $r['passport_expiry'], 'birthDate' => $r['birth_date']],
            $this->db->table('saved_travelers')->where('customer_id', $id)->orderBy('full_name')->get()->getResultArray());
    }

    /**
     * Adds or edits a saved traveller. An empty passport on an edit keeps the saved number. Adding a passport number that is
     * already saved updates that traveller instead of failing.
     */
    public function saveTraveler(int $customerId, ?int $travelerId, array $in): array
    {
        $name = trim((string) ($in['name'] ?? ''));
        $pass = strtoupper(preg_replace('/\s+/', '', (string) ($in['passport'] ?? '')));
        $exp  = (string) ($in['passportExpiry'] ?? '');
        $born = (string) ($in['birthDate'] ?? '');
        $old  = $travelerId ? $this->db->table('saved_travelers')->where(['id' => $travelerId, 'customer_id' => $customerId])->get()->getRowArray() : null;
        if ($travelerId && ! $old) {
            throw new TripException(lang('Site.travelerNotFound'), 404);
        }
        if ($pass === '' && $old) {
            $pass = $old['passport_no'];
        }
        if ($name === '' || mb_strlen($name) > 120) {
            throw new TripException(lang('Site.partNameErr', [1]));
        }
        if (! preg_match('/^[A-Z0-9]{6,20}$/', $pass)) {
            throw new TripException(lang('Site.partPassportErr', [1]));
        }
        if (! Trips::validDate($exp) || ! Trips::validDate($born) || $born >= date('Y-m-d')) {
            throw new TripException(lang('Site.partDatesErr', [1]));
        }
        $now = date('Y-m-d H:i:s');
        $row = ['full_name' => $name, 'passport_no' => $pass, 'passport_expiry' => $exp, 'birth_date' => $born, 'updated_at' => $now];
        if ($old) {
            $dup = $this->db->table('saved_travelers')->where(['customer_id' => $customerId, 'passport_no' => $pass])->where('id !=', $old['id'])->countAllResults();
            if ($dup) {
                throw new TripException(lang('Site.travelerDup'), 409);
            }
            $this->db->table('saved_travelers')->where('id', $old['id'])->update($row);
        } else {
            if ($this->db->table('saved_travelers')->where('customer_id', $customerId)->countAllResults() >= self::MAX_TRAVELERS
                && ! $this->db->table('saved_travelers')->where(['customer_id' => $customerId, 'passport_no' => $pass])->countAllResults()) {
                throw new TripException(lang('Site.travelerMax', [self::MAX_TRAVELERS]));
            }
            $this->db->query('INSERT INTO saved_travelers (customer_id, full_name, passport_no, passport_expiry, birth_date, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), passport_expiry = VALUES(passport_expiry), birth_date = VALUES(birth_date), updated_at = VALUES(updated_at)',
                [$customerId, $name, $pass, $exp, $born, $now, $now]);
        }

        return $this->travelers($customerId);
    }

    public function deleteTraveler(int $customerId, int $travelerId): array
    {
        $this->db->table('saved_travelers')->where(['id' => $travelerId, 'customer_id' => $customerId])->delete();

        return $this->travelers($customerId);
    }
}
