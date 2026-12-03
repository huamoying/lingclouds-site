<?php
declare(strict_types=1);

/**
 * 极简 SMTP 客户端（465 SSL，AUTH LOGIN）
 * 返回 [bool $ok, string $error]
 */
function send_mail(string $to, string $subject, string $html): array
{
    $fp = @stream_socket_client(
        'ssl://' . SMTP_HOST . ':' . SMTP_PORT,
        $errno,
        $errstr,
        20,
        STREAM_CLIENT_CONNECT
    );
    if (!$fp) {
        return [false, "连接失败: $errstr ($errno)"];
    }
    stream_set_timeout($fp, 20);
    $read = function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $data;
    };
    $cmd = function (string $c, array $expect = [250]) use ($fp, $read): array {
        fwrite($fp, $c . "\r\n");
        $resp = $read();
        $code = (int)substr(trim($resp), 0, 3);
        return [in_array($code, $expect, true), $resp];
    };

    $banner = $read();
    if ((int)substr(trim($banner), 0, 3) !== 220) {
        fclose($fp);
        return [false, '问候失败: ' . trim($banner)];
    }

    $cmd('EHLO ' . (gethostname() ?: 'lingclouds'));
    [$ok, $r] = $cmd('AUTH LOGIN', [334]);
    if (!$ok) {
        fclose($fp);
        return [false, 'AUTH 失败: ' . trim($r)];
    }
    [$ok, $r] = $cmd(base64_encode(SMTP_USER), [334]);
    if (!$ok) {
        fclose($fp);
        return [false, '账号被拒: ' . trim($r)];
    }
    [$ok, $r] = $cmd(base64_encode(SMTP_PASS), [235]);
    if (!$ok) {
        fclose($fp);
        return [false, '密码被拒: ' . trim($r)];
    }

    [$ok, $r] = $cmd('MAIL FROM:<' . SMTP_FROM . '>', [250]);
    if (!$ok) {
        fclose($fp);
        return [false, 'MAIL FROM 失败: ' . trim($r)];
    }
    [$ok, $r] = $cmd('RCPT TO:<' . $to . '>', [250, 251]);
    if (!$ok) {
        fclose($fp);
        return [false, '收件人无效: ' . trim($r)];
    }
    [$ok, $r] = $cmd('DATA', [354]);
    if (!$ok) {
        fclose($fp);
        return [false, 'DATA 失败: ' . trim($r)];
    }

    $subjectEnc = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $fromEnc = '=?UTF-8?B?' . base64_encode(SMTP_FROM_NAME) . '?=';
    $bodyB64 = chunk_split(base64_encode($html), 76, "\r\n");

    $headers = "From: {$fromEnc} <" . SMTP_FROM . ">\r\n"
        . "To: <{$to}>\r\n"
        . "Subject: {$subjectEnc}\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n"
        . "Date: " . date('r') . "\r\n"
        . "Message-ID: <" . bin2hex(random_bytes(8)) . '@' . SITE_HOST . ">\r\n";

    fwrite($fp, $headers . "\r\n" . $bodyB64 . "\r\n.\r\n");
    $resp = $read();
    $sent = (int)substr(trim($resp), 0, 3) === 250;
    $cmd('QUIT', [221]);
    fclose($fp);

    return $sent ? [true, ''] : [false, '发送被拒: ' . trim($resp)];
}

/**
 * 动态验证码邮件（凌云科技终端有限公司统一格式）
 * $device 登录设备，$timeStr 登录时间，$loc 登录地点，$account 账号（已打码）
 */
function code_mail_html(string $code, string $device, string $timeStr, string $loc, string $account): string
{
    $codeSpaced = implode(' ', str_split($code));
    return '<div style="font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Helvetica,Arial,\'PingFang SC\',\'Microsoft YaHei\',sans-serif;max-width:560px;margin:0 auto;padding:26px;background:#0f1116;border-radius:16px;color:#e8ebf0">'
        . '<div style="border-bottom:1px solid #242835;padding-bottom:14px;margin-bottom:18px">'
        . '<h2 style="margin:0;font-size:18px;color:#ff2d55;letter-spacing:.5px">凌云科技终端有限公司</h2>'
        . '<p style="margin:4px 0 0;font-size:12px;color:#8b93a4">动态验证码 · 账号安全中心</p>'
        . '</div>'
        . '<p style="margin:0 0 14px;font-size:14px;line-height:1.9">【凌云科技】尊敬的用户您好！您正在通过 <b style="color:#fff">' . e($device) . '</b> 登录 <b style="color:#fff">[' . e($account) . ']</b> 账号，为了保护您的账号安全，我们使用了动态验证码验证您是否为本人，您本次的动态验证码为：</p>'
        . '<div style="background:#171a23;border:1px solid #2a2f3d;border-radius:12px;padding:22px;text-align:center;margin:16px 0">'
        . '<div style="font-size:34px;font-weight:800;letter-spacing:8px;color:#fff">' . $codeSpaced . '</div>'
        . '<div style="margin-top:8px;font-size:12px;color:#8b93a4">验证码 ' . CODE_TTL_MIN . ' 分钟内有效</div>'
        . '</div>'
        . '<p style="margin:0 0 18px;font-size:13px;line-height:1.9;color:#b8c0cf">若您未申请此验证码，请及时修改密码并检查陌生设备登录，切记请勿泄露此验证码，否则可能会造成账号被盗等情况。</p>'
        . '<div style="background:#151821;border:1px solid #242835;border-radius:12px;padding:16px 18px">'
        . '<p style="margin:0 0 10px;font-size:13px;font-weight:700;color:#fff">【本次登录详情】</p>'
        . '<table style="width:100%;border-collapse:collapse;font-size:13px;color:#b8c0cf">'
        . '<tr><td style="padding:5px 0;width:80px;color:#8b93a4">登录设备</td><td style="padding:5px 0">' . e($device) . '</td></tr>'
        . '<tr><td style="padding:5px 0;color:#8b93a4">登录时间</td><td style="padding:5px 0">' . e($timeStr) . '</td></tr>'
        . '<tr><td style="padding:5px 0;color:#8b93a4">登录地点</td><td style="padding:5px 0">' . e($loc) . '</td></tr>'
        . '<tr><td style="padding:5px 0;color:#8b93a4">官方网站</td><td style="padding:5px 0"><a href="http://' . SITE_HOST . '" style="color:#4da3ff;text-decoration:none">' . SITE_HOST . '</a></td></tr>'
        . '</table></div>'
        . '<p style="margin:18px 0 0;font-size:12px;color:#6b7385;line-height:1.8">本邮件由系统自动发送，请勿直接回复。<br>凌云科技终端有限公司 · 信息技术 / AI / 科技</p>'
        . '</div>';
}
