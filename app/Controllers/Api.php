<?php

namespace App\Controllers;

use App\Libraries\ApiError;
use App\Libraries\Db;
use App\Libraries\Input;
use App\Libraries\RateLimit;
use App\Libraries\Vp;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Base of every API controller: rate limits, sign-in, roles, CSRF and JSON errors.
 * An action returns data for a JSON reply, null for "204 No Content", or a finished response.
 */
abstract class Api extends Controller
{
    public const COOKIE = 'vpm_session';

    /** null: anyone. []: any signed-in admin. A list: those roles, and owners. */
    protected ?array $roles = null;

    /** Roles for single actions, replacing $roles. */
    protected array $actionRoles = [];

    /** Extra limits: action => [requests, seconds]. */
    protected array $limits = [];

    protected ?array $admin = null;
    protected ?int $status = null;

    public function _remap(string $action, string ...$params)
    {
        try {
            $this->limit($action);
            $this->signIn($this->actionRoles[$action] ?? $this->roles);
            $result = $this->{$action}(...$params);
            if ($result instanceof ResponseInterface) {
                return $result;
            }
            if ($result === null) {
                return $this->response->setStatusCode(204);
            }
            $posted = $this->request->getMethod() === 'POST';

            return $this->response->setStatusCode($this->status ?? ($posted ? 201 : 200))->setJSON($result);
        } catch (ApiError $e) {
            return $this->fail($e->status, ['statusCode' => $e->status, 'message' => $e->detail] + $e->extra);
        } catch (\Throwable $e) {
            if (preg_match('/database is locked|Deadlock|Lock wait timeout/i', $e->getMessage())) {
                log_message('error', 'Database busy: ' . $e->getMessage());
                $this->response->setHeader('Retry-After', '2');

                return $this->fail(503, ['statusCode' => 503, 'message' => 'The server is busy. Please try again.']);
            }
            log_message('error', (string) $e);

            return $this->fail(500, ['statusCode' => 500, 'message' => 'Something went wrong on our side']);
        }
    }

    private function fail(int $status, array $body): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON($body);
    }

    protected function db(): Db
    {
        return Db::instance();
    }

    protected function ip(): string
    {
        $header = (string) Vp::config('clientIpHeader');

        return $header !== '' && ! empty($_SERVER[$header]) ? $_SERVER[$header] : $this->request->getIPAddress();
    }

    private function limit(string $action): void
    {
        $key = (string) Vp::config('internalKey');
        // The website build reads many pages at once. Its reads carry a shared key and are not counted.
        $internal = $key !== '' && $this->request->getMethod() === 'GET'
            && hash_equals($key, $this->request->getHeaderLine('X-Internal-Key'));
        if ($internal) {
            return;
        }
        RateLimit::hit('all|' . $this->ip(), 300, 60);
        if (isset($this->limits[$action])) {
            RateLimit::hit(static::class . "|{$action}|" . $this->ip(), ...$this->limits[$action]);
        }
    }

    private function signIn(?array $roles): void
    {
        if ($roles === null) {
            return;
        }
        $token = $_COOKIE[self::COOKIE] ?? '';
        if (! is_string($token) || $token === '') {
            throw new ApiError(401, 'Please sign in');
        }
        $hash = hash('sha256', $token);
        $row = $this->db()->get(
            'SELECT a.id, a.username, a.role, s.csrf_token AS csrf, s.expires_at, s.last_seen_at
             FROM sessions s JOIN admins a ON a.id = s.admin_id WHERE s.token_hash = ? AND a.active = 1',
            $hash,
        );
        if (! $row || $row['expires_at'] < Vp::now()) {
            throw new ApiError(401, 'Your session has expired');
        }
        if (! in_array($this->request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)
            && ! hash_equals($row['csrf'], $this->request->getHeaderLine('X-CSRF-Token'))) {
            throw new ApiError(403, 'Missing or invalid CSRF token');
        }
        if ($roles !== [] && $row['role'] !== 'owner' && ! in_array($row['role'], $roles, true)) {
            throw new ApiError(403, 'Your role does not allow this');
        }
        if ($row['last_seen_at'] < Vp::now(-60)) {
            $this->db()->run('UPDATE sessions SET last_seen_at = ? WHERE token_hash = ?', Vp::now(), $hash);
        }
        $this->admin = ['id' => (int) $row['id'], 'username' => $row['username'], 'role' => $row['role'],
            'csrf' => $row['csrf'], 'tokenHash' => $hash];
    }

    /** The fields sent, from JSON or from a form. */
    protected function input(): Input
    {
        if (str_contains($this->request->getHeaderLine('Content-Type'), 'application/json')) {
            $body = (string) $this->request->getBody();
            if (strlen($body) > 262_144) {
                throw new ApiError(413, 'The request could not be read');
            }
            $data = json_decode($body === '' ? '{}' : $body, true);
            if (! is_array($data)) {
                throw new ApiError(400, 'The request could not be read');
            }

            return new Input($data);
        }

        return new Input($this->request->getPost());
    }

    protected function query(): array
    {
        return array_filter($this->request->getGet(), 'is_string');
    }

    protected function download(string $filename, string $type, string $body): ResponseInterface
    {
        return $this->response->setHeader('Content-Type', $type)
            ->setHeader('Content-Disposition', "attachment; filename=\"{$filename}\"")->setBody($body);
    }
}
