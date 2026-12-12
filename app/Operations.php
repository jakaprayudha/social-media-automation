<?php
declare(strict_types=1);

/** Shared validation helpers for the operations menus. */
final class Input
{
    public static function id(string $value, string $message): int
    {
        if (!preg_match('/\A[1-9][0-9]{0,8}\z/', $value)) {
            throw new InvalidArgumentException($message);
        }
        return (int) $value;
    }

    public static function text(string $value, int $max, string $label, bool $required = false): string
    {
        $value = trim($value);
        if (str_contains($value, "\0") || mb_strlen($value) > $max || ($required && $value === '')) {
            throw new InvalidArgumentException($label . ($required ? ' wajib diisi dan' : '') . ' maksimal ' . number_format($max, 0, ',', '.') . ' karakter.');
        }
        return $value;
    }

    public static function url(string $value, string $label): string
    {
        $value = trim($value);
        if ($value !== '' && (mb_strlen($value) > 500 || !preg_match('#\Ahttps?://[^\s<>"]+\z#i', $value)
            || filter_var($value, FILTER_VALIDATE_URL) === false)) {
            throw new InvalidArgumentException($label . ' harus berupa tautan http(s) yang valid.');
        }
        return $value;
    }

    /** Parse a YYYY-MM-DD date in a timezone; returns the start of that day. */
    public static function date(string $value, DateTimeZone $zone, string $label): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone);
        if (!preg_match('/\A20[0-9]{2}-[0-9]{2}-[0-9]{2}\z/', $value) || $date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($label . ' tidak valid.');
        }
        return $date;
    }

    /** Neutralise spreadsheet formulas in exported cells. */
    public static function csvCell(mixed $value): string
    {
        $text = (string) $value;
        return preg_match('/\A[=+\-@\t\r]/', $text) ? "'" . $text : $text;
    }
}

/** Manual publishing workflow: schedule, mark as published or failed, retry, cancel. */
final class Publishing
{
    public const ACTIONS = [
        'scheduled' => 'Dijadwalkan', 'unscheduled' => 'Jadwal dibatalkan', 'published' => 'Ditandai terbit',
        'failed' => 'Ditandai gagal', 'retried' => 'Dikembalikan untuk dijadwal ulang', 'cancelled' => 'Dibatalkan',
    ];
    public const HISTORY_FILTERS = ['all' => 'Semua aktivitas', 'published' => 'Terbit', 'failed' => 'Gagal', 'scheduled' => 'Penjadwalan', 'cancelled' => 'Dibatalkan'];

    public function __construct(private readonly App $app)
    {
    }

    /** @return array<string, mixed> */
    public function queue(?int $companyId): array
    {
        $db = $this->app->db();
        $scope = $companyId === null ? '' : ' AND c.company_id = ?';
        $parameters = $companyId === null ? [] : [$companyId];
        $query = $db->prepare("SELECT c.id, c.title, c.status, c.format, c.scheduled_at, c.planned_at, c.company_id,
                c.social_account_id, c.updated_at, co.name AS company_name, co.timezone, co.status AS company_status,
                ca.name AS campaign_name, sa.display_name AS account_name, sa.platform AS account_platform,
                sa.connection_status AS account_status,
                (SELECT l.note FROM publication_logs l WHERE l.content_id = c.id ORDER BY l.id DESC LIMIT 1) AS last_note
            FROM content_items c JOIN companies co ON co.id = c.company_id
            LEFT JOIN campaigns ca ON ca.id = c.campaign_id LEFT JOIN social_accounts sa ON sa.id = c.social_account_id
            WHERE c.deleted_at IS NULL AND c.status IN ('approved', 'scheduled', 'processing', 'failed')$scope
            ORDER BY COALESCE(c.scheduled_at, c.planned_at, 9000000000), c.id LIMIT 300");
        $query->execute($parameters);
        $groups = ['scheduled' => [], 'approved' => [], 'failed' => []];
        $now = time();
        $stats = ['overdue' => 0, 'today' => 0, 'week' => 0, 'ready' => 0, 'failed' => 0];
        foreach ($query->fetchAll() as $item) {
            $group = $item['status'] === 'processing' ? 'scheduled' : $item['status'];
            $groups[$group][] = $item;
            if ($group === 'scheduled' && $item['scheduled_at'] !== null) {
                $at = (int) $item['scheduled_at'];
                $zone = new DateTimeZone($item['timezone']);
                if ($at < $now) {
                    $stats['overdue']++;
                } elseif ((new DateTimeImmutable('@' . $at))->setTimezone($zone)->format('Y-m-d') === (new DateTimeImmutable('now', $zone))->format('Y-m-d')) {
                    $stats['today']++;
                }
                if ($at >= $now && $at < $now + 7 * 86400) {
                    $stats['week']++;
                }
            }
        }
        $stats['ready'] = count($groups['approved']);
        $stats['failed'] = count($groups['failed']);
        $accounts = $db->query('SELECT id, company_id, platform, display_name, account_id, connection_status FROM social_accounts ORDER BY platform, display_name')->fetchAll();
        return ['groups' => $groups, 'stats' => $stats, 'accounts' => $accounts];
    }

    public function schedule(int $contentId, string $local, string $accountInput, int $actorId): void
    {
        $this->transition($contentId, $actorId, ['approved', 'scheduled', 'failed'], 'scheduled', 'scheduled',
            function (PDO $db, array $item) use ($local, $accountInput): array {
                $zone = new DateTimeZone($item['timezone']);
                $at = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $local, $zone);
                if (!preg_match('/\A20[0-9]{2}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}\z/', $local) || $at === false || $at->format('Y-m-d\TH:i') !== $local) {
                    throw new InvalidArgumentException('Pilih tanggal dan jam jadwal yang valid.');
                }
                if ($at->getTimestamp() < time() - 300) {
                    throw new InvalidArgumentException('Jadwal tidak boleh berada di masa lalu. Gunakan "Tandai terbit" bila konten sudah diposting.');
                }
                $accountId = null;
                if ($accountInput !== '') {
                    $accountId = Input::id($accountInput, 'Akun kanal tidak valid.');
                    $account = $db->prepare('SELECT 1 FROM social_accounts WHERE id = ? AND company_id = ?');
                    $account->execute([$accountId, $item['company_id']]);
                    if (!$account->fetchColumn()) {
                        throw new InvalidArgumentException('Akun kanal harus milik perusahaan yang sama dengan konten.');
                    }
                }
                return ['set' => ['scheduled_at' => $at->getTimestamp(), 'social_account_id' => $accountId],
                    'log' => ['scheduled_for' => $at->getTimestamp(), 'account_id' => $accountId]];
            });
    }

