<?php
/**
 * Email "tagihan private trip": logo header, official wording, the order number, the details, and a button to the payment page.
 * Inline styles and tables only (mail clients ignore <style> and modern layout). Texts come from app/Language/<lang>/Site.php (mail*).
 * @var string $brand $lang $name $code $email $dests $start $total $deadline $link $logo $subject  @var int|null $days  @var int $pax  @var string[] $contact
 */
$L = static fn (string $k, array $a = []) => lang('Site.' . $k, $a, $lang);
$h = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$font = "font-family:Arial,'Helvetica Neue',Helvetica,sans-serif;";
$row  = static fn (string $k, string $v, bool $strong = false) => $v === '' ? '' : '<tr><td style="padding:9px 0;border-bottom:1px solid #dfe6f6;color:#5d7282;font-size:14px;width:38%;vertical-align:top">' . $k . '</td><td style="padding:9px 0;border-bottom:1px solid #dfe6f6;color:#0b2233;font-size:14px;' . ($strong ? 'font-weight:bold;' : '') . 'vertical-align:top">' . $v . '</td></tr>';
?><!doctype html>
<html lang="<?= $h($lang) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><title><?= $h($subject) ?></title></head>
<body style="margin:0;padding:0;background:#eef3fb;<?= $font ?>">
<div style="display:none;max-height:0;overflow:hidden;opacity:0"><?= $h($L('mailBillPreheader', [$code])) ?></div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef3fb"><tr><td align="center" style="padding:24px 12px">
  <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px">
    <tr><td style="border-radius:14px 14px 0 0;overflow:hidden">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td width="70%" height="6" style="background:#1f4fd1;font-size:0;line-height:0">&nbsp;</td><td height="6" style="background:#ff9d2e;font-size:0;line-height:0">&nbsp;</td></tr></table>
    </td></tr>
    <tr><td style="background:#ffffff;padding:22px 28px 18px;border-left:1px solid #d5dff3;border-right:1px solid #d5dff3">
      <table role="presentation" cellpadding="0" cellspacing="0"><tr>
        <td style="vertical-align:middle"><img src="<?= $h($logo) ?>" width="48" height="48" alt="<?= $h($brand) ?>" style="display:block;border:0;border-radius:10px"></td>
        <td style="vertical-align:middle;padding-left:12px;color:#1f4fd1;font-size:22px;font-weight:bold;letter-spacing:1px;<?= $font ?>"><?= $h($brand) ?></td>
      </tr></table>
    </td></tr>
    <tr><td style="background:#f4f7fd;padding:30px 28px 8px;border-left:1px solid #d5dff3;border-right:1px solid #d5dff3;border-top:1px solid #e3eafa">
      <p style="margin:0 0 6px;color:#1f4fd1;font-size:12px;font-weight:bold;letter-spacing:1.5px;text-transform:uppercase"><?= $h($L('mailBillTitle')) ?></p>
      <h1 style="margin:0 0 16px;color:#0b2233;font-size:24px;line-height:1.25"><?= $h($L('mailHello', [$name])) ?></h1>
      <p style="margin:0 0 20px;color:#34495a;font-size:15px;line-height:1.6"><?= $h($L('mailBillIntro', [$brand])) ?></p>

      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ffffff;border:1px solid #c9d6f5;border-left:4px solid #1f4fd1;border-radius:10px"><tr><td style="padding:16px 18px">
        <div style="color:#5d7282;font-size:12px;letter-spacing:1px;text-transform:uppercase"><?= $h($L('mailOrderNo')) ?></div>
        <div style="color:#0b2233;font-size:26px;font-weight:bold;letter-spacing:2px;padding-top:2px"><?= $h($code) ?></div>
      </td></tr></table>

      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:18px">
        <?= $row($h($L('mailDest')), $h($dests)) ?>
        <?= $row($h($L('mailStart')), $h($start)) ?>
        <?= $row($h($L('mailGroup')), $h($L('mailGroupVal', [$days ?? '-', $pax]))) ?>
        <?= $row($h($L('mailTotal')), $h($total), true) ?>
        <?= $row($h($L('mailDeadline')), $h($deadline)) ?>
      </table>

      <table role="presentation" cellpadding="0" cellspacing="0" style="margin:26px 0 6px"><tr><td style="background:#ffd23f;border-radius:10px">
        <a href="<?= $h($link) ?>" style="display:inline-block;padding:15px 30px;color:#0b2233;font-size:16px;font-weight:bold;text-decoration:none;<?= $font ?>"><?= $h($L('mailBtn')) ?> &rarr;</a>
      </td></tr></table>
      <p style="margin:12px 0 4px;color:#34495a;font-size:13px;line-height:1.6"><?= $h($L('mailLoginNote', [$email])) ?></p>
      <p style="margin:0 0 22px;color:#5d7282;font-size:12px;line-height:1.6"><?= $h($L('mailLinkFallback')) ?><br><a href="<?= $h($link) ?>" style="color:#1f4fd1;word-break:break-all"><?= $h($link) ?></a></p>

      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fff8de;border-radius:10px"><tr><td style="padding:13px 16px;color:#5a4a00;font-size:13px;line-height:1.55">
        <?= $h($L('mailSecurity', [$brand])) ?>
      </td></tr></table>

      <p style="margin:24px 0 0;color:#34495a;font-size:15px;line-height:1.6"><?= $h($L('mailRegards')) ?><br><strong style="color:#0b2233"><?= $h($L('mailTeam', [$brand])) ?></strong></p>
    </td></tr>
    <tr><td style="background:#f4f7fd;padding:6px 28px 26px;border-left:1px solid #d5dff3;border-right:1px solid #d5dff3;border-bottom:1px solid #d5dff3;border-radius:0 0 14px 14px">
      <div style="border-top:1px solid #dfe6f6;padding-top:16px;color:#6b7d8a;font-size:12px;line-height:1.6">
        <?php if ($contact): ?><?= $h($L('mailHelp', [implode(' · ', $contact)])) ?><br><?php endif ?>
        <?= $h($L('mailAuto')) ?>
      </div>
    </td></tr>
    <tr><td align="center" style="padding:16px 8px;color:#8a9aa5;font-size:11px">&copy; <?= date('Y') ?> <?= $h($brand) ?></td></tr>
  </table>
</td></tr></table>
</body></html>
