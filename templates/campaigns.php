<?php
declare(strict_types=1);
$detail = $campaignData['detail'];
$selectedCompany = $campaignData['selected_company'];
$campaignBase = $app->url('admin') . '&' . http_build_query([
    'section' => 'campaigns', 'company' => $selectedCompany['id'] ?? 'all', 'status' => $campaignData['status'],
]);
$campaignFormAction = $campaignEdit && $detail !== null ? $campaignBase . '&id=' . (int) $detail['id'] : $campaignBase;
$months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$formatDate = static function (string $date) use ($months): string {
    [$year, $month, $day] = array_map('intval', explode('-', $date));
    return $day . ' ' . $months[$month - 1] . ' ' . $year;
};
/** @return array{label: string, percent: int, tone: string} */
$periodState = static function (array $campaign): array {
    $zone = new DateTimeZone($campaign['timezone']);
    $today = new DateTimeImmutable('today', $zone);
    $start = new DateTimeImmutable($campaign['start_date'], $zone);
    $end = new DateTimeImmutable($campaign['end_date'], $zone);
    $length = max(1, (int) $start->diff($end)->days + 1);
    if ($today < $start) {
        $days = (int) $today->diff($start)->days;
        return ['label' => 'Mulai ' . $days . ' hari lagi', 'percent' => 0, 'tone' => 'upcoming'];
    }
    if ($today > $end) {
        return ['label' => 'Periode selesai', 'percent' => 100, 'tone' => 'ended'];
    }
    $elapsed = (int) $start->diff($today)->days + 1;
    $left = (int) $today->diff($end)->days;
    return ['label' => $left === 0 ? 'Hari terakhir' : $left . ' hari lagi', 'percent' => (int) round($elapsed / $length * 100), 'tone' => 'running'];
};
$statusCounts = array_fill_keys(array_keys(Campaigns::STATUSES), 0);
foreach ($campaignData['items'] as $campaign) {
    $statusCounts[$campaign['status']]++;
}
$statusIcons = ['draft' => 'file', 'active' => 'trend', 'completed' => 'check', 'archived' => 'list'];
?>
<div class="page-heading page-heading-actions">
    <div><span>STRATEGI &amp; PERENCANAAN</span><h1>Kampanye</h1><p>Kelompokkan ide dan konten sesuai tujuan, tema, serta periode setiap perusahaan.</p></div>
    <a class="calendar-primary heading-action" href="<?= escape($campaignBase . '#campaign-form') ?>" data-open-details="campaign-form"><?= icon('flag') ?> Kampanye baru</a>
</div>

<section class="campaign-stats" aria-label="Ringkasan kampanye">
    <?php foreach (Campaigns::STATUSES as $value => $label): ?>
        <a class="campaign-stat campaign-stat-<?= escape($value) ?><?= $campaignData['status'] === $value ? ' is-active' : '' ?>" href="<?= escape($app->url('admin') . '&' . http_build_query(['section' => 'campaigns', 'company' => $selectedCompany['id'] ?? 'all', 'status' => $campaignData['status'] === $value ? 'all' : $value])) ?>">
            <span class="campaign-stat-icon"><?= icon($statusIcons[$value]) ?></span>
            <span><strong><?= $campaignData['status'] === 'all' || $campaignData['status'] === $value ? $statusCounts[$value] : '–' ?></strong><?= escape($label) ?></span>
        </a>
    <?php endforeach ?>
</section>

