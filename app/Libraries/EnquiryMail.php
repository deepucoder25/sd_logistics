<?php

namespace App\Libraries;

/** The look of the enquiry email. Mail apps ignore style sheets, so it is tables with the styles on each element. */
final class EnquiryMail
{
    private const HEADING = 'New Moving Quote Enquiry';
    private const FORMS = ['home' => 'Home page', 'service' => 'Service page', 'contact' => 'Contact page', 'other' => 'Website'];
    private const FONT = 'font-family:Arial,Helvetica,sans-serif;';

    /** @return array<string,string> what the customer entered; fields left empty are not listed */
    private static function details(array $b): array
    {
        $date = $b['preferred_date'] ? (new \DateTime($b['preferred_date']))->format('d M Y (l)') : null;

        return array_filter(['Name' => $b['name'], 'Phone' => '+91 ' . $b['phone'], 'Email' => $b['email'],
            'Service' => $b['service_type'], 'Preferred date' => $date, 'Requirements' => $b['requirements']]);
    }

    private static function received(array $b): string
    {
        return (new \DateTime($b['created_at']))->setTimezone(new \DateTimeZone('Asia/Kolkata'))->format('d M Y, h:i A') . ' (India time)';
    }

    /** For mail apps that do not show HTML. */
    public static function text(array $b): string
    {
        $text = self::HEADING . "\n\n";
        foreach (['Reference' => $b['reference']] + self::details($b) + ['Received' => self::received($b)] as $label => $value) {
            $text .= "{$label}: {$value}\n";
        }

        return $text;
    }

    public static function html(array $b): string
    {
        // Everything the customer typed is escaped, so it can never act as HTML in the mail.
        $e = static fn (string $v): string => nl2br(htmlspecialchars($v, ENT_QUOTES, 'UTF-8'), false);
        $font = self::FONT;
        $heading = self::HEADING;
        $company = $e(config('Site')->comp['name']);
        $rows = '';
        foreach (self::details($b) as $label => $value) {
            $rows .= "<tr>
<td width=\"130\" valign=\"top\" style=\"{$font}padding:13px 12px 13px 0;border-bottom:1px solid #e7e7e7;font-size:13px;line-height:20px;color:#5f5f5f\">{$label}</td>
<td valign=\"top\" style=\"{$font}padding:13px 0;border-bottom:1px solid #e7e7e7;font-size:15px;line-height:22px;color:#171717;font-weight:"
                . ($label === 'Requirements' ? 'normal' : 'bold') . ";word-break:break-word\">{$e($value)}</td>
</tr>\n";
        }

        $buttons = self::button('Call now', 'tel:+91' . $b['phone'], '#e00016');
        // WhatsApp works on mobile numbers only, not on landlines.
        if (preg_match('/^[6-9]/', $b['phone'])) {
            $buttons .= self::button('WhatsApp', 'https://wa.me/91' . $b['phone'], '#128c4a');
        }
        if ($b['email']) {
            $buttons .= self::button('Reply by email', 'mailto:' . $b['email'], '#171717');
        }
        $form = self::FORMS[$b['source']] ?? 'Website';

        return "<!DOCTYPE html>
<html lang=\"en\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1\"><title>{$heading}</title></head>
<body style=\"margin:0;padding:0;background:#f6f6f6\">
<table role=\"presentation\" width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\" bgcolor=\"#f6f6f6\"><tr><td align=\"center\" style=\"padding:24px 12px\">
<table role=\"presentation\" width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\" bgcolor=\"#ffffff\" style=\"max-width:600px;border:1px solid #e7e7e7\">
<tr><td bgcolor=\"#171717\" style=\"{$font}padding:18px 28px;border-top:4px solid #e00016;font-size:16px;line-height:22px;font-weight:bold;color:#ffffff\">{$company}</td></tr>
<tr><td style=\"{$font}padding:28px 28px 8px;color:#171717\">
<div style=\"font-size:24px;line-height:30px;font-weight:bold;color:#e00016\">{$heading}</div>
<div style=\"padding-top:6px;font-size:14px;line-height:21px;color:#5f5f5f\">Reference <b style=\"color:#171717\">{$b['reference']}</b><br>{$e(self::received($b))}</div>
</td></tr>
<tr><td style=\"padding:8px 28px 0\"><table role=\"presentation\" width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\">
{$rows}</table></td></tr>
<tr><td style=\"padding:22px 28px 18px\">{$buttons}</td></tr>
<tr><td bgcolor=\"#f6f6f6\" style=\"{$font}padding:16px 28px;border-top:1px solid #e7e7e7;font-size:12px;line-height:18px;color:#5f5f5f\">Sent from the form on the website: {$form}. This enquiry is also saved in the admin panel.</td></tr>
</table>
</td></tr></table>
</body></html>";
    }

    private static function button(string $label, string $link, string $colour): string
    {
        $link = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');

        return "<a href=\"{$link}\" style=\"" . self::FONT . "display:inline-block;margin:0 8px 10px 0;padding:12px 20px;background:{$colour};"
            . "border-radius:6px;font-size:14px;line-height:18px;font-weight:bold;color:#ffffff;text-decoration:none\">{$label}</a>\n";
    }
}
