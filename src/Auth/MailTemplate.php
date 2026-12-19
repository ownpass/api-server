<?php

declare(strict_types=1);

namespace OwnPass\Auth;

/** The HTML version of a mail, in the colours of the brand kit. Tables and inline styles, because mail clients need them. */
final class MailTemplate
{
    public const INK = '#00263e';
    public const GREEN = '#11826d';
    public const MUTED = '#586179';
    public const PAGE = '#eef0f3';

    public static function render(string $subject, string $body, ?string $code, ?MailLink $link, string $logoSrc): string
    {
        $paragraphs = '';
        foreach (preg_split('/\n{2,}/', trim($body)) ?: [] as $block) {
            $lines = array_filter(
                explode("\n", $block),
                static fn (string $line): bool => $link === null || trim($line) !== $link->url,
            );
            if ($lines !== []) {
                $paragraphs .= '<p style="margin:0 0 16px;font-size:16px;line-height:1.5;color:' . self::INK . ';">'
                    . implode('<br>', array_map(self::escape(...), $lines)) . '</p>';
            }
        }

        $codeBlock = $code === null ? '' : '<p style="margin:8px 0 24px;padding:16px;background:' . self::PAGE
            . ';border-radius:8px;text-align:center;font:600 30px/1.2 ui-monospace,Menlo,Consolas,monospace;letter-spacing:6px;color:'
            . self::INK . ';">' . self::escape($code) . '</p>';

        $button = $link === null ? '' : '<p style="margin:8px 0 16px;"><a href="' . self::escape($link->url)
            . '" style="display:inline-block;padding:12px 24px;background:' . self::GREEN
            . ';border-radius:8px;color:#ffffff;font-size:16px;font-weight:600;text-decoration:none;">' . self::escape($link->label)
            . '</a></p><p style="margin:0 0 16px;font-size:13px;line-height:1.5;color:' . self::MUTED . ';">Or paste this address in your browser:<br>'
            . '<span style="word-break:break-all;">' . self::escape($link->url) . '</span></p>';

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . self::escape($subject) . '</title></head>'
            . '<body style="margin:0;padding:0;background:' . self::PAGE . ';font-family:-apple-system,Segoe UI,Helvetica,Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . self::PAGE . ';"><tr><td align="center" style="padding:32px 16px;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:12px;">'
            . '<tr><td style="padding:24px 32px;border-bottom:4px solid #15b588;border-radius:12px 12px 0 0;">'
            . '<img src="' . self::escape($logoSrc) . '" width="36" height="36" alt="" style="vertical-align:middle;border:0;">'
            . '<span style="vertical-align:middle;margin-left:10px;font-size:22px;font-weight:700;color:' . self::INK . ';">OwnPass</span></td></tr>'
            . '<tr><td style="padding:32px;"><h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;color:' . self::INK . ';">'
            . self::escape($subject) . '</h1>' . $paragraphs . $codeBlock . $button . '</td></tr>'
            . '<tr><td style="padding:16px 32px 24px;font-size:13px;line-height:1.5;color:' . self::MUTED . ';">'
            . 'You get this mail because your address was used on an OwnPass server. If that was not you, you can ignore it.</td></tr>'
            . '</table></td></tr></table></body></html>';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
