<?php

namespace Modules\Dashboard\Controllers;

use App\Controllers\Api;
use App\Libraries\Vp;

/** The numbers on the admin's first screen. Each role is given only what it may open. */
class Dashboard extends Api
{
    protected ?array $roles = [];

    public function index()
    {
        $db = $this->db();
        $count = static fn (string $sql, mixed ...$params) => (int) $db->get("SELECT COUNT(*) AS n FROM {$sql}", ...$params)['n'];
        $may = fn (string $role) => in_array($this->admin['role'], ['owner', $role], true);
        $out = [];

        if ($may('operations')) {
            $india = new \DateTimeZone('Asia/Kolkata');
            $today = new \DateTime('today', $india);
            $days = [];
            for ($i = 6; $i >= 0; $i--) {
                $days[(clone $today)->modify("-{$i} day")->format('Y-m-d')] = 0;
            }
            $from = (clone $today)->modify('-6 day')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.000\Z');
            foreach ($db->all('SELECT created_at FROM bookings WHERE created_at >= ?', $from) as $row) {
                $day = (new \DateTime($row['created_at']))->setTimezone($india)->format('Y-m-d');
                if (isset($days[$day])) {
                    $days[$day]++;
                }
            }
            $out += [
                'bookings' => $count('bookings'),
                'newBookings' => $count("bookings WHERE status = 'new'"),
                'days' => array_map(static fn ($date, $n) => ['date' => $date, 'count' => $n], array_keys($days), $days),
                'statuses' => $db->all('SELECT status, COUNT(*) AS n FROM bookings GROUP BY status ORDER BY n DESC'),
                'recent' => $db->all('SELECT id, name, phone, status, service_type, created_at FROM bookings ORDER BY created_at DESC, id DESC LIMIT 6'),
            ];
        }
        if ($may('editor')) {
            $out += [
                'posts' => $count("blogs WHERE status = 'published'"),
                'drafts' => $count("blogs WHERE status = 'draft'"),
                'reviews' => $count('reviews'),
                'pendingReviews' => $count("reviews WHERE status = 'pending'"),
                'media' => $count('media'),
            ];
        }

        return $out;
    }
}
