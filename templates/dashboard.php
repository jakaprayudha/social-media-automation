<?php
declare(strict_types=1);
$selectedCompany = $dashboard['selected_company'];
$scopeName = $selectedCompany === null ? 'Semua perusahaan' : $selectedCompany['name'];
$total = (int) $dashboard['total_content'];
$timing = $dashboard['timing'];
$metrics = $dashboard['metrics'];
$distribution = Dashboard::distribution($dashboard['statuses']);
$percent = static fn (int $value, int $of): int => $of > 0 ? (int) round($value / $of * 100) : 0;
$number = static fn (int $value): string => number_format($value, 0, ',', '.');
$jakarta = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
$hour = (int) $jakarta->format('G');
$greeting = match (true) { $hour < 11 => 'Selamat pagi', $hour < 15 => 'Selamat siang', $hour < 18 => 'Selamat sore', default => 'Selamat malam' };
$months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$today = $days[(int) $jakarta->format('w')] . ', ' . $jakarta->format('j') . ' ' . $months[(int) $jakarta->format('n') - 1] . ' ' . $jakarta->format('Y');
$companyQuery = $selectedCompany === null ? '' : '&company=' . (int) $selectedCompany['id'];
$sectionUrl = static fn (string $section, string $extra = ''): string => $app->url('admin') . '&section=' . $section . $extra;
$trendMax = max(1, ...array_column($dashboard['trend'], 'count'));
$trendTotal = array_sum(array_column($dashboard['trend'], 'count'));
$aiGenerated = $dashboard['ai']['generated'] ?? 0;
$aiPending = ($dashboard['ai']['queued'] ?? 0) + ($dashboard['ai']['processing'] ?? 0);
$aiFailed = $dashboard['ai']['failed'] ?? 0;
$activeCampaigns = $dashboard['campaign_counts']['active'] ?? 0;
$readyShare = $percent($distribution['ready'] + $distribution['published'], $total);