    public function unschedule(int $contentId, int $actorId): void
    {
        $this->transition($contentId, $actorId, ['scheduled'], 'approved', 'unscheduled',
            fn (): array => ['set' => ['scheduled_at' => null], 'log' => []]);
    }

    public function markPublished(int $contentId, string $url, string $note, int $actorId): void
    {
        $url = Input::url($url, 'Tautan postingan');
        $note = Input::text($note, 1000, 'Catatan');
        $this->transition($contentId, $actorId, ['approved', 'scheduled', 'processing', 'failed'], 'published', 'published',
            fn (PDO $db, array $item): array => ['set' => ['scheduled_at' => $item['scheduled_at'] ?? time()],
                'log' => ['url' => $url, 'note' => $note, 'account_id' => $item['social_account_id']]]);
    }

    public function markFailed(int $contentId, string $note, int $actorId): void
    {
        $note = Input::text($note, 1000, 'Alasan kegagalan', true);
        $this->transition($contentId, $actorId, ['scheduled', 'processing'], 'failed', 'failed',
            fn (PDO $db, array $item): array => ['set' => [], 'log' => ['note' => $note, 'account_id' => $item['social_account_id']]]);
    }

    public function retry(int $contentId, int $actorId): void
    {
        $this->transition($contentId, $actorId, ['failed'], 'approved', 'retried',
            fn (): array => ['set' => ['scheduled_at' => null], 'log' => []]);
    }

    public function cancel(int $contentId, string $note, int $actorId): void
    {
        $note = Input::text($note, 1000, 'Alasan pembatalan');
        $this->transition($contentId, $actorId, ['approved', 'scheduled', 'failed'], 'cancelled', 'cancelled',
            fn (): array => ['set' => ['scheduled_at' => null], 'log' => ['note' => $note]]);
    }

    /** @param list<string> $from @param callable(PDO, array): array{set: array<string, mixed>, log: array<string, mixed>} $prepare */
    private function transition(int $contentId, int $actorId, array $from, string $to, string $action, callable $prepare): void
    {
        $this->app->transaction(function (PDO $db) use ($contentId, $actorId, $from, $to, $action, $prepare): void {
            $query = $db->prepare("SELECT c.*, co.timezone FROM content_items c JOIN companies co ON co.id = c.company_id
                WHERE c.id = ? AND c.deleted_at IS NULL AND co.status = 'active'");
            $query->execute([$contentId]);
            $item = $query->fetch();
            if (!$item || !in_array($item['status'], $from, true)) {
                throw new InvalidArgumentException('Status konten sudah berubah atau tidak dapat diproses dari tahap ini. Muat ulang halaman.');
            }
            $plan = $prepare($db, $item);
            $set = ['status = ?', 'updated_at = ?', 'version = version + 1'];
            $values = [$to, time()];
            foreach ($plan['set'] as $column => $value) {
                $set[] = $column . ' = ?';
                $values[] = $value;
            }
            $values[] = $contentId;
            $values[] = $item['status'];
            $db->prepare('UPDATE content_items SET ' . implode(', ', $set) . ' WHERE id = ? AND status = ?')->execute($values);
            $log = $plan['log'] + ['account_id' => $item['social_account_id'], 'scheduled_for' => null, 'url' => '', 'note' => ''];
            $db->prepare('INSERT INTO publication_logs (content_id, account_id, actor_id, action, from_status, to_status,
                scheduled_for, url, note, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$contentId, $log['account_id'], $actorId, $action, $item['status'], $to,
                    $log['scheduled_for'], $log['url'], $log['note'], time()]);
            $this->app->audit('publishing.' . $action, $actorId);
        });
    }

    /** @return array<string, mixed> */
    public function history(?int $companyId, string $filter, int $page): array
    {
        if (!isset(self::HISTORY_FILTERS[$filter]) || $page < 1 || $page > 10000) {
            throw new InvalidArgumentException('Filter riwayat publikasi tidak valid.');
        }
        $conditions = ['1 = 1'];
        $parameters = [];
        if ($companyId !== null) {
            $conditions[] = 'c.company_id = ?';
            $parameters[] = $companyId;
        }
        $baseConditions = $conditions;
        $baseParameters = $parameters;
        if ($filter === 'scheduled') {
            $conditions[] = "l.action IN ('scheduled', 'unscheduled', 'retried')";
        } elseif ($filter !== 'all') {
            $conditions[] = 'l.action = ?';
            $parameters[] = $filter;
        }
        $db = $this->app->db();
        $from = ' FROM publication_logs l JOIN content_items c ON c.id = l.content_id JOIN companies co ON co.id = c.company_id';
        $count = $db->prepare('SELECT COUNT(*)' . $from . ' WHERE ' . implode(' AND ', $conditions));
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / 30));
        $page = min($page, $pages);
        $query = $db->prepare('SELECT l.*, c.title, c.status AS content_status, c.deleted_at, co.name AS company_name, co.timezone,
                u.name AS actor_name, sa.display_name AS account_name, sa.platform AS account_platform'
            . $from . ' LEFT JOIN users u ON u.id = l.actor_id LEFT JOIN social_accounts sa ON sa.id = l.account_id
            WHERE ' . implode(' AND ', $conditions) . ' ORDER BY l.id DESC LIMIT 30 OFFSET ' . (($page - 1) * 30));
        $query->execute($parameters);
        $summary = $db->prepare('SELECT l.action, COUNT(*)' . $from . ' WHERE ' . implode(' AND ', $baseConditions) . ' GROUP BY l.action');
        $summary->execute($baseParameters);
        $counts = array_fill_keys(array_keys(self::ACTIONS), 0);
        foreach ($summary->fetchAll(PDO::FETCH_KEY_PAIR) as $action => $value) {
            $counts[$action] = (int) $value;
        }
        $failedNow = $db->prepare("SELECT COUNT(*) FROM content_items c WHERE c.deleted_at IS NULL AND c.status = 'failed'"
            . ($companyId === null ? '' : ' AND c.company_id = ?'));
        $failedNow->execute($companyId === null ? [] : [$companyId]);
        return ['items' => $query->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page,
            'counts' => $counts, 'failed_now' => (int) $failedNow->fetchColumn()];
    }
}