<details class="content-create dashboard-panel" id="campaign-form" <?= $campaignFormOpen ? 'open' : '' ?>>
    <summary><?= $campaignEdit ? 'Edit kampanye' : '+ Tambah kampanye' ?></summary>
    <form class="content-create-form" method="post" action="<?= escape($campaignFormAction) ?>">
        <input type="hidden" name="csrf" value="<?= escape($csrf) ?>">
        <input type="hidden" name="action" value="<?= $campaignEdit ? 'update_campaign' : 'create_campaign' ?>">
        <input type="hidden" name="creation_key" value="<?= escape($campaignForm['creation_key']) ?>">
        <?php if ($campaignEdit): ?>
            <input type="hidden" name="campaign_id" value="<?= (int) $detail['id'] ?>">
            <input type="hidden" name="version" value="<?= escape((string) $campaignVersion) ?>">
        <?php endif ?>
        <p>Periode mengikuti tanggal lokal perusahaan. Status kampanye tidak mengubah status atau jadwal publikasi konten.</p>
        <div class="content-form-grid">
            <div><label for="campaign-company">Perusahaan</label>
                <?php if ($campaignEdit): ?>
                    <input type="hidden" name="company_id" value="<?= (int) $detail['company_id'] ?>">
                    <p><?= escape($detail['company_name']) ?> (tidak dapat diganti)</p>
                <?php else: ?>
                    <select id="campaign-company" name="company_id" required>
                        <option value="">Pilih perusahaan aktif</option>
                        <?php foreach ($campaignData['companies'] as $company): if ($company['status'] !== 'active') { continue; } ?>
                            <option value="<?= (int) $company['id'] ?>" <?= (string) $company['id'] === ($campaignForm['company_id'] ?: (string) ($selectedCompany['id'] ?? '')) ? 'selected' : '' ?>><?= escape($company['name']) ?></option>
                        <?php endforeach ?>
                    </select>
                <?php endif ?>
            </div>
            <div><label for="campaign-name">Nama kampanye</label><input id="campaign-name" name="name" maxlength="200" value="<?= escape($campaignForm['name']) ?>" placeholder="Contoh: Promo Akhir Tahun" required></div>
            <div><label for="campaign-start">Tanggal mulai</label><input type="date" id="campaign-start" name="start_date" min="2000-01-01" max="2099-12-31" value="<?= escape($campaignForm['start_date']) ?>" required data-campaign-start></div>
            <div><label for="campaign-end">Tanggal akhir</label><input type="date" id="campaign-end" name="end_date" min="<?= escape($campaignForm['start_date'] ?: '2000-01-01') ?>" max="2099-12-31" value="<?= escape($campaignForm['end_date']) ?>" required data-campaign-end></div>
            <div><label for="campaign-status">Status kampanye</label><select id="campaign-status" name="status">
                <?php foreach (Campaigns::STATUSES as $value => $label): if ($value === 'archived') { continue; } ?><option value="<?= escape($value) ?>" <?= $campaignForm['status'] === $value ? 'selected' : '' ?>><?= escape($label) ?></option><?php endforeach ?>
            </select></div>
            <div><label for="campaign-theme">Tema (opsional)</label><input id="campaign-theme" name="theme" maxlength="500" value="<?= escape($campaignForm['theme']) ?>" placeholder="Contoh: Hangat dan profesional"></div>
            <div class="campaign-wide"><label for="campaign-objective">Tujuan kampanye (opsional)</label><textarea id="campaign-objective" name="objective" rows="4" maxlength="5000" placeholder="Apa yang ingin dicapai kampanye ini?"><?= escape($campaignForm['objective']) ?></textarea></div>
        </div>
        <div class="form-actions">
            <button class="calendar-primary" type="submit">Simpan kampanye</button>
            <?php if ($campaignEdit): ?><a class="calendar-secondary" href="<?= escape($campaignBase . '&id=' . (int) $detail['id']) ?>">Batal edit</a><?php endif ?>
        </div>
    </form>
</details>

<form class="calendar-filters company-filter" method="get" action="<?= escape($app->basePath() . '/index.php') ?>">
    <input type="hidden" name="page" value="admin"><input type="hidden" name="section" value="campaigns">
    <div class="calendar-filter-field"><label for="campaign-company-filter">Perusahaan</label><select id="campaign-company-filter" name="company">
        <option value="all" <?= $selectedCompany === null ? 'selected' : '' ?>>Semua perusahaan</option>
        <?php foreach ($campaignData['companies'] as $company): ?><option value="<?= (int) $company['id'] ?>" <?= $selectedCompany !== null && (int) $company['id'] === (int) $selectedCompany['id'] ? 'selected' : '' ?>><?= escape($company['name']) ?></option><?php endforeach ?>
    </select></div>
    <div class="calendar-filter-field"><label for="campaign-status-filter">Status</label><select id="campaign-status-filter" name="status">
        <option value="all" <?= $campaignData['status'] === 'all' ? 'selected' : '' ?>>Semua status</option>
        <?php foreach (Campaigns::STATUSES as $value => $label): ?><option value="<?= escape($value) ?>" <?= $campaignData['status'] === $value ? 'selected' : '' ?>><?= escape($label) ?></option><?php endforeach ?>
    </select></div>
    <button type="submit">Terapkan filter</button>
</form>

