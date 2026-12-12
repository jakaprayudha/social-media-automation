<?php
declare(strict_types=1);

/** Reusable caption and brief templates, optionally scoped to one company. */
final class ContentTemplates
{
    public const STATUSES = ['active' => 'Aktif', 'archived' => 'Diarsipkan'];

    public function __construct(private readonly App $app)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listing(?int $companyId, string $status, string $search): array
    {
        if (($status !== 'all' && !isset(self::STATUSES[$status])) || mb_strlen($search) > 200 || str_contains($search, "\0")) {
            throw new InvalidArgumentException('Filter template tidak valid.');
        }
        $conditions = ['1 = 1'];
        $parameters = [];
        if ($companyId !== null) {
            $conditions[] = '(t.company_id IS NULL OR t.company_id = ?)';
            $parameters[] = $companyId;
        }
        if ($status !== 'all') {
            $conditions[] = 't.status = ?';
            $parameters[] = $status;
        }
        if ($search !== '') {
            $conditions[] = "(t.name LIKE ? ESCAPE '\\' OR t.body LIKE ? ESCAPE '\\' OR t.hashtags LIKE ? ESCAPE '\\')";
            $term = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            array_push($parameters, $term, $term, $term);
        }
        $query = $this->app->db()->prepare('SELECT t.*, co.name AS company_name, u.name AS owner_name
            FROM content_templates t LEFT JOIN companies co ON co.id = t.company_id JOIN users u ON u.id = t.owner_id
            WHERE ' . implode(' AND ', $conditions) . ' ORDER BY t.status, t.usage_count DESC, t.updated_at DESC, t.id DESC LIMIT 100');
        $query->execute($parameters);
        return $query->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $query = $this->app->db()->prepare('SELECT t.*, co.name AS company_name FROM content_templates t
            LEFT JOIN companies co ON co.id = t.company_id WHERE t.id = ?');
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }

    /** @param array<string, string> $input */
    public function save(array $input, int $actorId, ?int $id = null, ?int $version = null): int
    {
        $name = trim($input['name']);
        $body = trim($input['body']);
        $hashtags = trim($input['hashtags']);
        $notes = trim($input['notes']);
        if ($name === '' || mb_strlen($name) > 120 || $body === '' || mb_strlen($body) > 5000
            || mb_strlen($hashtags) > 500 || mb_strlen($notes) > 1000 || str_contains($name . $body . $hashtags . $notes, "\0")) {
            throw new InvalidArgumentException('Nama (maks. 120) dan isi template (maks. 5.000 karakter) wajib diisi; hashtag maks. 500 dan catatan maks. 1.000 karakter.');
        }
        if (!isset(AiStudio::PLATFORMS[$input['platform']]) || !isset(ContentEditor::FORMATS[$input['format']])
            || ($input['company_id'] !== '' && !preg_match('/\A[1-9][0-9]{0,8}\z/', $input['company_id']))) {
            throw new InvalidArgumentException('Platform, format, atau perusahaan template tidak valid.');
        }
        return $this->app->transaction(function (PDO $db) use ($input, $actorId, $id, $version, $name, $body, $hashtags, $notes): int {
            $companyId = $input['company_id'] === '' ? null : (int) $input['company_id'];
            if ($companyId !== null) {
                $company = $db->prepare("SELECT 1 FROM companies WHERE id = ? AND status = 'active'");
                $company->execute([$companyId]);
                if (!$company->fetchColumn()) {
                    throw new InvalidArgumentException('Pilih perusahaan aktif atau gunakan template untuk semua perusahaan.');
                }
            }
            $now = time();
            if ($id === null) {
                $db->prepare('INSERT INTO content_templates (company_id, owner_id, name, platform, format, body, hashtags, notes, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$companyId, $actorId, $name, $input['platform'], $input['format'], $body, $hashtags, $notes, $now, $now]);
                $id = (int) $db->lastInsertId();
                $this->app->audit('template.created', $actorId);
                return $id;
            }
            $update = $db->prepare("UPDATE content_templates SET company_id = ?, name = ?, platform = ?, format = ?, body = ?,
                hashtags = ?, notes = ?, version = version + 1, updated_at = ? WHERE id = ? AND version = ? AND status = 'active'");
            $update->execute([$companyId, $name, $input['platform'], $input['format'], $body, $hashtags, $notes, $now, $id, $version]);
            if ($update->rowCount() !== 1) {
                throw new InvalidArgumentException('Template telah berubah atau diarsipkan. Muat ulang sebelum mengedit kembali.');
            }
            $this->app->audit('template.updated', $actorId);
            return $id;
        });
    }

    public function setStatus(int $id, int $version, string $status, int $actorId): void
    {
        if (!isset(self::STATUSES[$status])) {
            throw new InvalidArgumentException('Status template tidak valid.');
        }
        $this->app->transaction(function (PDO $db) use ($id, $version, $status, $actorId): void {
            $update = $db->prepare('UPDATE content_templates SET status = ?, version = version + 1, updated_at = ?
                WHERE id = ? AND version = ? AND status != ?');
            $update->execute([$status, time(), $id, $version, $status]);
            if ($update->rowCount() !== 1) {
                throw new InvalidArgumentException('Template telah berubah. Muat ulang halaman.');
            }
            $this->app->audit($status === 'archived' ? 'template.archived' : 'template.restored', $actorId);
        });
    }

    public function markUsed(int $id): void
    {
        $this->app->db()->prepare('UPDATE content_templates SET usage_count = usage_count + 1 WHERE id = ?')->execute([$id]);
    }

    /** Text placed in the content brief when a template is used. */
    public static function briefFrom(array $template): string
    {
        $parts = [$template['body']];
        if ($template['hashtags'] !== '') {
            $parts[] = $template['hashtags'];
        }
        return mb_substr(implode("\n\n", $parts), 0, 5000);
    }
}

/** Review workflow: submit for review, approve, or request a revision with a note. */
final class Approvals
{
    public const SUBMITTABLE = ['idea', 'brief', 'ai_draft', 'needs_revision'];
    public const TABS = [
        'pending_review' => 'Menunggu review',
        'needs_revision' => 'Perlu revisi',
        'approved' => 'Disetujui',
    ];
    public const ACTIONS = [
        'submitted' => 'Diajukan untuk review',
        'approved' => 'Disetujui',
        'revision_requested' => 'Diminta revisi',
    ];

    public function __construct(private readonly App $app)
    {
    }

    /** @return array<string, mixed> */
    public function queue(?int $companyId, string $tab): array
    {
        if (!isset(self::TABS[$tab])) {
            throw new InvalidArgumentException('Tab persetujuan tidak valid.');
        }
        $db = $this->app->db();
        $scope = $companyId === null ? '' : ' AND c.company_id = ?';
        $parameters = $companyId === null ? [] : [$companyId];
        $counts = $db->prepare("SELECT c.status, COUNT(*) FROM content_items c WHERE c.deleted_at IS NULL
            AND c.status IN ('pending_review', 'needs_revision', 'approved')$scope GROUP BY c.status");
        $counts->execute($parameters);
        $query = $db->prepare("SELECT c.id, c.title, c.brief, c.status, c.format, c.updated_at,
                COALESCE(c.scheduled_at, c.planned_at) AS calendar_at, co.name AS company_name, co.timezone,
                u.name AS owner_name, ca.name AS campaign_name, a.id AS ai_draft_id,
                (SELECT COUNT(*) FROM ai_images i WHERE i.content_id = c.id AND i.status = 'generated') AS image_count,
                r.note AS last_note, r.action AS last_action, r.created_at AS last_review_at, ru.name AS last_reviewer
            FROM content_items c JOIN companies co ON co.id = c.company_id JOIN users u ON u.id = c.owner_id
            LEFT JOIN campaigns ca ON ca.id = c.campaign_id LEFT JOIN ai_drafts a ON a.content_id = c.id
            LEFT JOIN content_reviews r ON r.id = (SELECT MAX(id) FROM content_reviews WHERE content_id = c.id)
            LEFT JOIN users ru ON ru.id = r.actor_id
            WHERE c.deleted_at IS NULL AND c.status = ?$scope
            ORDER BY COALESCE(r.created_at, c.updated_at) " . ($tab === 'pending_review' ? 'ASC' : 'DESC') . ', c.id LIMIT 100');
        $query->execute([$tab, ...$parameters]);
        $tabCounts = array_fill_keys(array_keys(self::TABS), 0);
        foreach ($counts->fetchAll(PDO::FETCH_KEY_PAIR) as $status => $count) {
            $tabCounts[$status] = (int) $count;
        }
        return ['items' => $query->fetchAll(), 'counts' => $tabCounts];
    }

    /** @return list<array<string, mixed>> */
    public function history(int $contentId): array
    {
        $query = $this->app->db()->prepare('SELECT r.*, u.name AS actor_name FROM content_reviews r
            JOIN users u ON u.id = r.actor_id WHERE r.content_id = ? ORDER BY r.id DESC LIMIT 20');
        $query->execute([$contentId]);
        return $query->fetchAll();
    }

    public function submit(int $contentId, int $actorId, string $note): void
    {
        $this->transition($contentId, $actorId, self::SUBMITTABLE, 'pending_review', 'submitted', $note, false);
    }

    public function decide(int $contentId, int $actorId, string $decision, string $note): void
    {
        match ($decision) {
            'approve' => $this->transition($contentId, $actorId, ['pending_review'], 'approved', 'approved', $note, false),
            'revise' => $this->transition($contentId, $actorId, ['pending_review'], 'needs_revision', 'revision_requested', $note, true),
            default => throw new InvalidArgumentException('Keputusan review tidak valid.'),
        };
    }

    /** @param list<string> $from */
    private function transition(int $contentId, int $actorId, array $from, string $to, string $action, string $note, bool $noteRequired): void
    {
        $note = trim($note);
        if (mb_strlen($note) > 2000 || str_contains($note, "\0")) {
            throw new InvalidArgumentException('Catatan maksimal 2.000 karakter.');
        }
        if ($noteRequired && mb_strlen($note) < 3) {
            throw new InvalidArgumentException('Tuliskan catatan revisi agar pembuat konten tahu apa yang perlu diperbaiki.');
        }
        $this->app->transaction(function (PDO $db) use ($contentId, $actorId, $from, $to, $action, $note): void {
            $query = $db->prepare("SELECT c.status FROM content_items c JOIN companies co ON co.id = c.company_id
                WHERE c.id = ? AND c.deleted_at IS NULL AND co.status = 'active'");
            $query->execute([$contentId]);
            $current = $query->fetchColumn();
            if ($current === false || !in_array($current, $from, true)) {
                throw new InvalidArgumentException('Status konten sudah berubah atau tidak dapat diproses. Muat ulang halaman.');
            }
            $now = time();
            $db->prepare('UPDATE content_items SET status = ?, updated_at = ? WHERE id = ? AND status = ?')
                ->execute([$to, $now, $contentId, $current]);
            $db->prepare('INSERT INTO content_reviews (content_id, actor_id, action, from_status, to_status, note, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([$contentId, $actorId, $action, $current, $to, $note, $now]);
            $this->app->audit('content.' . $action, $actorId);
        });
    }
}

/** Gallery of generated images across Studio AI briefs. */
final class MediaLibrary
{
    public const PER_PAGE = 24;

    public function __construct(private readonly App $app)
    {
    }

    /** @return array<string, mixed> */
    public function listing(?int $companyId, string $platform, string $ratio, string $usage, int $page): array
    {
        if (($platform !== 'all' && !isset(AiStudio::PLATFORMS[$platform]))
            || ($ratio !== 'all' && !isset(AiImages::RATIOS[$ratio]))
            || !in_array($usage, ['all', 'attached', 'unattached'], true) || $page < 1 || $page > 10000) {
            throw new InvalidArgumentException('Filter aset media tidak valid.');
        }
        $conditions = ["i.status = 'generated'"];
        $parameters = [];
        if ($companyId !== null) {
            $conditions[] = 'd.company_id = ?';
            $parameters[] = $companyId;
        }
        if ($platform !== 'all') {
            $conditions[] = 'i.platform = ?';
            $parameters[] = $platform;
        }
        if ($ratio !== 'all') {
            $conditions[] = 'i.aspect_ratio = ?';
            $parameters[] = $ratio;
        }
        if ($usage !== 'all') {
            $conditions[] = $usage === 'attached' ? 'i.content_id IS NOT NULL' : 'i.content_id IS NULL';
        }
        $where = implode(' AND ', $conditions);
        $db = $this->app->db();
        $count = $db->prepare("SELECT COUNT(*) FROM ai_images i JOIN ai_drafts d ON d.id = i.draft_id WHERE $where");
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $pages);
        $query = $db->prepare("SELECT i.id, i.draft_id, i.platform, i.aspect_ratio, i.style, i.prompt, i.width, i.height,
                i.content_id, i.created_at, d.title AS draft_title, co.name AS company_name, co.timezone,
                c.title AS content_title, c.status AS content_status
            FROM ai_images i JOIN ai_drafts d ON d.id = i.draft_id JOIN companies co ON co.id = d.company_id
            LEFT JOIN content_items c ON c.id = i.content_id AND c.deleted_at IS NULL
            WHERE $where ORDER BY i.id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE));
        $query->execute($parameters);
        $summary = $db->prepare("SELECT COUNT(*) AS total, SUM(CASE WHEN i.content_id IS NOT NULL THEN 1 ELSE 0 END) AS attached
            FROM ai_images i JOIN ai_drafts d ON d.id = i.draft_id WHERE i.status = 'generated'"
            . ($companyId === null ? '' : ' AND d.company_id = ?'));
        $summary->execute($companyId === null ? [] : [$companyId]);
        $totals = $summary->fetch() ?: ['total' => 0, 'attached' => 0];
        return ['items' => $query->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page,
            'all_total' => (int) $totals['total'], 'attached' => (int) $totals['attached']];
    }
}