// Plain-language insights derived from the numbers above, most urgent first.
$insights = [];
if ($metrics['failed'] > 0) {
    $insights[] = ['critical', 'clock', $number($metrics['failed']) . ' konten gagal', 'Periksa penyebabnya dan jadwalkan ulang agar tidak terlewat.', $sectionUrl('content', '&status=failed' . $companyQuery)];
}
if ($timing['overdue'] > 0) {
    $insights[] = ['warning', 'calendar', $number($timing['overdue']) . ' konten melewati tanggal rencana', 'Statusnya belum terjadwal atau terbit. Perbarui tanggal atau lanjutkan prosesnya.', $sectionUrl('calendar', $companyQuery)];
}
if ($metrics['review'] > 0) {
    $insights[] = ['warning', 'shield', $number($metrics['review']) . ' konten menunggu review', 'Review lebih cepat menjaga jadwal tayang tetap aman.', $sectionUrl('content', '&status=pending_review' . $companyQuery)];
}
if ($total > 0 && $timing['next_week'] === 0) {
    $insights[] = ['info', 'send', 'Belum ada konten untuk 7 hari ke depan', 'Tambahkan rencana di kalender agar akun tetap aktif minggu ini.', $sectionUrl('calendar', $companyQuery)];
}
if ($timing['unplanned'] > 0) {
    $insights[] = ['info', 'list', $number($timing['unplanned']) . ' konten belum punya tanggal', 'Beri tanggal rencana agar muncul di kalender.', $sectionUrl('content', $companyQuery)];
}
if ($total > 0 && $timing['without_campaign'] > 0 && $percent($timing['without_campaign'], $total) >= 50) {
    $insights[] = ['info', 'flag', $percent($timing['without_campaign'], $total) . '% konten belum masuk kampanye', 'Kelompokkan ke kampanye agar tujuan dan periodenya jelas.', $sectionUrl('campaigns', $companyQuery)];
}
if ($aiPending > 0) {
    $insights[] = ['info', 'spark', $number($aiPending) . ' brief AI sedang diproses', 'Hasil muncul di Studio AI setelah worker selesai.', $sectionUrl('ai', $companyQuery)];
}
if ($insights === []) {
    $insights[] = ['good', 'check', 'Semua terkendali', $total === 0 ? 'Mulai dengan menambahkan ide pertama di kalender.' : 'Tidak ada konten gagal, terlambat, atau menunggu review.', $sectionUrl('calendar', $companyQuery)];
}
?>
<section class="dash-hero">
    <div class="dash-hero-copy">
        <span class="dash-date"><?= icon('calendar') ?><?= escape($today) ?></span>
        <span class="dash-greet"><?= escape($greeting) ?>, <?= escape(explode(' ', trim((string) $user['name']))[0] ?: 'Admin') ?> 👋</span>
        <h1>Dashboard</h1>
        <p><?= $total === 0
            ? 'Ruang kerja masih kosong. Mulai dengan menambahkan ide atau brief pertama.'
            : 'Ada ' . $number($total) . ' konten di ' . escape(mb_strtolower($scopeName) === 'semua perusahaan' ? 'semua merek' : $scopeName) . ', dengan ' . $number($timing['next_week']) . ' rencana dalam 7 hari ke depan.' ?></p>
        <div class="quick-actions">
            <a class="quick-action primary" href="<?= escape($sectionUrl('calendar', $companyQuery)) ?>"><?= icon('calendar') ?> Tambah konten</a>
            <a class="quick-action" href="<?= escape($sectionUrl('ai', $companyQuery)) ?>"><?= icon('spark') ?> Studio AI</a>
            <a class="quick-action" href="<?= escape($sectionUrl('campaigns', $companyQuery)) ?>"><?= icon('flag') ?> Kampanye</a>
            <a class="quick-action" href="<?= escape($sectionUrl('content', $companyQuery)) ?>"><?= icon('list') ?> Ide &amp; draft</a>
        </div>
    </div>
    <form class="company-filter dash-filter" method="get" action="<?= escape($app->basePath() . '/index.php') ?>">
        <input type="hidden" name="page" value="admin">
        <input type="hidden" name="section" value="dashboard">
        <label for="company-filter">Lingkup perusahaan</label>
        <div><select name="company" id="company-filter">
            <option value="all" <?= $selectedCompany === null ? 'selected' : '' ?>>Semua perusahaan</option>
            <?php foreach ($dashboard['companies'] as $company): ?>
                <option value="<?= (int) $company['id'] ?>" <?= $selectedCompany !== null && (int) $selectedCompany['id'] === (int) $company['id'] ? 'selected' : '' ?>><?= escape($company['name']) ?></option>
            <?php endforeach ?>
        </select><button type="submit">Terapkan</button></div>
        <small>Diperbarui <?= escape(dashboardTime($dashboard['captured_at'], 'Asia/Jakarta')) ?> WIB</small>
    </form>
</section>

<section class="metric-grid" aria-label="Ringkasan status konten">
    <?php foreach (Dashboard::METRICS as $key => $metric): ?>
        <article class="metric-card metric-<?= escape($key) ?>">
            <div><span><?= escape($metric['label']) ?></span><i><?= icon($metric['icon']) ?></i></div>
            <strong data-metric="<?= escape($key) ?>"><?= number_format($dashboard['metrics'][$key], 0, ',', '.') ?></strong>
            <span class="metric-meter" aria-hidden="true"><span class="meter-w-<?= min(100, (int) (ceil($percent($metrics[$key], $total) / 5) * 5)) ?>"></span></span>
            <small><?= $percent($metrics[$key], $total) ?>% dari total<?= $key === 'drafts' ? ' · brief, draft AI & revisi' : '' ?></small>
        </article>
    <?php endforeach ?>
</section>

