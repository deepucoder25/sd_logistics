<?php

namespace App\Libraries;

/** Sends mail to the business through its own mailbox. The settings are in mailsetup.php. */
final class Mailer
{
    /** A new enquiry. It is already saved, so a mail problem is only noted in the log. */
    public static function enquiry(array $booking): void
    {
        if (Vp::config('smtpHost') === '' || Vp::config('mailTo') === '') {
            return;
        }

        try {
            self::send("New enquiry: {$booking['name']} ({$booking['reference']})", EnquiryMail::html($booking), EnquiryMail::text($booking), $booking['email']);
        } catch (\Throwable $e) {
            log_message('error', "Enquiry {$booking['reference']} is saved, but its email was not sent: " . $e->getMessage());
        }
    }

    public static function send(string $subject, string $html, string $text, ?string $replyTo = null): void
    {
        $port = (int) Vp::config('smtpPort');
        $user = Vp::config('smtpUser');
        $mail = \Config\Services::email([
            'protocol' => 'smtp', 'SMTPHost' => Vp::config('smtpHost'), 'SMTPPort' => $port,
            'SMTPUser' => $user, 'SMTPPass' => Vp::config('smtpPassword'),
            // Port 465 is encrypted from the start; the others switch to encryption after connecting.
            'SMTPCrypto' => $port === 465 ? 'ssl' : 'tls',
            'SMTPTimeout' => 8, 'mailType' => 'html', 'wordWrap' => false,
        ], false);
        $mail->setFrom($user, config('Site')->comp['name']);
        $mail->setTo(Vp::config('mailTo'));
        if ($replyTo) {
            $mail->setReplyTo($replyTo);
        }
        // Line breaks in a subject could add mail headers.
        $mail->setSubject(preg_replace('/\s+/', ' ', $subject));
        $mail->setMessage($html);
        $mail->setAltMessage($text);
        if (! $mail->send(false)) {
            throw new \RuntimeException(trim(strip_tags($mail->printDebugger([]))));
        }
    }
}
