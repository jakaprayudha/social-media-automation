<?php
declare(strict_types=1);
$groups = $queueData['groups'];
$stats = $queueData['stats'];
$accountsByCompany = [];
foreach ($queueData['accounts'] as $account) {
    $accountsByCompany[(int) $account['company_id']][] = $account;
}
$localInput = static function (?int $timestamp, string $zone): string {
    $tz = new DateTimeZone($zone);
    if ($timestamp === null || $timestamp < time()) {
        return (new DateTimeImmutable('tomorrow 09:00', $tz))->format('Y-m-d\TH:i');
    }
    return (new DateTimeImmutable('@' . $timestamp))->setTimezone($tz)->format('Y-m-d\TH:i');
};
$dayLabel = static function (int $timestamp, string $zone): string {
    $tz = new DateTimeZone($zone);
    $day = (new DateTimeImmutable('@' . $timestamp))->setTimezone($tz);
    $today = new DateTimeImmutable('today', $tz);
    $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $diff = (int) $today->diff($day->setTime(0, 0))->format('%r%a');
    $prefix = match (true) { $diff < 0 => 'Terlewat · ', $diff === 0 => 'Hari ini · ', $diff === 1 => 'Besok · ', default => '' };
    return $prefix . $days[(int) $day->format('w')] . ', ' . $day->format('j') . ' ' . $months[(int) $day->format('n') - 1] . ' ' . $day->format('Y');
};
$hidden = static fn (array $item): string => '<input type="hidden" name="csrf" value="' . escape($csrf) . '"><input type="hidden" name="content_id" value="' . (int) $item['id'] . '">';
$accountSelect = static function (array $item, string $id) use ($accountsByCompany): string {
    $html = '<select id="' . escape($id) . '" name="account_id"><option value="">Belum ditentukan</option>';
    foreach ($accountsByCompany[(int) $item['company_id']] ?? [] as $account) {
        $html .= '<option value="' . (int) $account['id'] . '"' . ((int) $account['id'] === (int) $item['social_account_id'] ? ' selected' : '') . '>'
            . escape((Dashboard::PLATFORMS[$account['platform']] ?? $account['platform']) . ' · ' . $account['display_name']) . '</option>';
    }
    return $html . '</select>';
};
$queueAction = $queueBack;
$renderItem = static function (array $item, string $group) use ($hidden, $accountSelect, $localInput, $queueAction, $queueOpen, $app): void {
    $zone = $item['timezone'];
    $at = $item['scheduled_at'] === null ? null : (int) $item['scheduled_at'];
    $overdue = $group === 'scheduled' && $at !== null && $at < time();
    $prefix = 'q' . (int) $item['id'];
    ?>
    <article class="queue-item<?= $overdue ? ' is-overdue' : '' ?>" id="queue-<?= (int) $item['id'] ?>">
        <div class="queue-time">
            <?php if ($group === 'scheduled' && $at !== null): ?><strong><?= escape((new DateTimeImmutable('@' . $at))->setTimezone(new DateTimeZone($zone))->format('H:i')) ?></strong><small><?= escape($zone) ?></small>
            <?php elseif ($item['planned_at'] !== null): ?><small>Rencana</small><strong class="queue-date"><?= escape(dashboardTime((int) $item['planned_at'], $zone)) ?></strong>
            <?php else: ?><small>Belum ada tanggal</small><?php endif ?>
        </div>
        <div class="queue-main">
            <div class="queue-title-row"><a class="row-title" href="<?= escape($app->url('admin') . '&section=content&id=' . (int) $item['id'] . '#content-detail') ?>"><?= escape($item['title']) ?></a>
                <span class="status-pill status-<?= escape($item['status']) ?>"><?= escape($overdue ? 'Lewat jadwal' : Dashboard::STATUSES[$item['status']]) ?></span></div>
            <div class="platform-tags">
                <span class="platform-tag"><?= icon('building') ?> <?= escape($item['company_name']) ?></span>
                <?php if ($item['account_name'] !== null): ?><span class="platform-tag platform-<?= escape($item['account_platform']) ?>"><?= escape((Dashboard::PLATFORMS[$item['account_platform']] ?? '') . ' · ' . $item['account_name']) ?></span>
                <?php else: ?><span class="platform-tag platform-missing">Akun belum dipilih</span><?php endif ?>
                <?php if ($item['campaign_name'] !== null): ?><span class="platform-tag"><?= icon('flag') ?> <?= escape($item['campaign_name']) ?></span><?php endif ?>
                <span class="platform-tag"><?= escape(ContentEditor::FORMATS[$item['format']] ?? $item['format']) ?></span>
            </div>
            <?php if ($group === 'failed' && $item['last_note'] !== null && $item['last_note'] !== ''): ?><p class="queue-note"><?= icon('message') ?> <?= escape($item['last_note']) ?></p><?php endif ?>
            <details class="queue-actions"<?= $queueOpen === (int) $item['id'] ? ' open' : '' ?>>
                <summary><?= $group === 'approved' ? 'Jadwalkan / tandai terbit' : 'Kelola' ?></summary>
                <div class="queue-forms">
                    <?php if ($item['company_status'] !== 'active'): ?><p class="soft-note">Perusahaan nonaktif; aktifkan kembali untuk mengelola publikasi.</p><?php else: ?>
                        <form method="post" action="<?= escape($queueAction) ?>" class="queue-form">
                            <?= $hidden($item) ?><input type="hidden" name="action" value="schedule_content">
                            <h4><?= icon('calendar') ?> <?= $group === 'scheduled' ? 'Ubah jadwal' : 'Jadwalkan' ?></h4>
                            <div class="queue-fields">
                                <div><label for="<?= $prefix ?>-at">Tanggal &amp; jam (<?= escape($zone) ?>)</label><input id="<?= $prefix ?>-at" type="datetime-local" name="scheduled_at" required value="<?= escape($localInput($at ?? ($item['planned_at'] === null ? null : (int) $item['planned_at']), $zone)) ?>"></div>
                                <div><label for="<?= $prefix ?>-account">Akun kanal</label><?= $accountSelect($item, $prefix . '-account') ?></div>
                            </div>
                            <button class="calendar-primary" type="submit">Simpan jadwal</button>
                        </form>
                    <form method="post" action="<?= escape($queueAction) ?>" class="queue-form">
                        <?= $hidden($item) ?><input type="hidden" name="action" value="mark_published">
                        <h4><?= icon('send') ?> Tandai sudah terbit</h4>
                        <div class="queue-fields">
                            <div><label for="<?= $prefix ?>-url">Tautan postingan (opsional)</label><input id="<?= $prefix ?>-url" type="url" name="url" maxlength="500" placeholder="https://"></div>
                            <div><label for="<?= $prefix ?>-pnote">Catatan (opsional)</label><input id="<?= $prefix ?>-pnote" name="note" maxlength="1000"></div>
                        </div>
                        <button class="calendar-secondary" type="submit">Tandai terbit</button>
                    </form>
                    <div class="queue-minor">
                        <?php if ($group === 'scheduled'): ?>
                            <form method="post" action="<?= escape($queueAction) ?>" class="queue-inline">
                                <?= $hidden($item) ?><input type="hidden" name="action" value="mark_failed">
                                <label class="visually-hidden" for="<?= $prefix ?>-fnote">Alasan gagal</label><input id="<?= $prefix ?>-fnote" name="note" maxlength="1000" placeholder="Alasan gagal (wajib)" required>
                                <button class="text-button" type="submit">Tandai gagal</button>
                            </form>
                            <form method="post" action="<?= escape($queueAction) ?>"><?= $hidden($item) ?><input type="hidden" name="action" value="unschedule_content"><button class="text-button text-button-muted" type="submit">Batalkan jadwal</button></form>
                        <?php endif ?>
                        <?php if ($group === 'failed'): ?>
                            <form method="post" action="<?= escape($queueAction) ?>"><?= $hidden($item) ?><input type="hidden" name="action" value="retry_content"><button class="text-button text-button-muted" type="submit">Kembalikan ke siap dijadwalkan</button></form>
                        <?php endif ?>
                        <form method="post" action="<?= escape($queueAction) ?>" class="queue-inline">
                            <?= $hidden($item) ?><input type="hidden" name="action" value="cancel_content">
                            <label class="visually-hidden" for="<?= $prefix ?>-cnote">Alasan pembatalan</label><input id="<?= $prefix ?>-cnote" name="note" maxlength="1000" placeholder="Alasan pembatalan (opsional)">
                            <button class="text-button" type="submit">Batalkan publikasi</button>
                        </form>
                    </div>
                    <?php endif ?>
                </div>
            </details>
        </div>
    </article>
    <?php
};
?>
<div class="page-heading page-heading-actions">
    <div><span>PUBLIKASI</span><h1>Antrean &amp; jadwal</h1><p>Jadwalkan konten yang sudah disetujui, pilih akun kanalnya, lalu tandai terbit setelah diposting.</p></div>
    <form class="inline-filter" method="get" action="<?= escape($app->basePath() . '/index.php') ?>">
        <input type="hidden" name="page" value="admin"><input type="hidden" name="section" value="queue">
        <label class="visually-hidden" for="queue-company">Perusahaan</label>
        <select id="queue-company" name="company"><option value="all">Semua perusahaan</option><?php foreach ($editorialCompanies as $company): ?><option value="<?= (int) $company['id'] ?>" <?= $selectedCompany !== null && (int) $company['id'] === (int) $selectedCompany['id'] ? 'selected' : '' ?>><?= escape($company['name']) ?></option><?php endforeach ?></select>
        <button type="submit">Terapkan filter</button>
    </form>