<div class="dash-grid dash-grid-2">
    <section class="dashboard-panel" aria-labelledby="insight-title">
        <div class="panel-heading"><div><h2 id="insight-title">Insight &amp; rekomendasi</h2><p>Disusun otomatis dari data <?= escape($scopeName) ?>.</p></div><span class="count-chip"><?= count($insights) ?> catatan</span></div>
        <ul class="insight-list">
            <?php foreach ($insights as [$tone, $icon, $title, $text, $url]): ?>
                <li class="insight insight-<?= $tone ?>">
                    <span class="insight-icon"><?= icon($icon) ?></span>
                    <div><strong><?= escape($title) ?></strong><span><?= escape($text) ?></span></div>
                    <a href="<?= escape($url) ?>" aria-label="Tindak lanjuti: <?= escape($title) ?>"><?= icon('arrow') ?></a>
                </li>
            <?php endforeach ?>
        </ul>
    </section>

    <section class="dashboard-panel" aria-labelledby="pipeline-title">
        <div class="panel-heading"><div><h2 id="pipeline-title">Distribusi status</h2><p><?= $readyShare ?>% konten sudah disetujui, terjadwal, atau terbit.</p></div><span class="count-chip"><?= $number($total) ?> item</span></div>
        <div class="pipeline">
            <?php if ($total === 0): ?>
                <div class="stack-bar stack-empty" aria-hidden="true"></div>
            <?php else: ?>
                <div class="stack-bar" role="img" aria-label="Distribusi status: <?= escape(implode(', ', array_map(static fn (string $key): string => Dashboard::DISTRIBUTION[$key]['label'] . ' ' . $distribution[$key], array_keys(array_filter($distribution))))) ?>">
                    <?php foreach ($distribution as $key => $count): if ($count === 0) { continue; } ?>
                        <span class="seg seg-<?= $key ?> flex-<?= max(1, min(100, $percent($count, $total))) ?>" tabindex="0" data-tip="<?= escape(Dashboard::DISTRIBUTION[$key]['label'] . ': ' . $number($count) . ' (' . $percent($count, $total) . '%)') ?>"></span>
                    <?php endforeach ?>
                </div>
            <?php endif ?>
            <ul class="legend">
                <?php foreach (Dashboard::DISTRIBUTION as $key => $group): ?>
                    <li class="<?= $distribution[$key] === 0 ? 'is-zero' : '' ?>"><i class="swatch seg-<?= $key ?>"></i><span><?= escape($group['label']) ?></span><b><?= $number($distribution[$key]) ?></b></li>
                <?php endforeach ?>
            </ul>
        </div>
        <div class="mini-stats">
            <div><strong><?= $number($timing['created_week']) ?></strong><span>Dibuat 7 hari terakhir</span></div>
            <div><strong><?= $number($timing['next_week']) ?></strong><span>Rencana 7 hari ke depan</span></div>
            <div><strong><?= $number($timing['unplanned']) ?></strong><span>Belum punya tanggal</span></div>
        </div>
    </section>
</div>