<?php if ($detail !== null):
    $detailAction = $campaignBase . '&id=' . (int) $detail['id'];
    $canManage = $detail['status'] !== 'archived' && $detail['company_status'] === 'active';
    $calendarLink = $app->url('admin') . '&' . http_build_query([
        'section' => 'calendar', 'company' => $detail['company_id'], 'campaign' => $detail['id'],
        'month' => substr($detail['start_date'], 0, 7),
    ]);
    $state = $periodState($detail);
    $ready = count(array_filter($campaignData['content'], static fn (array $item): bool => in_array($item['status'], ['approved', 'scheduled', 'published'], true)));
    $contentTotal = count($campaignData['content']);
?>
<section class="dashboard-panel campaign-detail" id="campaign-detail" aria-labelledby="campaign-detail-title">
    <div class="campaign-detail-head">
        <div>
            <span class="status-pill campaign-status-<?= escape($detail['status']) ?>"><?= escape(Campaigns::STATUSES[$detail['status']]) ?></span>
            <h2 id="campaign-detail-title"><?= escape($detail['name']) ?></h2>
            <p><?= icon('building') ?> <?= escape($detail['company_name']) ?> · <?= icon('calendar') ?> <?= escape($formatDate($detail['start_date']) . ' – ' . $formatDate($detail['end_date'])) ?> · <?= escape($detail['timezone']) ?></p>
        </div>
        <div class="campaign-detail-actions">
            <a class="calendar-secondary" href="<?= escape($campaignBase) ?>"><?= icon('close') ?> Tutup</a>
            <?php if ($canManage): ?><a class="calendar-secondary" href="<?= escape($detailAction . '&edit=1#campaign-form') ?>">Edit kampanye</a><?php endif ?>
        </div>
    </div>
    <div class="campaign-detail-body">
        <div class="campaign-overview">
            <div class="campaign-kpis">
                <div><strong><?= $contentTotal ?></strong><span>Konten terkait</span></div>
                <div><strong><?= $ready ?></strong><span>Siap / terbit</span></div>
                <div><strong><?= $state['percent'] ?>%</strong><span><?= escape($state['label']) ?></span></div>
            </div>
            <span class="progress progress-<?= $state['tone'] ?>" role="img" aria-label="Periode berjalan <?= $state['percent'] ?>%"><span class="meter-w-<?= (int) (ceil($state['percent'] / 5) * 5) ?>"></span></span>
            <dl class="campaign-description"><dt>Tujuan</dt><dd><?= $detail['objective'] === '' ? 'Belum ditambahkan' : escape($detail['objective']) ?></dd><dt>Tema</dt><dd><?= $detail['theme'] === '' ? 'Belum ditambahkan' : escape($detail['theme']) ?></dd></dl>
            <div class="form-actions">
                <a class="calendar-secondary" href="<?= escape($calendarLink) ?>"><?= icon('calendar') ?> Lihat di kalender</a>
                <?php if ($canManage): ?><a class="calendar-primary" href="<?= escape($calendarLink . '&date=' . $detail['start_date'] . '#content-create') ?>">+ Tambah konten kampanye</a><?php endif ?>
            </div>
        </div>
        <div class="campaign-related">
            <h3 class="campaign-content-heading">Konten terkait (<?= $contentTotal ?>)</h3>
            <?php if ($campaignData['content'] === []): ?>
                <div class="dashboard-empty"><?= icon('file') ?><p>Belum ada konten terkait. Kaitkan Ide/Brief yang sudah ada atau buat konten dari kalender.</p></div>
            <?php else: ?>
                <ul class="campaign-content-list"><?php foreach ($campaignData['content'] as $content): ?>
                    <li><a href="<?= escape($app->url('admin') . '&section=content&id=' . (int) $content['id']) ?>"><strong><?= escape($content['title']) ?></strong><small><?= $content['calendar_at'] === null ? 'Belum memiliki tanggal' : escape(dashboardTime((int) $content['calendar_at'], $detail['timezone'])) ?></small></a><span class="status-pill status-<?= escape($content['status']) ?>"><?= escape(Dashboard::STATUSES[$content['status']]) ?></span></li>
                <?php endforeach ?></ul>
            <?php endif ?>
            <?php if ($canManage): ?>
                <form class="campaign-link-form" method="post" action="<?= escape($detailAction) ?>">
                    <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="assign_content"><input type="hidden" name="campaign_id" value="<?= (int) $detail['id'] ?>">
                    <label for="campaign-content">Kaitkan Ide/Brief perusahaan ini yang belum memiliki kampanye</label>
                    <?php if ($campaignData['available_content'] === []): ?><p>Tidak ada konten yang tersedia untuk dikaitkan.</p><?php else: ?>
                        <div class="inline-field"><select id="campaign-content" name="content_id" required><option value="">Pilih konten</option><?php foreach ($campaignData['available_content'] as $content): ?><option value="<?= (int) $content['id'] ?>"><?= escape($content['title']) ?></option><?php endforeach ?></select>
                        <button class="calendar-primary" type="submit">Kaitkan konten</button></div>
                    <?php endif ?>
                </form>
            <?php endif ?>
            <?php if ($detail['status'] !== 'archived'): ?>
                <details class="calendar-delete"><summary>Arsipkan kampanye</summary>
                    <form method="post" action="<?= escape($detailAction) ?>">
                        <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="archive_campaign"><input type="hidden" name="campaign_id" value="<?= (int) $detail['id'] ?>"><input type="hidden" name="version" value="<?= (int) $detail['version'] ?>">
                        <p>Arsip mempertahankan konten dan riwayat. Kampanye tidak bisa diedit atau menerima konten baru. Tidak tersedia pemulihan arsip di UI.</p>
                        <label><input type="checkbox" name="confirm_archive" value="1" required> Saya yakin ingin mengarsipkan kampanye ini.</label><button class="calendar-danger" type="submit">Ya, arsipkan kampanye</button>
                    </form>
                </details>
            <?php endif ?>
        </div>
    </div>
