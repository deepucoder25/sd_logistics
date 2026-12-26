<?php

namespace Modules\Contacts\Controllers;

use App\Controllers\Api;
use App\Libraries\ApiError;
use App\Libraries\Mailer;
use App\Libraries\Vp;

class Contacts extends Api
{
    /** Enquiry statuses shown in the admin panel. Change them to suit the business. */
    private const STATUSES = ['new', 'contacted', 'quoted', 'confirmed', 'completed', 'cancelled', 'spam'];
    /** Which form an enquiry came from. A new form on the website needs its name added here. */
    private const SOURCES = ['home', 'service', 'contact', 'other'];
    private const COLUMNS = ['reference', 'created_at', 'name', 'phone', 'email', 'service_type', 'preferred_date',
        'requirements', 'source', 'status', 'updated_at'];

    protected array $actionRoles = [
        'index' => ['operations'], 'export' => ['operations'], 'show' => ['operations'], 'update' => ['operations'], 'note' => ['operations'],
    ];
    protected array $limits = ['create' => [6, 600]];

    public function create()
    {
        $in = $this->input();
        $name = $in->text('name', 2, 80, message: 'Please enter your name');
        $rawPhone = $in->text('phone', 0, 20);
        $email = $in->text('email', 0, 120, false);
        if ($email !== null && $email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ApiError(400, ['Please enter a valid email address']);
        }
        $row = [
            'service_type' => $in->text('serviceType', 0, 80, false),
            'preferred_date' => $in->match('preferredDate', '/^\d{4}-\d{2}-\d{2}$/', false, 'Preferred date must be a date'),
            'requirements' => $in->text('requirements', 0, 1500, false),
        ];
        $source = $in->choice('source', self::SOURCES);
        // Honeypot and time taken. Real visitors never fill the first, or send the form within a moment.
        $website = $in->text('website', 0, 200, false);
        $elapsed = $in->number('elapsedMs', 0, PHP_INT_MAX, false);
        $in->done();

        $phone = Vp::phone($rawPhone) ?? throw new ApiError(400, ['Please enter a valid 10-digit phone number']);
        $date = $row['preferred_date'];
        if ($date) {
            [$y, $m, $d] = array_map('intval', explode('-', $date));
            if (! checkdate($m, $d, $y) || $date < Vp::indiaToday()) {
                throw new ApiError(400, ['Preferred date cannot be in the past']);
            }
        }
        // Bots get an ordinary-looking success so they have no signal to adapt to.
        if ($website || ($elapsed !== null && $elapsed < 1500)) {
            return ['reference' => 'BK-' . Vp::randomCode(8)];
        }
        $row = array_map(static fn ($v) => $v === '' ? null : $v, $row);

        $db = $this->db();

        $new = null;
        $result = $db->tx(static function () use ($db, $row, $name, $phone, $email, $source, &$new): array {
            $recent = $db->get(
                "SELECT reference FROM bookings WHERE phone = ? AND IFNULL(service_type,'') = ? AND IFNULL(preferred_date,'') = ?
                 AND IFNULL(requirements,'') = ? AND created_at > ?",
                $phone, $row['service_type'] ?? '', $row['preferred_date'] ?? '', $row['requirements'] ?? '',
                Vp::now(-120),
            );
            if ($recent) {
                return ['reference' => $recent['reference']];
            }
            $reference = 'BK-' . Vp::randomCode(8);
            $new = ['reference' => $reference, 'name' => $name, 'phone' => $phone, 'email' => $email ?: null,
                'source' => $source, 'created_at' => Vp::now(), 'updated_at' => Vp::now()] + $row;
            $db->insert('bookings', $new);

            return ['reference' => $reference];
        });
        // Only after saving, and not for a form sent twice.
        if ($new) {
            Mailer::enquiry($new);
        }

        return $result;
    }

    /** @return array{0:string,1:list<mixed>} WHERE clause and its values */
    private function filter(array $f): array
    {
        $clauses = [];
        $params = [];
        if (! empty($f['q'])) {
            $like = '%' . preg_replace('/[!%_]/', '!$0', $f['q']) . '%';
            $clauses[] = "(name LIKE ? ESCAPE '!' OR phone LIKE ? ESCAPE '!' OR reference LIKE ? ESCAPE '!'
                OR email LIKE ? ESCAPE '!')";
            array_push($params, $like, $like, $like, $like);
        }
        if (! empty($f['status'])) {
            $clauses[] = 'status = ?';
            $params[] = $f['status'];
        }
        if (! empty($f['service'])) {
            $clauses[] = 'service_type = ?';
            $params[] = $f['service'];
        }
        self::dateRange('created_at', $f, $clauses, $params);