/** Registry of social channel accounts per company. No tokens are stored here. */
final class ChannelAccounts
{
    public const STATUSES = [
        'connected' => 'Aktif (dicatat manual)', 'needs_authorization' => 'Perlu otorisasi',
        'disconnected' => 'Tidak aktif', 'error' => 'Bermasalah',
    ];

    public function __construct(private readonly App $app)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listing(?int $companyId): array
    {
        $query = $this->app->db()->prepare("SELECT sa.*, co.name AS company_name, co.status AS company_status,
                (SELECT COUNT(*) FROM content_items c WHERE c.social_account_id = sa.id AND c.deleted_at IS NULL AND c.status = 'scheduled') AS scheduled_count,
                (SELECT COUNT(*) FROM publication_logs l WHERE l.account_id = sa.id AND l.action = 'published') AS published_count
            FROM social_accounts sa JOIN companies co ON co.id = sa.company_id"
            . ($companyId === null ? '' : ' WHERE sa.company_id = ?') . ' ORDER BY co.name, sa.platform, sa.display_name');
        $query->execute($companyId === null ? [] : [$companyId]);
        return $query->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $query = $this->app->db()->prepare('SELECT sa.*, co.name AS company_name FROM social_accounts sa JOIN companies co ON co.id = sa.company_id WHERE sa.id = ?');
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }

    /** @param array<string, string> $input */
    public function save(array $input, int $actorId, ?int $id = null): int
    {
        $handle = Input::text($input['account_id'], 100, 'Username / ID akun', true);
        $name = Input::text($input['display_name'], 120, 'Nama tampilan', true);
        if (!preg_match('/\A@?[\p{L}\p{N}._\- ]{1,100}\z/u', $handle)) {
            throw new InvalidArgumentException('Username / ID akun hanya boleh berisi huruf, angka, titik, garis bawah, strip, dan spasi.');
        }
        if (!isset(self::STATUSES[$input['connection_status']])) {
            throw new InvalidArgumentException('Status akun tidak valid.');
        }
        try {
            return $this->app->transaction(function (PDO $db) use ($input, $actorId, $id, $handle, $name): int {
                $now = time();
                if ($id === null) {
                    if (!isset(Dashboard::PLATFORMS[$input['platform']])) {
                        throw new InvalidArgumentException('Platform tidak didukung.');
                    }
                    $companyId = Input::id($input['company_id'], 'Pilih perusahaan.');
                    $company = $db->prepare("SELECT 1 FROM companies WHERE id = ? AND status = 'active'");
                    $company->execute([$companyId]);
                    if (!$company->fetchColumn()) {
                        throw new InvalidArgumentException('Pilih perusahaan aktif.');
                    }
                    $db->prepare('INSERT INTO social_accounts (company_id, platform, account_id, display_name, connection_status, last_checked_at, created_at, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([$companyId, $input['platform'], $handle, $name, $input['connection_status'], $now, $now, $now]);
                    $id = (int) $db->lastInsertId();
                    $this->app->audit('account.created', $actorId);
                    return $id;
                }
                $update = $db->prepare('UPDATE social_accounts SET account_id = ?, display_name = ?, connection_status = ?, last_checked_at = ?, updated_at = ? WHERE id = ?');
                $update->execute([$handle, $name, $input['connection_status'], $now, $now, $id]);
                if ($update->rowCount() !== 1) {
                    throw new InvalidArgumentException('Akun kanal tidak ditemukan.');
                }
                $this->app->audit('account.updated', $actorId);
                return $id;
            });
        } catch (PDOException $error) {
            if (str_contains($error->getMessage(), 'UNIQUE')) {
                throw new InvalidArgumentException('Akun dengan platform dan username tersebut sudah terdaftar.');
            }
            throw $error;
        }
    }

    public function remove(int $id, int $actorId): void
    {
        $this->app->transaction(function (PDO $db) use ($id, $actorId): void {
            $used = $db->prepare('SELECT (SELECT COUNT(*) FROM content_items WHERE social_account_id = ?) + (SELECT COUNT(*) FROM publication_logs WHERE account_id = ?)');
            $used->execute([$id, $id]);
            if ((int) $used->fetchColumn() > 0) {
                throw new InvalidArgumentException('Akun sudah dipakai pada jadwal atau riwayat publikasi. Ubah statusnya menjadi "Tidak aktif" agar riwayat tetap utuh.');
            }
            $delete = $db->prepare('DELETE FROM social_accounts WHERE id = ?');
            $delete->execute([$id]);
            if ($delete->rowCount() !== 1) {
                throw new InvalidArgumentException('Akun kanal tidak ditemukan.');
            }
            $this->app->audit('account.deleted', $actorId);
        });
    }
}

/** Companies (workspaces) managed by the system admin. */
final class CompanyDirectory
{
    public const TIMEZONES = [
        'Asia/Jakarta' => 'WIB — Asia/Jakarta', 'Asia/Makassar' => 'WITA — Asia/Makassar', 'Asia/Jayapura' => 'WIT — Asia/Jayapura',
        'Asia/Singapore' => 'Asia/Singapore', 'Asia/Kuala_Lumpur' => 'Asia/Kuala_Lumpur', 'Asia/Bangkok' => 'Asia/Bangkok',
        'Asia/Tokyo' => 'Asia/Tokyo', 'Australia/Sydney' => 'Australia/Sydney', 'Europe/London' => 'Europe/London', 'UTC' => 'UTC',
    ];

