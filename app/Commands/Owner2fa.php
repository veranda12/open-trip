<?php

namespace App\Commands;

use App\Libraries\Totp;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** Turn on (or off) the authenticator-app code at owner login. */
class Owner2fa extends BaseCommand
{
    protected $group       = 'App';
    protected $name        = 'owner:2fa';
    protected $description = 'Pasang kode autentikator (Google Authenticator, Authy, dll.) untuk login owner, atau matikan dengan --off.';
    protected $usage       = 'owner:2fa <email> [--off]';

    public function run(array $params)
    {
        $email = strtolower(trim($params[0] ?? ''));
        $db    = db_connect();
        $user  = $email === '' ? null : $db->table('users')->where('email', $email)->get()->getRowArray();
        if (! $user) {
            CLI::error('Akun owner tidak ditemukan. Pakai: php spark owner:2fa email@contoh.com');

            return EXIT_USER_INPUT;
        }
        if (array_key_exists('off', $params) || CLI::getOption('off') !== null) {
            $db->table('users')->where('id', $user['id'])->update(['totp_secret' => null, 'totp_last' => null]);
            CLI::write("Kode autentikator owner {$email} dimatikan.", 'yellow');

            return EXIT_SUCCESS;
        }
        $secret = Totp::newSecret();
        $uri    = Totp::uri($secret, $email, 'Panel owner');
        CLI::write('Buka aplikasi autentikator di HP, pilih tambah akun, lalu pindai kode ini (atau ketik kuncinya):', 'green');
        CLI::newLine();
        CLI::write(self::qrText($uri));
        CLI::write('Kunci: ' . trim(chunk_split($secret, 4, ' ')));
        CLI::newLine();
        $code = CLI::prompt('Ketik kode 6 angka yang muncul di aplikasi untuk memastikan', null, 'required');
        $step = Totp::verify($secret, $code);
        if ($step === null) {
            CLI::error('Kode tidak cocok. Tidak ada yang diubah. Coba lagi.');

            return EXIT_ERROR;
        }
        $db->table('users')->where('id', $user['id'])->update(['totp_secret' => $secret, 'totp_last' => $step]);
        CLI::write("Selesai. Mulai sekarang login owner {$email} meminta kode dari aplikasi. Simpan kunci di atas di tempat aman sebagai cadangan.", 'green');

        return EXIT_SUCCESS;
    }

    /** The QR code as terminal text, two matrix rows per line with half-block characters, with a white border so phones can scan it. */
    private static function qrText(string $text): string
    {
        $m    = (new QRCode(new QROptions(['eccLevel' => EccLevel::M])))->addByteSegment($text)->getQRMatrix();
        $n    = $m->getSize();
        $dark = static fn (int $x, int $y) => $x >= 0 && $y >= 0 && $x < $n && $y < $n && $m->check($x, $y);
        $out  = [];
        for ($y = -2; $y < $n + 2; $y += 2) {
            $line = '';
            for ($x = -2; $x < $n + 2; $x++) {
                $top = $dark($x, $y);
                $bot = $dark($x, $y + 1);
                // black text on a white background: inverted, so a dark module is a blank and a light one is a block
                $line .= $top ? ($bot ? ' ' : '▄') : ($bot ? '▀' : '█');
            }
            $out[] = $line;
        }

        return implode("
", $out);
    }
}