</div>

<section class="ops-stats" aria-label="Ringkasan antrean">
    <div class="ops-stat<?= $stats['overdue'] > 0 ? ' is-alert' : '' ?>"><strong><?= $stats['overdue'] ?></strong><span>Lewat jadwal</span></div>
    <div class="ops-stat"><strong><?= $stats['today'] ?></strong><span>Hari ini</span></div>
    <div class="ops-stat"><strong><?= $stats['week'] ?></strong><span>7 hari ke depan</span></div>
    <div class="ops-stat"><strong><?= $stats['ready'] ?></strong><span>Siap dijadwalkan</span></div>
    <div class="ops-stat<?= $stats['failed'] > 0 ? ' is-alert' : '' ?>"><strong><?= $stats['failed'] ?></strong><span>Gagal</span></div>
</section>
<p class="soft-note ops-honest"><?= icon('shield') ?> Postora belum terhubung ke API Instagram, TikTok, atau Facebook, sehingga tidak memposting otomatis. Jadwal di sini menjadi pengingat tim; setelah diposting, tandai terbit agar laporan akurat.</p>

<section class="campaign-list" aria-labelledby="queue-scheduled-title">
    <div class="section-title-row"><div><h2 id="queue-scheduled-title">Terjadwal</h2><p>Diurutkan berdasarkan waktu tayang.</p></div><span class="count-chip"><?= count($groups['scheduled']) ?> konten</span></div>
    <?php if ($groups['scheduled'] === []): ?>
        <div class="dashboard-panel dashboard-empty"><?= icon('calendar') ?><h3>Belum ada konten terjadwal</h3><p>Jadwalkan konten dari daftar "Siap dijadwalkan" di bawah.</p></div>
    <?php else: $currentDay = null; ?>
        <div class="dashboard-panel queue-list">
            <?php foreach ($groups['scheduled'] as $item):
                $label = $item['scheduled_at'] === null ? 'Tanpa waktu' : $dayLabel((int) $item['scheduled_at'], $item['timezone']);
                if ($label !== $currentDay): $currentDay = $label; ?><h3 class="queue-day"><?= escape($label) ?></h3><?php endif;
                $renderItem($item, 'scheduled');
            endforeach ?>
        </div>
    <?php endif ?>
