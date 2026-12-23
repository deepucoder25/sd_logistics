<?php

namespace Modules\Settings\Controllers;

use App\Controllers\Api;
use App\Libraries\ApiError;
use App\Libraries\Db;
use App\Libraries\Vp;
use Modules\Pages\Controllers\Site;

/**
 * Contact details and social media links changed in the admin panel.
 * Until something is saved, the values from app/Config/Site.php apply.
 */
class Settings extends Api
{
    private const KEY = 'site';
    private const MAX_LINKS = 20;

    protected array $actionRoles = ['show' => ['owner'], 'save' => ['owner']];

    /** @return array<string,mixed> what was saved in the admin panel */
    private static function saved(): array
    {
        if (! Db::instance()->installed()) {
            return [];
        }
        $row = Db::instance()->get('SELECT value FROM settings WHERE `key` = ?', self::KEY);

        return $row ? (json_decode($row['value'], true) ?: []) : [];
    }

    /** Read by every page of the website: only what was changed, and only links that are switched on. */
    public function published()
    {
        $saved = self::saved();
        if (isset($saved['social'])) {
            $saved['social'] = array_values(array_map(
                static fn ($s) => ['name' => $s['name'], 'url' => $s['url']],
                array_filter($saved['social'], static fn ($s) => $s['visible']),
            ));
        }
        $this->response->setHeader('Cache-Control', 'no-cache');

        return (object) $saved;
    }

    public function show()
    {
        $comp = config('Site')->comp;
        $saved = self::saved();

        return [
            'phone' => $saved['phone'] ?? $comp['phone'],
            'whatsapp' => $saved['whatsapp'] ?? $comp['whatsapp'],
            'mail' => $saved['mail'] ?? $comp['mail'],
            'address' => $saved['address'] ?? $comp['address'],
            'social' => $saved['social'] ?? [],
            'sitemap' => array_map(static fn ($u) => $u[0], Site::sitemapUrls()),
        ];
    }

    /** Saves the parts that were sent: contact details, the list of social links, or both. */
    public function save()
    {
        $in = $this->input();
        $next = self::saved();
        $phone = $in->text('phone', 0, 20, false);
        $whatsapp = $in->text('whatsapp', 0, 20, false);
        $mail = $in->text('mail', 0, 120, false);
        $address = $in->text('address', 0, 200, false);
        $social = $in->raw('social');
        $in->done();

        if ($phone !== null) {
            $next['phone'] = Vp::phone($phone) ?? throw new ApiError(400, 'Enter a valid 10-digit phone number');
        }
        if ($whatsapp !== null) {
            $digits = preg_replace('/[\s+()-]/', '', $whatsapp);
            if ($digits !== '' && ! preg_match('/^\d{10,15}$/', $digits)) {
                throw new ApiError(400, 'Enter the WhatsApp number with digits only');
            }
            // Ten digits is an Indian number without the country code.
            $next['whatsapp'] = strlen($digits) === 10 ? "91{$digits}" : $digits;
        }
        if ($mail !== null) {
            if ($mail !== '' && ! filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                throw new ApiError(400, 'Enter a valid email address');
            }
            $next['mail'] = $mail;
        }
        if ($address !== null) {
            if (mb_strlen($address) < 10) {
                throw new ApiError(400, 'Enter the full address');
            }
            $next['address'] = $address;
        }
        if ($social !== null) {
            $next['social'] = $this->links($social);
        }

        $db = $this->db();
        $db->tx(function () use ($db, $next): void {
            $value = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $db->run('DELETE FROM settings WHERE `key` = ?', self::KEY);
            $db->insert('settings', ['key' => self::KEY, 'value' => $value, 'updated_at' => Vp::now()]);
            $db->audit($this->admin['id'], 'settings_saved', 'settings', self::KEY);
        });

        return $this->show();
    }

    private function links(mixed $list): array
    {
        if (! is_array($list) || count($list) > self::MAX_LINKS) {
            throw new ApiError(400, 'Up to ' . self::MAX_LINKS . ' social links can be saved');
        }

        return array_values(array_map(static function ($link): array {
            $name = trim(strip_tags((string) ($link['name'] ?? '')));
            $url = trim((string) ($link['url'] ?? ''));
            if (mb_strlen($name) < 1 || mb_strlen($name) > 40) {
                throw new ApiError(400, 'Each link needs a name of up to 40 characters');
            }
            // Only web addresses, so a link can never run a script.
            if (strlen($url) > 300 || ! preg_match('#^https?://[^\s"<>]+\.[^\s"<>]+$#i', $url)) {
                throw new ApiError(400, "The address for {$name} must start with https://");
            }

            return ['name' => $name, 'url' => $url, 'visible' => ! empty($link['visible'])];
        }, $list));
    }
}