<div class="dash-grid dash-grid-2">
    <section class="dashboard-panel" aria-labelledby="trend-title">
        <div class="panel-heading"><div><h2 id="trend-title">Produktivitas 8 minggu</h2><p>Konten baru per minggu (Senin–Minggu, WIB).</p></div><span class="count-chip"><?= $number($trendTotal) ?> konten</span></div>
        <div class="trend-chart" aria-hidden="true">
            <?php foreach ($dashboard['trend'] as $index => $week): $height = $week['count'] === 0 ? 0 : max(4, (int) round($week['count'] / $trendMax * 100)); ?>
                <div class="trend-col<?= $index === count($dashboard['trend']) - 1 ? ' is-current' : '' ?>" tabindex="0" data-tip="Minggu <?= escape($week['label']) ?>: <?= $number($week['count']) ?> konten">
                    <span class="trend-value"><?= $week['count'] > 0 && $week['count'] === $trendMax ? $number($week['count']) : '' ?></span>
                    <span class="trend-bar h-<?= (int) (ceil($height / 5) * 5) ?>"></span>
                    <span class="trend-label"><?= escape($week['label']) ?></span>
                </div>
            <?php endforeach ?>
        </div>
        <table class="visually-hidden"><caption>Konten baru per minggu</caption><thead><tr><th scope="col">Minggu mulai</th><th scope="col">Jumlah</th></tr></thead><tbody>
            <?php foreach ($dashboard['trend'] as $week): ?><tr><td><?= escape($week['label']) ?></td><td><?= $week['count'] ?></td></tr><?php endforeach ?>
        </tbody></table>
    </section>

    <section class="dashboard-panel" aria-labelledby="upcoming-title">
        <div class="panel-heading"><div><h2 id="upcoming-title">Jadwal 14 hari ke depan</h2><p>Berdasarkan jadwal atau tanggal rencana.</p></div><span class="count-chip"><?= $number($timing['next_two_weeks']) ?> konten</span></div>
        <?php if ($dashboard['upcoming'] === []): ?>
            <div class="dashboard-empty"><?= icon('calendar') ?><h3>Belum ada rencana</h3><p>Tambahkan konten dengan tanggal rencana di kalender.</p></div>
        <?php else: ?>
            <ul class="agenda">
                <?php foreach ($dashboard['upcoming'] as $item):
                    $date = (new DateTimeImmutable('@' . (int) $item['due_at']))->setTimezone(new DateTimeZone($item['timezone']));
                ?>
                    <li>
                        <span class="agenda-date"><b><?= $date->format('j') ?></b><?= escape(mb_substr($months[(int) $date->format('n') - 1], 0, 3)) ?></span>
                        <div><strong><?= escape($item['title']) ?></strong><small><?= escape($item['company_name']) ?> · <?= $date->format('H:i') ?></small></div>
                        <span class="status-pill status-<?= escape($item['status']) ?>"><?= escape(Dashboard::STATUSES[$item['status']]) ?></span>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
        <a class="panel-link" href="<?= escape($sectionUrl('calendar', $companyQuery)) ?>">Buka kalender <?= icon('arrow') ?></a>
    </section>
</div>

<div class="dash-grid dash-grid-2">
    <section class="dashboard-panel" aria-labelledby="campaign-title">
        <div class="panel-heading"><div><h2 id="campaign-title">Kampanye aktif</h2><p>Progres = konten disetujui, terjadwal, atau terbit.</p></div><span class="count-chip"><?= $number($activeCampaigns) ?> aktif</span></div>
        <?php if ($dashboard['active_campaigns'] === []): ?>
            <div class="dashboard-empty"><?= icon('flag') ?><h3>Tidak ada kampanye aktif</h3><p>Buat kampanye untuk mengelompokkan konten berdasarkan tujuan dan periode.</p></div>
        <?php else: ?>
            <ul class="campaign-progress">
                <?php foreach ($dashboard['active_campaigns'] as $campaign):
                    $progress = $percent((int) $campaign['ready'], (int) $campaign['total']);
                    $end = new DateTimeImmutable($campaign['end_date'], new DateTimeZone($campaign['timezone']));
                    $daysLeft = (int) floor(($end->setTime(23, 59, 59)->getTimestamp() - time()) / 86400);
                ?>
                    <li>
                        <div class="campaign-row"><strong><?= escape($campaign['name']) ?></strong><span><?= $daysLeft >= 0 ? $daysLeft . ' hari lagi' : 'Periode berakhir' ?></span></div>
                        <small><?= escape($campaign['company_name']) ?> · <?= (int) $campaign['ready'] ?>/<?= (int) $campaign['total'] ?> konten siap</small>
                        <span class="progress" role="img" aria-label="Progres <?= $progress ?>%"><span class="meter-w-<?= (int) (ceil($progress / 5) * 5) ?>"></span></span>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
        <a class="panel-link" href="<?= escape($sectionUrl('campaigns', $companyQuery)) ?>">Kelola kampanye <?= icon('arrow') ?></a>
    </section>

    <section class="dashboard-panel" aria-labelledby="ai-title">
        <div class="panel-heading"><div><h2 id="ai-title">Studio AI</h2><p>Aktivitas generasi teks dan gambar.</p></div><span class="count-chip"><?= icon('spark') ?> Gemini</span></div>
        <div class="ai-stats">
            <div class="ai-stat"><span class="ai-stat-icon tone-purple"><?= icon('file') ?></span><strong><?= $number($aiGenerated) ?></strong><small>Draft teks dihasilkan</small></div>
            <div class="ai-stat"><span class="ai-stat-icon tone-pink"><?= icon('image') ?></span><strong><?= $number($dashboard['ai_images']) ?></strong><small>Gambar dihasilkan</small></div>
            <div class="ai-stat"><span class="ai-stat-icon tone-blue"><?= icon('clock') ?></span><strong><?= $number($aiPending) ?></strong><small>Dalam antrean</small></div>
            <div class="ai-stat"><span class="ai-stat-icon tone-red"><?= icon('shield') ?></span><strong><?= $number($aiFailed) ?></strong><small>Generasi gagal</small></div>
        </div>
        <a class="panel-link" href="<?= escape($sectionUrl('ai', $companyQuery)) ?>">Buka Studio AI <?= icon('arrow') ?></a>
    </section>