</section>
<?php endif ?>

<section class="campaign-list" aria-labelledby="campaign-list-title">
    <div class="section-title-row"><div><h2 id="campaign-list-title">Daftar kampanye</h2><p><?= escape($selectedCompany['name'] ?? 'Semua perusahaan') ?> · <?= $campaignData['status'] === 'all' ? 'semua status' : escape(mb_strtolower(Campaigns::STATUSES[$campaignData['status']])) ?></p></div><span class="count-chip"><?= count($campaignData['items']) ?> kampanye</span></div>
    <?php if ($campaignData['items'] === []): ?>
        <div class="dashboard-panel dashboard-empty"><?= icon('flag') ?><h3>Belum ada kampanye</h3><p>Tambahkan kampanye atau ubah filter untuk melihat rencana perusahaan.</p></div>
    <?php else: ?>
        <div class="campaign-cards">
            <?php foreach ($campaignData['items'] as $campaign):
                $state = $periodState($campaign);
                $isOpen = $detail !== null && (int) $detail['id'] === (int) $campaign['id'];
            ?>
                <article class="campaign-card<?= $isOpen ? ' is-open' : '' ?> campaign-card-<?= escape($campaign['status']) ?>">
                    <div class="campaign-card-top">
                        <span class="status-pill campaign-status-<?= escape($campaign['status']) ?>"><?= escape(Campaigns::STATUSES[$campaign['status']]) ?></span>
                        <span class="campaign-when campaign-when-<?= $state['tone'] ?>"><?= escape($campaign['status'] === 'archived' ? 'Diarsipkan' : $state['label']) ?></span>
                    </div>
                    <h3><a href="<?= escape($campaignBase . '&id=' . (int) $campaign['id'] . '#campaign-detail') ?>"><?= escape($campaign['name']) ?></a></h3>
                    <p class="campaign-company"><?= escape($campaign['company_name']) ?></p>
                    <p class="campaign-period"><?= icon('calendar') ?> <?= escape($formatDate($campaign['start_date']) . ' – ' . $formatDate($campaign['end_date'])) ?></p>
                    <span class="progress progress-<?= $state['tone'] ?>" role="img" aria-label="Periode berjalan <?= $state['percent'] ?>%"><span class="meter-w-<?= (int) (ceil($state['percent'] / 5) * 5) ?>"></span></span>
                    <div class="campaign-card-foot">
                        <span><b><?= (int) $campaign['content_count'] ?></b> konten · <b><?= (int) $campaign['published_count'] ?></b> terbit</span>
                        <a class="campaign-detail-link" href="<?= escape($campaignBase . '&id=' . (int) $campaign['id'] . '#campaign-detail') ?>">Lihat detail <?= icon('arrow') ?></a>
                    </div>
                    <small class="campaign-owner">Pemilik: <?= escape($campaign['owner_name']) ?></small>
                </article>
            <?php endforeach ?>
        </div>
    <?php endif ?>
</section>
