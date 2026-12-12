<?php
declare(strict_types=1);

final class Dashboard
{
    public const STATUSES = [
        'idea' => 'Ide', 'brief' => 'Brief', 'ai_draft' => 'Draft AI',
        'pending_review' => 'Menunggu review', 'needs_revision' => 'Perlu revisi',
        'approved' => 'Disetujui', 'scheduled' => 'Terjadwal', 'processing' => 'Sedang diproses',
        'published' => 'Terbit', 'failed' => 'Gagal', 'cancelled' => 'Dibatalkan',
    ];
    public const METRICS = [
        'ideas' => ['label' => 'Ide', 'icon' => 'spark', 'statuses' => ['idea']],
        'drafts' => ['label' => 'Draft & revisi', 'icon' => 'file', 'statuses' => ['brief', 'ai_draft', 'needs_revision']],
        'review' => ['label' => 'Menunggu review', 'icon' => 'shield', 'statuses' => ['pending_review']],
        'scheduled' => ['label' => 'Terjadwal', 'icon' => 'calendar', 'statuses' => ['scheduled']],
        'published' => ['label' => 'Terbit', 'icon' => 'send', 'statuses' => ['published']],
        'failed' => ['label' => 'Gagal', 'icon' => 'clock', 'statuses' => ['failed']],
    ];
    public const PLATFORMS = ['tiktok' => 'TikTok', 'instagram' => 'Instagram', 'facebook' => 'Facebook Page'];

    public function __construct(private readonly App $app)
    {
    }

    /** @return list<array<string, mixed>> */
    public function companies(): array
    {
        return $this->app->db()->query('SELECT id, name, slug, timezone, status FROM companies ORDER BY id')->fetchAll();
    }