        return [$clauses ? 'WHERE ' . implode(' AND ', $clauses) : '', $params];
    }

    /** "from" and "to" are calendar days in India time; stored times are UTC. */
    public static function dateRange(string $column, array $f, array &$clauses, array &$params): void
    {
        foreach (['from' => ['>=', 0], 'to' => ['<', 1]] as $key => [$operator, $addDays]) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f[$key] ?? '')) {
                $day = new \DateTime($f[$key], new \DateTimeZone('Asia/Kolkata'));
                $day->modify("+{$addDays} day")->setTimezone(new \DateTimeZone('UTC'));
                $clauses[] = "{$column} {$operator} ?";
                $params[] = $day->format('Y-m-d\TH:i:s.000\Z');
            }
        }
    }

    public function index()
    {
        $f = $this->query();
        [$where, $params] = $this->filter($f);
        [$page, $limit, $offset] = Vp::paging($f);

        return [
            'page' => $page, 'limit' => $limit,
            'total' => (int) $this->db()->get("SELECT COUNT(*) AS n FROM bookings {$where}", ...$params)['n'],
            'items' => $this->db()->all("SELECT * FROM bookings {$where} ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?", ...[...$params, $limit, $offset]),
            'services' => array_column($this->db()->all('SELECT DISTINCT service_type AS s FROM bookings WHERE service_type IS NOT NULL ORDER BY 1'), 's'),
        ];
    }

    private function detail(int $id): array
    {
        $db = $this->db();
        $booking = $db->get('SELECT * FROM bookings WHERE id = ?', $id) ?? throw ApiError::notFound('Booking not found');

        return $booking + [
            'notes' => $db->all('SELECT n.note, n.created_at, a.username FROM booking_notes n JOIN admins a ON a.id = n.admin_id WHERE booking_id = ? ORDER BY n.id', $id),
            'history' => $db->all(
                "SELECT l.action, l.details, l.created_at, a.username FROM audit_logs l LEFT JOIN admins a ON a.id = l.admin_id
                 WHERE entity = 'booking' AND entity_id = ? ORDER BY l.id", (string) $id),
        ];
    }

    public function show(string $id)
    {
        return $this->detail((int) $id);
    }

    public function update(string $id)
    {
        $in = $this->input();
        $status = $in->choice('status', self::STATUSES);
        $in->done();
        $db = $this->db();
        $db->tx(function () use ($db, $id, $status): void {
            $old = $db->get('SELECT status FROM bookings WHERE id = ?', (int) $id) ?? throw ApiError::notFound('Booking not found');
            $db->run('UPDATE bookings SET status = ?, updated_at = ? WHERE id = ?', $status, Vp::now(), (int) $id);
            $db->audit($this->admin['id'], 'status_change', 'booking', (int) $id, ['from' => $old['status'], 'to' => $status]);
        });

        return $this->detail((int) $id);
    }

    public function note(string $id)
    {
        $in = $this->input();
        $note = $in->text('note', 1, 2000);
        $in->done();
        $db = $this->db();
        $db->tx(function () use ($db, $id, $note): void {
            $db->get('SELECT 1 FROM bookings WHERE id = ?', (int) $id) ?? throw ApiError::notFound('Booking not found');
            $db->insert('booking_notes', ['booking_id' => (int) $id, 'admin_id' => $this->admin['id'], 'note' => $note, 'created_at' => Vp::now()]);
            $db->run('UPDATE bookings SET updated_at = ? WHERE id = ?', Vp::now(), (int) $id);
            $db->audit($this->admin['id'], 'note_added', 'booking', (int) $id);
        });

        return $this->detail((int) $id);
    }

    public function export()
    {
        [$where, $params] = $this->filter($this->query());
        $rows = $this->db()->all('SELECT ' . implode(',', self::COLUMNS) . " FROM bookings {$where} ORDER BY created_at DESC", ...$params);
        $this->db()->audit($this->admin['id'], 'export_csv', 'booking', null, ['rows' => count($rows)]);
        $lines = [implode(',', self::COLUMNS)];
        foreach ($rows as $row) {
            $lines[] = implode(',', array_map(static fn ($c) => Vp::csvCell($row[$c]), self::COLUMNS));
        }

        // The first three bytes tell Excel the file is UTF-8.
        return $this->download('bookings.csv', 'text/csv; charset=utf-8', "\xEF\xBB\xBF" . implode("\r\n", $lines));
    }
}
