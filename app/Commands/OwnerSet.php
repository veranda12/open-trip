<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** Create the owner login, or change its password. */
class OwnerSet extends BaseCommand
{
    protected $group       = 'App';
    protected $name        = 'owner:set';
    protected $description = 'Buat akun owner atau ganti password-nya.';
    protected $usage       = 'owner:set <email> [password]';

    public function run(array $params)
    {
        $email = strtolower(trim($params[0] ?? ''));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            CLI::error('Pakai: php spark owner:set email@contoh.com [password]');

            return EXIT_USER_INPUT;
        }
        $password = $params[1] ?? CLI::prompt('Password (min. 12 karakter)', null, 'required');
        if (strlen($password) < 12) {
            CLI::error('Password minimal 12 karakter.');

            return EXIT_USER_INPUT;
        }
        $db   = db_connect();
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($db->table('users')->where('email', $email)->countAllResults() > 0) {
            $db->table('users')->where('email', $email)->update(['password_hash' => $hash]);
            CLI::write("Password owner {$email} diganti.", 'green');
        } else {
            $db->table('users')->insert(['email' => $email, 'password_hash' => $hash, 'created_at' => date('Y-m-d H:i:s')]);
            CLI::write("Akun owner {$email} dibuat.", 'green');
        }

        return EXIT_SUCCESS;
    }
}