    public function __construct(private readonly App $app)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listing(): array
    {
        return $this->app->db()->query("SELECT co.*,
                (SELECT COUNT(*) FROM content_items c WHERE c.company_id = co.id AND c.deleted_at IS NULL) AS content_count,
                (SELECT COUNT(*) FROM content_items c WHERE c.company_id = co.id AND c.deleted_at IS NULL AND c.status = 'published') AS published_count,
                (SELECT COUNT(*) FROM campaigns ca WHERE ca.company_id = co.id AND ca.status != 'archived') AS campaign_count,
                (SELECT COUNT(*) FROM social_accounts sa WHERE sa.company_id = co.id) AS account_count,
                (SELECT COUNT(*) FROM brand_profiles b WHERE b.company_id = co.id) AS has_brand
            FROM companies co ORDER BY co.status, co.name")->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $query = $this->app->db()->prepare('SELECT * FROM companies WHERE id = ?');
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }

    public function save(string $name, string $timezone, int $actorId, ?int $id = null): int
    {
        $name = Input::text($name, 120, 'Nama perusahaan', true);
        if (mb_strlen($name) < 2) {
            throw new InvalidArgumentException('Nama perusahaan minimal 2 karakter.');
        }
        if (!isset(self::TIMEZONES[$timezone])) {
            throw new InvalidArgumentException('Pilih zona waktu dari daftar.');
        }
        return $this->app->transaction(function (PDO $db) use ($name, $timezone, $actorId, $id): int {
            $duplicate = $db->prepare('SELECT 1 FROM companies WHERE name = ? COLLATE NOCASE AND id != ?');
            $duplicate->execute([$name, $id ?? 0]);
            if ($duplicate->fetchColumn()) {
                throw new InvalidArgumentException('Nama perusahaan sudah dipakai.');
            }
            $now = time();
            if ($id === null) {
                $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name))), '-') ?: 'perusahaan';
                $slug = substr($base, 0, 60);
                $exists = $db->prepare('SELECT 1 FROM companies WHERE slug = ?');
                for ($suffix = 2; $exists->execute([$slug]) && $exists->fetchColumn(); $suffix++) {
                    $slug = substr($base, 0, 55) . '-' . $suffix;
                }
                $db->prepare('INSERT INTO companies (name, slug, timezone, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$name, $slug, $timezone, 'active', $now, $now]);
                $this->app->audit('company.created', $actorId);
                return (int) $db->lastInsertId();
            }
            $update = $db->prepare('UPDATE companies SET name = ?, timezone = ?, updated_at = ? WHERE id = ?');
            $update->execute([$name, $timezone, $now, $id]);
            if ($update->rowCount() !== 1) {
                throw new InvalidArgumentException('Perusahaan tidak ditemukan.');
            }
            $this->app->audit('company.updated', $actorId);
            return $id;
        });
    }

    public function setStatus(int $id, string $status, int $actorId): void
    {
        if (!in_array($status, ['active', 'inactive'], true)) {
            throw new InvalidArgumentException('Status perusahaan tidak valid.');
        }
        $this->app->transaction(function (PDO $db) use ($id, $status, $actorId): void {
            if ($status === 'inactive') {
                $active = (int) $db->query("SELECT COUNT(*) FROM companies WHERE status = 'active'")->fetchColumn();
                if ($active <= 1) {
                    throw new InvalidArgumentException('Minimal satu perusahaan harus tetap aktif.');
                }
            }
            $update = $db->prepare('UPDATE companies SET status = ?, updated_at = ? WHERE id = ? AND status != ?');
            $update->execute([$status, time(), $id, $status]);
            if ($update->rowCount() !== 1) {
                throw new InvalidArgumentException('Status perusahaan sudah berubah. Muat ulang halaman.');
            }
            $this->app->audit($status === 'active' ? 'company.activated' : 'company.deactivated', $actorId);
        });
    }
}

/** Brand voice and identity per company; also used to prefill Studio AI briefs. */
final class BrandProfiles
{
    public const FIELDS = [
        'tagline' => ['Tagline', 200], 'voice' => ['Gaya bahasa / tone', 500], 'audience' => ['Audiens utama', 500],
        'pillars' => ['Pilar konten', 1500], 'do_words' => ['Kata / gaya yang dianjurkan', 1000],
        'dont_words' => ['Kata / klaim yang dihindari', 1000], 'hashtags' => ['Hashtag merek', 500],
    ];

    public function __construct(private readonly App $app)
    {
    }

    /** @return array<int, array<string, mixed>> keyed by company id */
    public function all(): array
    {
        $profiles = [];
        foreach ($this->app->db()->query('SELECT b.*, u.name AS updated_by_name FROM brand_profiles b LEFT JOIN users u ON u.id = b.updated_by')->fetchAll() as $row) {
            $profiles[(int) $row['company_id']] = $row;
        }
        return $profiles;
    }

