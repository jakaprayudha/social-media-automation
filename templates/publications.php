<?php
declare(strict_types=1);
$historyLink = static fn (array $overrides = []): string => $app->url('admin') . '&' . http_build_query(array_merge(
    ['section' => 'publications', 'company' => $selectedCompany['id'] ?? 'all', 'filter' => $historyFilter], $overrides));
$counts = $historyData['counts'];
$tones = ['published' => 'completed', 'failed' => 'failed', 'scheduled' => 'active', 'cancelled' => 'draft', 'all' => 'archived'];
?>
<div class="page-heading page-heading-actions">
    <div><span>PUBLIKASI</span><h1>Riwayat &amp; kegagalan</h1><p>Jejak setiap penjadwalan, publikasi, dan kegagalan, lengkap dengan siapa yang mencatat dan tautan postingannya.</p></div>
    <form class="inline-filter" method="get" action="<?= escape($app->basePath() . '/index.php') ?>">
        <input type="hidden" name="page" value="admin"><input type="hidden" name="section" value="publications"><input type="hidden" name="filter" value="<?= escape($historyFilter) ?>">
        <label class="visually-hidden" for="history-company">Perusahaan</label>
        <select id="history-company" name="company"><option value="all">Semua perusahaan</option><?php foreach ($editorialCompanies as $company): ?><option value="<?= (int) $company['id'] ?>" <?= $selectedCompany !== null && (int) $company['id'] === (int) $selectedCompany['id'] ? 'selected' : '' ?>><?= escape($company['name']) ?></option><?php endforeach ?></select>
        <button type="submit">Terapkan filter</button>
    </form>
</div>

<?php if ($historyData['failed_now'] > 0): ?>
    <div class="alert-banner"><?= icon('clock') ?><div><strong><?= $historyData['failed_now'] ?> konten masih berstatus gagal.</strong> Jadwalkan ulang atau batalkan dari antrean.</div><a class="calendar-secondary" href="<?= escape($app->url('admin') . '&section=queue#queue-failed-title') ?>">Buka antrean</a></div>
<?php endif ?>

<nav class="status-chips" aria-label="Filter riwayat">
    <?php foreach (Publishing::HISTORY_FILTERS as $value => $label):
        $count = match ($value) { 'all' => array_sum($counts), 'scheduled' => $counts['scheduled'] + $counts['unscheduled'] + $counts['retried'], default => $counts[$value] }; ?>
        <a class="status-chip<?= $historyFilter === $value ? ' is-active' : '' ?>" href="<?= escape($historyLink(['filter' => $value])) ?>"><?php if ($value !== 'all'): ?><i class="dot dot-<?= $value === 'scheduled' ? 'pending_review' : escape($value) ?>"></i><?php endif ?><?= escape($label) ?> <b><?= $count ?></b></a>
    <?php endforeach ?>
</nav>

<section class="dashboard-panel library-panel" aria-labelledby="history-title">
    <div class="panel-heading"><div><h2 id="history-title">Aktivitas publikasi</h2><p>Terbaru lebih dulu. Waktu mengikuti zona perusahaan.</p></div><span class="count-chip"><?= $historyData['total'] ?> catatan</span></div>
    <?php if ($historyData['items'] === []): ?>
        <div class="dashboard-empty"><?= icon('send') ?><h3>Belum ada aktivitas publikasi</h3><p>Aktivitas muncul setelah konten dijadwalkan atau ditandai terbit di menu Antrean &amp; jadwal.</p></div>
    <?php else: ?>
        <ol class="history-list">
            <?php foreach ($historyData['items'] as $entry): ?>
                <li class="history-item history-<?= escape($entry['action']) ?>">
                    <span class="history-icon"><?= icon(match ($entry['action']) { 'published' => 'send', 'failed' => 'close', 'cancelled' => 'close', default => 'calendar' }) ?></span>
                    <div class="history-body">
                        <div class="queue-title-row">
                            <?php if ($entry['deleted_at'] === null): ?><a class="row-title" href="<?= escape($app->url('admin') . '&section=content&id=' . (int) $entry['content_id'] . '#content-detail') ?>"><?= escape($entry['title']) ?></a><?php else: ?><span class="row-title"><?= escape($entry['title']) ?> (dihapus)</span><?php endif ?>
                            <strong class="history-action"><?= escape(Publishing::ACTIONS[$entry['action']] ?? $entry['action']) ?></strong>
                        </div>
                        <p class="history-meta"><?= escape($entry['company_name']) ?><?php if ($entry['account_name'] !== null): ?> · <?= escape((Dashboard::PLATFORMS[$entry['account_platform']] ?? '') . ' ' . $entry['account_name']) ?><?php endif ?> · oleh <?= escape($entry['actor_name'] ?? 'pengguna terhapus') ?> · <?= escape(dashboardTime((int) $entry['created_at'], $entry['timezone'])) ?></p>
                        <?php if ($entry['scheduled_for'] !== null): ?><p class="history-meta"><?= icon('clock') ?> Jadwal: <?= escape(dashboardTime((int) $entry['scheduled_for'], $entry['timezone'])) ?></p><?php endif ?>
                        <?php if ($entry['url'] !== ''): ?><p class="history-meta"><?= icon('link') ?> <a class="campaign-detail-link" href="<?= escape($entry['url']) ?>" target="_blank" rel="noopener noreferrer"><?= escape($entry['url']) ?></a></p><?php endif ?>
                        <?php if ($entry['note'] !== ''): ?><p class="queue-note"><?= icon('message') ?> <?= escape($entry['note']) ?></p><?php endif ?>
                        <?php if ($entry['action'] === 'failed' && $entry['content_status'] === 'failed' && $entry['deleted_at'] === null): ?>
                            <form method="post" action="<?= escape($historyLink(['p' => $historyData['page']])) ?>" class="history-retry">
                                <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="retry_content"><input type="hidden" name="content_id" value="<?= (int) $entry['content_id'] ?>">
                                <button class="calendar-secondary" type="submit">Kembalikan ke antrean</button>
                            </form>
                        <?php endif ?>
                    </div>
                </li>
            <?php endforeach ?>
        </ol>
    <?php endif ?>
    <?php if ($historyData['pages'] > 1): ?>
        <nav class="content-pagination" aria-label="Halaman riwayat">
            <?php if ($historyData['page'] > 1): ?><a class="calendar-secondary" href="<?= escape($historyLink(['p' => $historyData['page'] - 1])) ?>"><?= icon('back') ?> Sebelumnya</a><?php endif ?>
            <span>Halaman <?= $historyData['page'] ?> dari <?= $historyData['pages'] ?></span>
            <?php if ($historyData['page'] < $historyData['pages']): ?><a class="calendar-secondary" href="<?= escape($historyLink(['p' => $historyData['page'] + 1])) ?>">Berikutnya <?= icon('arrow') ?></a><?php endif ?>
        </nav>
    <?php endif ?>
</section>