</div>

<section class="dashboard-panel companies-panel" aria-labelledby="companies-title">
    <div class="panel-heading"><div><h2 id="companies-title">Ruang kerja perusahaan</h2><p>Status konten dan akun dipisahkan untuk setiap merek.</p></div><span class="count-chip"><?= count($dashboard['visible_companies']) ?> perusahaan</span></div>
    <div class="company-grid">
        <?php foreach ($dashboard['visible_companies'] as $company):
            $companyId = (int) $company['id'];
            $companyStatuses = $dashboard['by_company'][$companyId];
            $companyMetrics = Dashboard::metricCounts($companyStatuses);
            $companyTotal = array_sum($companyStatuses);
            $companyDistribution = Dashboard::distribution($companyStatuses);
            $words = preg_split('/\s+/u', trim((string) $company['name']), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
            $initials = count($words) > 1
                ? implode('', array_map(static fn (string $word): string => mb_substr($word, 0, 1), array_slice($words, 0, 3)))
                : mb_substr($words[0], 0, 2);
            $initials = mb_strtoupper($initials);
        ?>
            <article class="company-card">
                <div class="company-card-title"><span class="company-symbol company-tone-<?= $companyId % 3 ?>"><?= escape($initials) ?></span><div><h3><?= escape($company['name']) ?></h3><span><?= escape($company['timezone']) ?> · <?= $company['status'] === 'active' ? 'Aktif' : 'Nonaktif' ?></span></div></div>
                <div class="company-summary"><span><strong><?= $companyTotal ?></strong> Total konten</span><span><strong><?= $companyMetrics['review'] ?></strong> Perlu review</span><span><strong><?= $companyMetrics['failed'] ?></strong> Gagal</span></div>
                <div class="stack-bar stack-thin<?= $companyTotal === 0 ? ' stack-empty' : '' ?>" aria-hidden="true">
                    <?php foreach ($companyDistribution as $key => $count): if ($count === 0) { continue; } ?>
                        <span class="seg seg-<?= $key ?> flex-<?= max(1, min(100, $percent($count, $companyTotal))) ?>" data-tip="<?= escape(Dashboard::DISTRIBUTION[$key]['label'] . ': ' . $count) ?>"></span>
                    <?php endforeach ?>
                </div>
                <ul class="channel-list">
                    <?php foreach (Dashboard::PLATFORMS as $platform => $label):
                        $channel = $dashboard['channels'][$companyId][$platform];
                    ?>
                        <li><span><?= escape($label) ?></span><span class="<?= $channel['total'] === 0 ? 'channel-empty' : ($channel['connected'] === $channel['total'] ? 'channel-connected' : 'channel-attention') ?>"><?= $channel['total'] === 0 ? 'Belum ditambahkan' : $channel['connected'] . '/' . $channel['total'] . ' terhubung' ?></span></li>
                    <?php endforeach ?>
                </ul>
                <a class="company-detail-link" href="<?= escape($app->url('admin') . '&section=dashboard&company=' . $companyId) ?>">Lihat ringkasan merek <?= icon('arrow') ?></a>
            </article>
        <?php endforeach ?>
    </div>
    <?php if ($dashboard['visible_companies'] === []): ?><p class="dashboard-empty">Belum ada perusahaan yang terdaftar.</p><?php endif ?>
</section>

<div class="dashboard-bottom">
    <section class="dashboard-panel" aria-labelledby="recent-title">
        <div class="panel-heading"><div><h2 id="recent-title">Konten terbaru</h2><p>Maksimal 8 item, berdasarkan perubahan terakhir.</p></div><span class="count-chip"><?= $dashboard['total_content'] ?> item</span></div>
        <?php if ($dashboard['recent_content'] === []): ?>
            <div class="dashboard-empty"><?= icon('file') ?><h3>Belum ada konten</h3><p>Konten akan muncul di sini setelah fitur editorial digunakan untuk <?= escape($scopeName) ?>.</p></div>
        <?php else: ?>
            <div class="table-scroll"><table class="content-table"><caption class="visually-hidden">Konten terbaru untuk <?= escape($scopeName) ?></caption><thead><tr><th scope="col">Konten / perusahaan</th><th scope="col">Status</th><th scope="col">Pemilik / diperbarui</th></tr></thead><tbody>
                <?php foreach ($dashboard['recent_content'] as $content): ?>
                    <tr><td><strong><?= escape($content['title']) ?></strong><small><?= escape($content['company_name']) ?></small></td><td><span class="status-pill status-<?= escape($content['status']) ?>"><?= escape(Dashboard::STATUSES[$content['status']]) ?></span></td><td><?= escape($content['owner_name']) ?><small><?= escape(dashboardTime((int) $content['updated_at'], $content['timezone'])) ?><br><?= escape($content['timezone']) ?></small></td></tr>
                <?php endforeach ?>
            </tbody></table></div>
        <?php endif ?>
    </section>
    <section class="dashboard-panel attention-panel" aria-labelledby="attention-title">
        <div class="panel-heading"><div><h2 id="attention-title">Kesehatan operasional</h2><p>Kondisi dalam lingkup terpilih.</p></div></div>
        <ul class="attention-list">
            <li><?= icon('shield') ?><div><strong><?= $metrics['review'] ?> menunggu review</strong><span>Perlu persetujuan sebelum publikasi.</span></div></li>
            <li><?= icon('calendar') ?><div><strong><?= $timing['overdue'] ?> lewat tanggal rencana</strong><span><?= $timing['overdue'] > 0 ? 'Belum disetujui atau terjadwal padahal tanggalnya sudah lewat.' : 'Semua rencana masih sesuai jadwal.' ?></span></div></li>
            <li><?= icon('clock') ?><div><strong><?= $metrics['failed'] ?> konten gagal</strong><span><?= $metrics['failed'] > 0 ? 'Perlu pemeriksaan dan tindak lanjut tim.' : 'Tidak ada item berstatus gagal.' ?></span></div></li>
            <li><?= icon('link') ?><div><strong><?= $dashboard['connected_accounts'] ?>/<?= $dashboard['total_accounts'] ?> akun terhubung</strong><span><?= $dashboard['total_accounts'] === 0 ? 'Belum ada akun kanal yang ditambahkan.' : 'Status tersimpan; bukan pemeriksaan API live.' ?></span></div></li>
        </ul>
        <p class="metric-footnote">Dihitung per item konten, bukan per posting. Disetujui: <?= $dashboard['statuses']['approved'] ?> · Diproses: <?= $dashboard['statuses']['processing'] ?> · Dibatalkan: <?= $dashboard['statuses']['cancelled'] ?>.</p>
    </section>
</div>