    /** @param array<string, string> $input */
    public function save(int $companyId, array $input, int $version, int $actorId): void
    {
        $values = [];
        foreach (self::FIELDS as $field => [$label, $max]) {
            $values[$field] = Input::text($input[$field], $max, $label);
        }
        $values['website'] = Input::url($input['website'], 'Website');
        foreach (['primary_color' => 'Warna utama', 'secondary_color' => 'Warna pendamping'] as $field => $label) {
            $color = strtolower(trim($input[$field]));
            if ($color !== '' && !preg_match('/\A#[0-9a-f]{6}\z/', $color)) {
                throw new InvalidArgumentException($label . ' harus berformat #RRGGBB.');
            }
            $values[$field] = $color;
        }
        $this->app->transaction(function (PDO $db) use ($companyId, $values, $version, $actorId): void {
            $company = $db->prepare('SELECT 1 FROM companies WHERE id = ?');
            $company->execute([$companyId]);
            if (!$company->fetchColumn()) {
                throw new InvalidArgumentException('Perusahaan tidak ditemukan.');
            }
            $current = $db->prepare('SELECT version FROM brand_profiles WHERE company_id = ?');
            $current->execute([$companyId]);
            $existing = $current->fetchColumn();
            $columns = array_keys($values);
            if ($existing === false) {
                if ($version !== 0) {
                    throw new InvalidArgumentException('Profil merek telah berubah. Muat ulang halaman.');
                }
                $db->prepare('INSERT INTO brand_profiles (company_id, ' . implode(', ', $columns) . ', updated_by, updated_at) VALUES (?'
                    . str_repeat(', ?', count($columns)) . ', ?, ?)')->execute([$companyId, ...array_values($values), $actorId, time()]);
            } else {
                if ((int) $existing !== $version) {
                    throw new InvalidArgumentException('Profil merek telah diubah oleh admin lain. Muat ulang sebelum menyimpan.');
                }
                $db->prepare('UPDATE brand_profiles SET ' . implode(' = ?, ', $columns) . ' = ?, version = version + 1, updated_by = ?, updated_at = ? WHERE company_id = ?')
                    ->execute([...array_values($values), $actorId, time(), $companyId]);
            }
            $this->app->audit('brand.updated', $actorId);
        });
    }
}

