<?php

namespace Modules\Reviews\Controllers;

use App\Controllers\Api;
use App\Libraries\ApiError;
use App\Libraries\Files;
use App\Libraries\Vp;

class Reviews extends Api
{
    /** What visitors may see. The email address is never included. */
    public const PUBLIC_LIST = "SELECT author, rating, body, source, review_date, city, photo FROM reviews WHERE status = 'approved'
        ORDER BY IFNULL(review_date, created_at) DESC, id DESC LIMIT 100";

    protected array $actionRoles = ['adminIndex' => ['editor'], 'create' => ['editor'], 'update' => ['editor'], 'remove' => ['editor']];
    protected array $limits = ['submit' => [4, 600]];

    public function index()
    {
        return $this->db()->installed() ? $this->db()->all(self::PUBLIC_LIST) : [];
    }

    /** A visitor's review. Status and source are set here, never by the sender. */
    public function submit()
    {
        $in = $this->input();
        $author = $in->text('author', 2, 80, message: 'Please enter your name');
        $rating = $in->number('rating', 1, 5, message: 'Please choose the stars', fromText: true);
        $body = $in->text('body', 10, 1000, message: 'Please write at least 10 characters');
        $city = $in->text('city', 0, 60, false);
        $email = $in->match('email', '/^[^\s@]+@[^\s@]+\.[^\s@]+$/', true, 'Please enter a valid email address', 120);
        $website = $in->text('website', 0, 200, false);
        $elapsed = $in->number('elapsedMs', 0, PHP_INT_MAX, false, fromText: true);
        $in->done();

        $thanks = ['message' => 'Thank you. Your review will appear after we check it.'];
        // Bots get the same answer, so they learn nothing.
        if ($website || ($elapsed !== null && $elapsed < 3000)) {
            return $thanks;
        }
        if ($this->db()->get('SELECT 1 FROM reviews WHERE author = ? AND body = ?', $author, $body)) {
            return $thanks;
        }

        $photo = null;
        $tooLarge = 'That photo is too large';
        $file = Files::received($this->request->getFile('photo'), (int) Vp::config('maxImageMb') * 1048576, $tooLarge);
        if ($file) {
            if (Files::sniff($file->getTempName()) !== 'image') {
                throw new ApiError(400, 'The photo must be a JPEG, PNG or WebP image');
            }
            $photo = Vp::uuid() . '.webp';
            Files::saveImage($file->getTempName(), [$photo => [900, 900, 75]], 'That photo could not be read');
        }
        $this->db()->insert('reviews', [
            'author' => $author, 'rating' => $rating, 'body' => $body, 'source' => 'Website', 'review_date' => Vp::indiaToday(),
            'status' => 'pending', 'city' => $city ?: null, 'email' => $email, 'photo' => $photo, 'created_at' => Vp::now(),
        ]);

        return $thanks;
    }

    public function adminIndex()
    {
        return $this->db()->all('SELECT * FROM reviews ORDER BY id DESC');
    }

    private function fields(): array
    {
        $in = $this->input();
        $row = [
            'author' => $in->text('author', 2, 80),
            'rating' => $in->number('rating', 1, 5),
            'body' => $in->text('body', 2, 2000),
            // Where the review came from, so it can be checked later.
            'source' => $in->text('source', 2, 100),
            'review_date' => $in->match('reviewDate', '/^\d{4}-\d{2}-\d{2}$/', false, 'Review date must be a date') ?: null,
            'status' => $in->choice('status', ['pending', 'approved', 'rejected']),
        ];
        $in->done();

        return $row;
    }

    public function create()
    {
        $row = $this->fields();
        $id = $this->db()->insert('reviews', $row + ['created_at' => Vp::now()]);
        $this->db()->audit($this->admin['id'], 'created', 'review', $id, ['status' => $row['status']]);

        return $this->adminIndex();
    }

    public function update(string $id)
    {
        $id = (int) $id;
        $row = $this->fields();
        $this->db()->get('SELECT 1 FROM reviews WHERE id = ?', $id) ?? throw ApiError::notFound('Review not found');
        $set = implode(', ', array_map(static fn ($c) => "{$c} = ?", array_keys($row)));
        $this->db()->run("UPDATE reviews SET {$set} WHERE id = ?", ...[...array_values($row), $id]);
        $this->db()->audit($this->admin['id'], 'updated', 'review', $id, ['status' => $row['status']]);

        return $this->adminIndex();
    }

    public function remove(string $id)
    {
        $id = (int) $id;
        $review = $this->db()->get('SELECT photo FROM reviews WHERE id = ?', $id) ?? throw ApiError::notFound('Review not found');
        $this->db()->run('DELETE FROM reviews WHERE id = ?', $id);
        $this->db()->audit($this->admin['id'], 'deleted', 'review', $id);
        if ($review['photo']) {
            Files::delete($review['photo']);
        }

        return null;
    }
}
