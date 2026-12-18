<?php

namespace App\Libraries;

/** A line in audit_log for every owner login (also failed ones) and every owner action that changes money, prices, content or access. */
class Audit
{
    public static function log(string $action, string $target = '', array $detail = [], ?string $actor = null): void
    {
        try {
            db_connect()->table('audit_log')->insert([
                'at' => date('Y-m-d H:i:s'), 'actor' => mb_substr($actor ?? (string) session('owner_email'), 0, 160), 'ip' => service('request')->getIPAddress(),
                'action' => mb_substr($action, 0, 40), 'target' => mb_substr($target, 0, 120), 'detail' => $detail ? json_encode($detail, JSON_UNESCAPED_UNICODE) : null,
            ]);
        } catch (\Throwable $e) {
            log_message('error', '[audit] could not write {a}: {m}', ['a' => $action, 'm' => $e->getMessage()]); // never block the owner's action
        }
    }
}