/** System admin accounts. */
final class UserDirectory
{
    public function __construct(private readonly App $app)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listing(): array
    {
        return $this->app->db()->query("SELECT u.id, u.name, u.email, u.role, u.is_active, u.created_at,
                (SELECT MAX(created_at) FROM audit_events a WHERE a.actor_id = u.id AND a.action = 'login.succeeded') AS last_login,
                (SELECT COUNT(*) FROM content_items c WHERE c.owner_id = u.id AND c.deleted_at IS NULL) AS content_count
            FROM users u ORDER BY u.is_active DESC, u.name")->fetchAll();
    }

    public function create(string $name, string $emailInput, int $actorId): string
    {
        $name = Input::text($name, 120, 'Nama', true);
        $email = emailAddress($emailInput);
        if ($email === null) {
            throw new InvalidArgumentException('Masukkan alamat email yang valid.');
        }
        return $this->app->transaction(function (PDO $db) use ($name, $email, $actorId): string {
            $exists = $db->prepare('SELECT 1 FROM users WHERE email = ?');
            $exists->execute([$email]);
            if ($exists->fetchColumn()) {
                throw new InvalidArgumentException('Email tersebut sudah terdaftar.');
            }
            $now = time();
            // A random, never-shown password: the new admin sets their own through the reset link.
            $db->prepare("INSERT INTO users (name, email, password_hash, role, is_active, created_at, updated_at) VALUES (?, ?, ?, 'system_admin', 1, ?, ?)")
                ->execute([$name, $email, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $now, $now]);
            $this->app->audit('user.created', $actorId);
            return $email;
        });
    }

    /** @return array<string, mixed> */
    public function find(int $id): array
    {
        $query = $this->app->db()->prepare('SELECT id, name, email, is_active FROM users WHERE id = ?');
        $query->execute([$id]);
        $user = $query->fetch();
        if (!$user) {
            throw new InvalidArgumentException('Pengguna tidak ditemukan.');
        }
        return $user;
    }

    public function setActive(int $id, bool $active, int $actorId): void
    {
        if (!$active && $id === $actorId) {
            throw new InvalidArgumentException('Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }
        $this->app->transaction(function (PDO $db) use ($id, $active, $actorId): void {
            if (!$active && (int) $db->query('SELECT COUNT(*) FROM users WHERE is_active = 1')->fetchColumn() <= 1) {
                throw new InvalidArgumentException('Minimal satu admin harus tetap aktif.');
            }
            // Deactivation also bumps auth_version so any open session ends immediately.
            $update = $db->prepare('UPDATE users SET is_active = ?, auth_version = auth_version + ?, updated_at = ? WHERE id = ? AND is_active != ?');
            $update->execute([(int) $active, $active ? 0 : 1, time(), $id, (int) $active]);
            if ($update->rowCount() !== 1) {
                throw new InvalidArgumentException('Status pengguna sudah berubah. Muat ulang halaman.');
            }
            $this->app->audit($active ? 'user.activated' : 'user.deactivated', $actorId);
        });
    }

    public function rename(int $id, string $name, int $actorId): void
    {
        $name = Input::text($name, 120, 'Nama', true);
        $update = $this->app->db()->prepare('UPDATE users SET name = ?, updated_at = ? WHERE id = ?');
        $update->execute([$name, time(), $id]);
        if ($update->rowCount() !== 1) {
            throw new InvalidArgumentException('Pengguna tidak ditemukan.');
        }
        $this->app->audit('user.updated', $actorId);
    }

    public function changePassword(int $userId, string $current, string $new, string $confirmation): int
    {
        if (($problem = passwordProblem($new)) !== null) {
            throw new InvalidArgumentException($problem);
        }
        if (!hash_equals($new, $confirmation)) {
            throw new InvalidArgumentException('Konfirmasi kata sandi baru belum cocok.');
        }
        return $this->app->transaction(function (PDO $db) use ($userId, $current, $new): int {
            $query = $db->prepare('SELECT password_hash FROM users WHERE id = ? AND is_active = 1');
            $query->execute([$userId]);
            $hash = $query->fetchColumn();
            if ($hash === false || !password_verify($current, $hash)) {
                throw new InvalidArgumentException('Kata sandi saat ini tidak cocok.');
            }
            $db->prepare('UPDATE users SET password_hash = ?, auth_version = auth_version + 1, updated_at = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), time(), $userId]);
            $version = $db->prepare('SELECT auth_version FROM users WHERE id = ?');
            $version->execute([$userId]);
            $this->app->audit('password.changed', $userId);
            return (int) $version->fetchColumn();
        });
    }
}

/** Period reports and CSV export. */
final class Reports
{
    public function __construct(private readonly App $app)
    {
    }

    /** @return array{0: DateTimeImmutable, 1: DateTimeImmutable} */
    public static function range(string $from, string $to): array
    {
        $zone = new DateTimeZone('Asia/Jakarta');
        $start = Input::date($from, $zone, 'Tanggal awal');
        $end = Input::date($to, $zone, 'Tanggal akhir');
        if ($end < $start) {
            throw new InvalidArgumentException('Tanggal akhir harus sama atau setelah tanggal awal.');
        }
        if ((int) $start->diff($end)->days > 366) {
            throw new InvalidArgumentException('Rentang laporan maksimal satu tahun.');
        }
        return [$start, $end->modify('+1 day')];
    }

    /** @return array<string, mixed> */
    public function snapshot(?int $companyId, DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $db = $this->app->db();
        $from = $start->getTimestamp();
        $to = $end->getTimestamp();
        $scope = $companyId === null ? '' : ' AND c.company_id = ?';
        $scoped = static fn (array $values): array => $companyId === null ? $values : [...$values, $companyId];
        $one = function (string $sql, array $values) use ($db): int {
            $query = $db->prepare($sql);
            $query->execute($values);
            return (int) $query->fetchColumn();
        };
        $totals = [
            'created' => $one("SELECT COUNT(*) FROM content_items c WHERE c.deleted_at IS NULL AND c.created_at >= ? AND c.created_at < ?$scope", $scoped([$from, $to])),
            'approved' => $one("SELECT COUNT(*) FROM content_reviews r JOIN content_items c ON c.id = r.content_id WHERE r.action = 'approved' AND r.created_at >= ? AND r.created_at < ?$scope", $scoped([$from, $to])),
            'revisions' => $one("SELECT COUNT(*) FROM content_reviews r JOIN content_items c ON c.id = r.content_id WHERE r.action = 'revision_requested' AND r.created_at >= ? AND r.created_at < ?$scope", $scoped([$from, $to])),
            'published' => $one("SELECT COUNT(*) FROM publication_logs l JOIN content_items c ON c.id = l.content_id WHERE l.action = 'published' AND l.created_at >= ? AND l.created_at < ?$scope", $scoped([$from, $to])),
            'failed' => $one("SELECT COUNT(*) FROM publication_logs l JOIN content_items c ON c.id = l.content_id WHERE l.action = 'failed' AND l.created_at >= ? AND l.created_at < ?$scope", $scoped([$from, $to])),
            'ai' => $one('SELECT COUNT(*) FROM ai_drafts c WHERE c.created_at >= ? AND c.created_at < ?' . $scope, $scoped([$from, $to])),
            'images' => $one("SELECT COUNT(*) FROM ai_images i JOIN ai_drafts c ON c.id = i.draft_id WHERE i.status = 'generated' AND i.created_at >= ? AND i.created_at < ?$scope", $scoped([$from, $to])),
        ];
        $statuses = $db->prepare("SELECT c.status, COUNT(*) FROM content_items c WHERE c.deleted_at IS NULL AND c.created_at >= ? AND c.created_at < ?$scope GROUP BY c.status");
        $statuses->execute($scoped([$from, $to]));
        $formats = $db->prepare("SELECT c.format, COUNT(*) FROM content_items c WHERE c.deleted_at IS NULL AND c.created_at >= ? AND c.created_at < ?$scope GROUP BY c.format ORDER BY 2 DESC");
        $formats->execute($scoped([$from, $to]));
        $companies = $db->prepare("SELECT co.id, co.name,
                (SELECT COUNT(*) FROM content_items c WHERE c.company_id = co.id AND c.deleted_at IS NULL AND c.created_at >= :from AND c.created_at < :to) AS created,
                (SELECT COUNT(*) FROM publication_logs l JOIN content_items c ON c.id = l.content_id WHERE c.company_id = co.id AND l.action = 'published' AND l.created_at >= :from AND l.created_at < :to) AS published,
                (SELECT COUNT(*) FROM publication_logs l JOIN content_items c ON c.id = l.content_id WHERE c.company_id = co.id AND l.action = 'failed' AND l.created_at >= :from AND l.created_at < :to) AS failed,
                (SELECT COUNT(*) FROM content_reviews r JOIN content_items c ON c.id = r.content_id WHERE c.company_id = co.id AND r.action = 'approved' AND r.created_at >= :from AND r.created_at < :to) AS approved
            FROM companies co" . ($companyId === null ? '' : ' WHERE co.id = :company') . ' ORDER BY co.name');
        $companies->execute($companyId === null ? ['from' => $from, 'to' => $to] : ['from' => $from, 'to' => $to, 'company' => $companyId]);
        return ['totals' => $totals, 'statuses' => array_map('intval', $statuses->fetchAll(PDO::FETCH_KEY_PAIR)),
            'formats' => array_map('intval', $formats->fetchAll(PDO::FETCH_KEY_PAIR)), 'companies' => $companies->fetchAll()];
    }

    /** Stream content created or planned in the range as CSV. */
    public function exportCsv(?int $companyId, DateTimeImmutable $start, DateTimeImmutable $end): void
    {
        $query = $this->app->db()->prepare("SELECT c.id, co.name AS company, co.timezone, c.title, c.status, c.format, ca.name AS campaign,
                u.name AS owner, c.planned_at, c.scheduled_at, c.created_at, c.updated_at
            FROM content_items c JOIN companies co ON co.id = c.company_id JOIN users u ON u.id = c.owner_id
            LEFT JOIN campaigns ca ON ca.id = c.campaign_id
            WHERE c.deleted_at IS NULL AND ((c.created_at >= :from AND c.created_at < :to)
                OR (COALESCE(c.scheduled_at, c.planned_at) >= :from AND COALESCE(c.scheduled_at, c.planned_at) < :to))"
            . ($companyId === null ? '' : ' AND c.company_id = :company') . ' ORDER BY c.created_at, c.id');
        $parameters = ['from' => $start->getTimestamp(), 'to' => $end->getTimestamp()];
        if ($companyId !== null) {
            $parameters['company'] = $companyId;
        }
        $query->execute($parameters);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="postora-konten-' . $start->format('Ymd') . '-' . $end->modify('-1 day')->format('Ymd') . '.csv"');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['ID', 'Perusahaan', 'Judul', 'Status', 'Format', 'Kampanye', 'Pemilik', 'Rencana', 'Jadwal', 'Dibuat', 'Diperbarui'], ',', '"', '');
        $time = static fn (?int $value, string $zone): string => $value === null ? '' : dashboardTime($value, $zone);
        while ($row = $query->fetch()) {
            fputcsv($out, array_map([Input::class, 'csvCell'], [
                $row['id'], $row['company'], $row['title'], Dashboard::STATUSES[$row['status']] ?? $row['status'],
                ContentEditor::FORMATS[$row['format']] ?? $row['format'], $row['campaign'] ?? '', $row['owner'],
                $time($row['planned_at'] === null ? null : (int) $row['planned_at'], $row['timezone']),
                $time($row['scheduled_at'] === null ? null : (int) $row['scheduled_at'], $row['timezone']),
                $time((int) $row['created_at'], $row['timezone']), $time((int) $row['updated_at'], $row['timezone']),
            ]), ',', '"', '');
        }
        fclose($out);
        $this->app->audit('report.exported', isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null);
    }
}

/** Read-only audit trail viewer. */
final class AuditLog
{
    public const GROUPS = [
        'login' => 'Masuk & keluar', 'logout' => 'Masuk & keluar', 'password' => 'Kata sandi', 'reset' => 'Reset kata sandi',
        'admin' => 'Pengguna', 'user' => 'Pengguna', 'company' => 'Perusahaan', 'brand' => 'Profil merek', 'account' => 'Akun kanal',
        'content' => 'Konten', 'campaign' => 'Kampanye', 'calendar' => 'Kalender', 'ai' => 'Studio AI', 'template' => 'Template',
        'publishing' => 'Publikasi', 'report' => 'Laporan',
    ];
    public const LABELS = [
        'login.succeeded' => 'Berhasil masuk', 'login.failed' => 'Gagal masuk', 'login.rate_limited' => 'Login dibatasi karena terlalu banyak percobaan',
        'logout.succeeded' => 'Keluar', 'password.set_by_console' => 'Kata sandi diatur lewat console', 'password.changed' => 'Kata sandi diganti',
        'reset.requested' => 'Meminta reset kata sandi', 'reset.succeeded' => 'Reset kata sandi berhasil', 'reset.invalid' => 'Tautan reset tidak valid',
        'reset.rate_limited' => 'Permintaan reset dibatasi', 'admin.created' => 'Admin awal dibuat', 'user.created' => 'Pengguna ditambahkan',
        'user.updated' => 'Data pengguna diubah', 'user.activated' => 'Pengguna diaktifkan', 'user.deactivated' => 'Pengguna dinonaktifkan',
        'user.reset_sent' => 'Tautan atur kata sandi dikirim', 'company.created' => 'Perusahaan ditambahkan', 'company.updated' => 'Perusahaan diubah',
        'company.activated' => 'Perusahaan diaktifkan', 'company.deactivated' => 'Perusahaan dinonaktifkan', 'brand.updated' => 'Profil merek diperbarui',
        'account.created' => 'Akun kanal ditambahkan', 'account.updated' => 'Akun kanal diubah', 'account.deleted' => 'Akun kanal dihapus',
        'content.created' => 'Konten dibuat', 'content.updated' => 'Konten diubah', 'content.deleted' => 'Konten dihapus',
        'content.submitted' => 'Konten diajukan untuk review', 'content.approved' => 'Konten disetujui', 'content.revision_requested' => 'Konten diminta revisi',
        'campaign.created' => 'Kampanye dibuat', 'campaign.updated' => 'Kampanye diubah', 'campaign.archived' => 'Kampanye diarsipkan',
        'campaign.content_linked' => 'Konten dikaitkan ke kampanye', 'calendar.automation_enabled' => 'Ide otomatis diaktifkan',
        'calendar.automation_disabled' => 'Ide otomatis dijeda', 'calendar.ideas_generated' => 'Ide otomatis dibuat',
        'ai.brief_created' => 'Brief AI dibuat', 'ai.queued' => 'Brief AI masuk antrean', 'ai.generated' => 'Draft AI dihasilkan',
        'ai.saved_as_draft' => 'Hasil AI disimpan ke konten', 'ai.image_requested' => 'Gambar AI diminta', 'ai.image_generated' => 'Gambar AI dihasilkan',
        'ai.image_attached' => 'Gambar dikaitkan ke konten', 'template.created' => 'Template dibuat', 'template.updated' => 'Template diubah',
        'template.archived' => 'Template diarsipkan', 'template.restored' => 'Template diaktifkan kembali',
        'publishing.scheduled' => 'Konten dijadwalkan', 'publishing.unscheduled' => 'Jadwal dibatalkan', 'publishing.published' => 'Konten ditandai terbit',
        'publishing.failed' => 'Publikasi ditandai gagal', 'publishing.retried' => 'Konten gagal dikembalikan untuk dijadwal ulang',
        'publishing.cancelled' => 'Publikasi dibatalkan', 'report.exported' => 'Laporan diekspor',
    ];
    public const SENSITIVE = ['login.failed', 'login.rate_limited', 'reset.invalid', 'reset.rate_limited', 'user.deactivated', 'company.deactivated', 'account.deleted', 'content.deleted'];

    public function __construct(private readonly App $app)
    {
    }

    /** @return array<string, mixed> */
    public function listing(string $group, ?int $actorId, ?DateTimeImmutable $start, ?DateTimeImmutable $end, int $page): array
    {
        if (($group !== 'all' && !isset(self::GROUPS[$group])) || $page < 1 || $page > 100000) {
            throw new InvalidArgumentException('Filter audit log tidak valid.');
        }
        $conditions = ['1 = 1'];
        $parameters = [];
        if ($group !== 'all') {
            $prefixes = array_keys(self::GROUPS, self::GROUPS[$group], true);
            $conditions[] = '(' . implode(' OR ', array_fill(0, count($prefixes), 'a.action LIKE ?')) . ')';
            foreach ($prefixes as $prefix) {
                $parameters[] = $prefix . '.%';
            }
        }
        if ($actorId !== null) {
            $conditions[] = 'a.actor_id = ?';
            $parameters[] = $actorId;
        }
        if ($start !== null) {
            $conditions[] = 'a.created_at >= ?';
            $parameters[] = $start->getTimestamp();
        }
        if ($end !== null) {
            $conditions[] = 'a.created_at < ?';
            $parameters[] = $end->getTimestamp();
        }
        $where = implode(' AND ', $conditions);
        $db = $this->app->db();
        $count = $db->prepare("SELECT COUNT(*) FROM audit_events a WHERE $where");
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / 50));
        $page = min($page, $pages);
        $query = $db->prepare("SELECT a.*, u.name AS actor_name, u.email AS actor_email FROM audit_events a
            LEFT JOIN users u ON u.id = a.actor_id WHERE $where ORDER BY a.id DESC LIMIT 50 OFFSET " . (($page - 1) * 50));
        $query->execute($parameters);
        $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->getTimestamp();
        $stats = $db->prepare("SELECT COUNT(*) AS today,
                SUM(CASE WHEN action IN ('login.failed', 'login.rate_limited') THEN 1 ELSE 0 END) AS failed_logins,
                COUNT(DISTINCT actor_id) AS actors FROM audit_events WHERE created_at >= ?");
        $stats->execute([$today]);
        return ['items' => $query->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page,
            'stats' => $stats->fetch() ?: ['today' => 0, 'failed_logins' => 0, 'actors' => 0]];
    }

    public static function label(string $action): string
    {
        return self::LABELS[$action] ?? $action;
    }

    public static function group(string $action): string
    {
        return self::GROUPS[strstr($action, '.', true) ?: $action] ?? 'Lainnya';
    }
}

/** Read-only health and configuration summary for the settings page. */
final class SystemStatus
{
    public function __construct(private readonly App $app)
    {
    }

    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        $db = $this->app->db();
        $mail = is_array($this->app->config['mail'] ?? null) ? $this->app->config['mail'] : [];
        $ai = is_array($this->app->config['ai'] ?? null) ? $this->app->config['ai'] : [];
        $automation = $db->query('SELECT enabled, updated_at FROM calendar_automation WHERE id = 1')->fetch() ?: null;
        $dbFile = $this->app->storage . '/app.sqlite';
        return [
            'environment' => $this->app->environment,
            'base_url' => $this->app->baseUrl,
            'php' => PHP_VERSION,
            'sqlite' => (string) $db->query('SELECT sqlite_version()')->fetchColumn(),
            'db_size' => is_file($dbFile) ? (int) filesize($dbFile) : 0,
            'migration' => (string) $db->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn(),
            'mail_configured' => Mailer::configured($this->app),
            'mail_transport' => (string) ($mail['transport'] ?? '—'),
            'mail_pending' => (int) $db->query("SELECT COUNT(*) FROM mail_jobs WHERE status IN ('pending', 'processing')")->fetchColumn(),
            'mail_failed' => (int) $db->query("SELECT COUNT(*) FROM mail_jobs WHERE status = 'failed'")->fetchColumn(),
            'ai_configured' => Gemini::configured($this->app),
            'ai_model' => is_string($ai['model'] ?? null) ? $ai['model'] : '—',
            'image_configured' => GeminiImage::configured($this->app),
            'image_model' => is_string($ai['image_model'] ?? null) ? $ai['image_model'] : '—',
            'ai_queue' => (int) $db->query("SELECT COUNT(*) FROM ai_drafts WHERE status IN ('queued', 'processing')")->fetchColumn(),
            'automation' => $automation !== null && (int) $automation['enabled'] === 1,
            'counts' => [
                'users' => (int) $db->query('SELECT COUNT(*) FROM users WHERE is_active = 1')->fetchColumn(),
                'companies' => (int) $db->query("SELECT COUNT(*) FROM companies WHERE status = 'active'")->fetchColumn(),
                'content' => (int) $db->query('SELECT COUNT(*) FROM content_items WHERE deleted_at IS NULL')->fetchColumn(),
                'accounts' => (int) $db->query('SELECT COUNT(*) FROM social_accounts')->fetchColumn(),
            ],
            'session_idle_minutes' => (int) ($this->app->config['session_idle_seconds'] / 60),
            'session_lifetime_hours' => round($this->app->config['session_lifetime_seconds'] / 3600, 1),
        ];
    }
}