</section>

<section class="campaign-list" aria-labelledby="queue-ready-title">
    <div class="section-title-row"><div><h2 id="queue-ready-title">Siap dijadwalkan</h2><p>Konten berstatus Disetujui. Konten lain perlu melewati <a class="campaign-detail-link" href="<?= escape($app->url('admin') . '&section=approvals') ?>">Persetujuan</a> dulu.</p></div><span class="count-chip"><?= count($groups['approved']) ?> konten</span></div>
    <?php if ($groups['approved'] === []): ?>
        <div class="dashboard-panel dashboard-empty"><?= icon('check') ?><h3>Tidak ada konten yang menunggu jadwal</h3><p>Konten yang disetujui akan muncul di sini.</p></div>
    <?php else: ?>
        <div class="dashboard-panel queue-list"><?php foreach ($groups['approved'] as $item) { $renderItem($item, 'approved'); } ?></div>
    <?php endif ?>
</section>

<?php if ($groups['failed'] !== []): ?>
<section class="campaign-list" aria-labelledby="queue-failed-title">
    <div class="section-title-row"><div><h2 id="queue-failed-title">Perlu tindak lanjut</h2><p>Publikasi yang ditandai gagal. Jadwalkan ulang, tandai terbit, atau batalkan.</p></div><span class="count-chip chip-off"><?= count($groups['failed']) ?> gagal</span></div>
    <div class="dashboard-panel queue-list"><?php foreach ($groups['failed'] as $item) { $renderItem($item, 'failed'); } ?></div>
</section>
<?php endif ?>