    /** @return array<string, mixed> */
    public function snapshot(?int $companyId): array
    {
        // A read transaction keeps all dashboard panels on the same database snapshot.
        $db = $this->app->db();
        $db->beginTransaction();
        try {
            $companies = $this->companies();
            $selected = null;
            if ($companyId !== null) {
                foreach ($companies as $company) {
                    if ((int) $company['id'] === $companyId) {
                        $selected = $company;
                        break;
                    }
                }
                if ($selected === null) {
                    throw new InvalidArgumentException('Unknown company.');
                }
            }
            $visible = $selected === null ? $companies : [$selected];
            $scope = $companyId === null ? '' : ' WHERE company_id = ?';
            $parameters = $companyId === null ? [] : [$companyId];
            $counts = $db->prepare('SELECT company_id, status, COUNT(*) AS count FROM content_items'
                . ' WHERE deleted_at IS NULL' . ($companyId === null ? '' : ' AND company_id = ?')
                . ' GROUP BY company_id, status');
            $counts->execute($parameters);
            $statusTotals = array_fill_keys(array_keys(self::STATUSES), 0);
            $byCompany = [];
            foreach ($visible as $company) {
                $byCompany[(int) $company['id']] = array_fill_keys(array_keys(self::STATUSES), 0);
            }
            foreach ($counts->fetchAll() as $row) {
                $statusTotals[$row['status']] += (int) $row['count'];
                $byCompany[(int) $row['company_id']][$row['status']] = (int) $row['count'];
            }
            $accounts = $db->prepare('SELECT company_id, platform, connection_status, COUNT(*) AS count FROM social_accounts'
                . $scope . ' GROUP BY company_id, platform, connection_status');
            $accounts->execute($parameters);
            $channels = [];
            foreach ($visible as $company) {
                foreach (self::PLATFORMS as $platform => $label) {
                    $channels[(int) $company['id']][$platform] = ['total' => 0, 'connected' => 0];
                }
            }
            $totalAccounts = 0;
            $connectedAccounts = 0;
            foreach ($accounts->fetchAll() as $row) {
                $channel = &$channels[(int) $row['company_id']][$row['platform']];
                $channel['total'] += (int) $row['count'];
                $totalAccounts += (int) $row['count'];
                if ($row['connection_status'] === 'connected') {
                    $channel['connected'] += (int) $row['count'];
                    $connectedAccounts += (int) $row['count'];
                }
                unset($channel);
            }
            $recent = $db->prepare('SELECT c.id, c.title, c.status, c.updated_at, co.name AS company_name,
                co.timezone, u.name AS owner_name FROM content_items c
                JOIN companies co ON co.id = c.company_id JOIN users u ON u.id = c.owner_id'
                . ' WHERE c.deleted_at IS NULL' . ($companyId === null ? '' : ' AND c.company_id = ?')
                . ' ORDER BY c.updated_at DESC, c.id DESC LIMIT 8');
            $recent->execute($parameters);
            $insights = $this->insights($db, $companyId);
            $data = $insights + [
                'companies' => $companies, 'visible_companies' => $visible, 'selected_company' => $selected,
                'statuses' => $statusTotals, 'by_company' => $byCompany, 'channels' => $channels,
                'metrics' => self::metricCounts($statusTotals), 'total_content' => array_sum($statusTotals),
                'total_accounts' => $totalAccounts, 'connected_accounts' => $connectedAccounts,
                'recent_content' => $recent->fetchAll(), 'captured_at' => time(),
            ];
            $db->commit();
            return $data;
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    /** Groups for the status distribution bar, in a fixed (validated) color order. */
    public const DISTRIBUTION = [
        'ideas' => ['label' => 'Ide', 'statuses' => ['idea']],
        'drafts' => ['label' => 'Draft & revisi', 'statuses' => ['brief', 'ai_draft', 'needs_revision']],
        'review' => ['label' => 'Menunggu review', 'statuses' => ['pending_review']],
        'ready' => ['label' => 'Disetujui & terjadwal', 'statuses' => ['approved', 'scheduled', 'processing']],
        'published' => ['label' => 'Terbit', 'statuses' => ['published']],
        'failed' => ['label' => 'Gagal', 'statuses' => ['failed']],
        'cancelled' => ['label' => 'Dibatalkan', 'statuses' => ['cancelled']],
    ];
    private const OPEN_STATUSES = ['idea', 'brief', 'ai_draft', 'pending_review', 'needs_revision', 'approved'];
    private const TREND_WEEKS = 8;

    /** @return array<string, mixed> */
    private function insights(PDO $db, ?int $companyId): array
    {
        $now = time();
        $scope = $companyId === null ? '' : ' AND c.company_id = ?';
        $parameters = $companyId === null ? [] : [$companyId];
        $due = 'COALESCE(c.scheduled_at, c.planned_at)';
        $open = "'" . implode("', '", self::OPEN_STATUSES) . "'";

        $upcoming = $db->prepare("SELECT c.id, c.title, c.status, $due AS due_at, co.name AS company_name, co.timezone
            FROM content_items c JOIN companies co ON co.id = c.company_id
            WHERE c.deleted_at IS NULL AND $due >= ? AND $due < ? AND c.status NOT IN ('published', 'cancelled')$scope
            ORDER BY due_at, c.id LIMIT 6");
        $upcoming->execute([$now, $now + 14 * 86400, ...$parameters]);
        $counts = $db->prepare("SELECT
                SUM(CASE WHEN $due >= ? AND $due < ? AND c.status NOT IN ('published', 'cancelled') THEN 1 ELSE 0 END) AS next_week,
                SUM(CASE WHEN $due >= ? AND $due < ? AND c.status NOT IN ('published', 'cancelled') THEN 1 ELSE 0 END) AS next_two_weeks,
                SUM(CASE WHEN $due < ? AND c.status IN ($open) THEN 1 ELSE 0 END) AS overdue,
                SUM(CASE WHEN $due IS NULL AND c.status IN ($open) THEN 1 ELSE 0 END) AS unplanned,
                SUM(CASE WHEN c.campaign_id IS NULL AND c.status NOT IN ('cancelled') THEN 1 ELSE 0 END) AS without_campaign,
                SUM(CASE WHEN c.created_at >= ? THEN 1 ELSE 0 END) AS created_week
            FROM content_items c WHERE c.deleted_at IS NULL$scope");
        $counts->execute([$now, $now + 7 * 86400, $now, $now + 14 * 86400, $now, $now - 7 * 86400, ...$parameters]);
        $timing = array_map('intval', $counts->fetch() ?: []);

        // Weekly creation trend, Monday-based weeks in Asia/Jakarta.
        $zone = new DateTimeZone('Asia/Jakarta');
        $thisWeek = (new DateTimeImmutable('now', $zone))->modify('monday this week')->setTime(0, 0);
        $weeks = [];
        for ($index = self::TREND_WEEKS - 1; $index >= 0; $index--) {
            $start = $thisWeek->modify('-' . $index . ' week');
            $weeks[] = ['start' => $start->getTimestamp(), 'label' => $start->format('d/m'), 'count' => 0];
        }
        $created = $db->prepare('SELECT c.created_at FROM content_items c WHERE c.deleted_at IS NULL AND c.created_at >= ?' . $scope);
        $created->execute([$weeks[0]['start'], ...$parameters]);
        foreach ($created->fetchAll(PDO::FETCH_COLUMN) as $timestamp) {
            for ($index = self::TREND_WEEKS - 1; $index >= 0; $index--) {
                if ((int) $timestamp >= $weeks[$index]['start']) {
                    $weeks[$index]['count']++;
                    break;
                }
            }
        }

        $campaignScope = $companyId === null ? '' : ' AND ca.company_id = ?';
        $campaigns = $db->prepare("SELECT ca.id, ca.name, ca.start_date, ca.end_date, co.name AS company_name, co.timezone,
                (SELECT COUNT(*) FROM content_items i WHERE i.campaign_id = ca.id AND i.deleted_at IS NULL) AS total,
                (SELECT COUNT(*) FROM content_items i WHERE i.campaign_id = ca.id AND i.deleted_at IS NULL
                    AND i.status IN ('approved', 'scheduled', 'published')) AS ready
            FROM campaigns ca JOIN companies co ON co.id = ca.company_id
            WHERE ca.status = 'active'$campaignScope ORDER BY ca.end_date, ca.id LIMIT 4");
        $campaigns->execute($parameters);
        $campaignCounts = $db->prepare("SELECT status, COUNT(*) FROM campaigns ca WHERE 1 = 1$campaignScope GROUP BY status");
        $campaignCounts->execute($parameters);

        $aiScope = $companyId === null ? '' : ' WHERE d.company_id = ?';
        $ai = $db->prepare("SELECT d.status, COUNT(*) FROM ai_drafts d$aiScope GROUP BY d.status");
        $ai->execute($parameters);
        $aiImages = $db->prepare("SELECT COUNT(*) FROM ai_images i JOIN ai_drafts d ON d.id = i.draft_id
            WHERE i.status = 'generated'" . ($companyId === null ? '' : ' AND d.company_id = ?'));
        $aiImages->execute($parameters);

        return [
            'upcoming' => $upcoming->fetchAll(),
            'timing' => $timing + ['next_week' => 0, 'next_two_weeks' => 0, 'overdue' => 0, 'unplanned' => 0,
                'without_campaign' => 0, 'created_week' => 0],
            'trend' => $weeks,
            'active_campaigns' => $campaigns->fetchAll(),
            'campaign_counts' => array_map('intval', $campaignCounts->fetchAll(PDO::FETCH_KEY_PAIR)),
            'ai' => array_map('intval', $ai->fetchAll(PDO::FETCH_KEY_PAIR)),
            'ai_images' => (int) $aiImages->fetchColumn(),
        ];
    }

    /** @param array<string, int> $statuses @return array<string, int> */
    public static function distribution(array $statuses): array
    {
        $groups = [];
        foreach (self::DISTRIBUTION as $key => $group) {
            $groups[$key] = 0;
            foreach ($group['statuses'] as $status) {
                $groups[$key] += $statuses[$status];
            }
        }
        return $groups;
    }

    /** @param array<string, int> $statuses @return array<string, int> */
    public static function metricCounts(array $statuses): array
    {
        $counts = [];
        foreach (self::METRICS as $key => $metric) {
            $counts[$key] = 0;
            foreach ($metric['statuses'] as $status) {
                $counts[$key] += $statuses[$status];
            }
        }
        return $counts;
    }
}

function dashboardTime(int $timestamp, string $timezone): string
{
    return (new DateTimeImmutable('@' . $timestamp))->setTimezone(new DateTimeZone($timezone))->format('d/m/Y H:i');
}
