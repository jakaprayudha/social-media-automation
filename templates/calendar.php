<?php
declare(strict_types=1);
$selectedCompany = $calendar['selected_company'];
$scopeName = $selectedCompany['name'] ?? 'Semua perusahaan';
$months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$monthLabel = $months[(int) $calendar['start']->format('n') - 1] . ' ' . $calendar['start']->format('Y');
$calendarUrl = $app->url('admin') . '&' . http_build_query([
    'section' => 'calendar', 'company' => $selectedCompany['id'] ?? 'all', 'status' => $calendar['status'],
    'campaign' => $calendar['selected_campaign']['id'] ?? 'all',
]);
$offset = (int) $calendar['start']->format('N') - 1;
$dayCount = (int) $calendar['start']->format('t');
$cellCount = (int) (ceil(($offset + $dayCount) / 7) * 7);
$automationEnabled = $calendar['automation'] !== null && (int) $calendar['automation']['enabled'] === 1;
$formAction = $calendarUrl . '&month=' . $calendar['month'];
$visiblePerDay = 3;
$legend = [
    'idea' => 'Ide', 'brief' => 'Brief', 'ai_draft' => 'Draft AI', 'pending_review' => 'Review',
    'approved' => 'Disetujui', 'scheduled' => 'Terjadwal', 'published' => 'Terbit', 'failed' => 'Gagal',
];
$eventCard = static function (array $content) use ($calendar, $formAction, $csrf, $app): void {
    $time = (new DateTimeImmutable('@' . $content['calendar_at']))->setTimezone(new DateTimeZone($calendar['timezone']))->format('H:i');
    ?>
    <details class="calendar-event status-<?= escape($content['status']) ?>" data-calendar-popover>
        <summary><span class="event-dot" aria-hidden="true"></span><span class="calendar-event-time"><?= escape($time) ?></span><strong><?= escape($content['title']) ?></strong></summary>
        <div class="event-card" role="dialog" aria-label="<?= escape($content['title']) ?>">
            <div class="event-card-head">
                <span class="status-pill status-<?= escape($content['status']) ?>"><?= escape(Dashboard::STATUSES[$content['status']]) ?></span>
                <span class="event-kind"><?= $content['scheduled_at'] === null ? 'Rencana' : 'Jadwal' ?> · <?= escape($time) ?><?= $content['observance_id'] !== null ? ' · Ide otomatis' : '' ?></span>
            </div>
            <h3><?= escape($content['title']) ?></h3>
            <dl class="calendar-detail">
                <div><dt>Perusahaan</dt><dd><?= escape($content['company_name']) ?></dd></div>
                <div><dt>Pemilik</dt><dd><?= escape($content['owner_name']) ?></dd></div>
                <div><dt>Kampanye</dt><dd><?= $content['campaign_name'] === null ? 'Tanpa kampanye' : escape($content['campaign_name']) ?></dd></div>
                <div><dt>Format</dt><dd><?= escape(ContentEditor::FORMATS[$content['format']] ?? $content['format']) ?></dd></div>
                <div class="detail-wide"><dt>Waktu perusahaan</dt><dd><?= escape(dashboardTime((int) $content['calendar_at'], $content['company_timezone'])) ?> · <?= escape($content['company_timezone']) ?></dd></div>
                <div class="detail-wide"><dt>Brief</dt><dd><?= $content['brief'] === '' ? 'Belum ditambahkan' : escape($content['brief']) ?></dd></div>
            </dl>
            <div class="event-actions">
                <a class="calendar-primary" href="<?= escape($app->url('admin') . '&section=content&id=' . (int) $content['id']) ?>">Detail / edit konten</a>
            </div>
            <?php if (isset(ContentEditor::INITIAL_STATUSES[$content['status']])): ?>
                <details class="calendar-delete">
                    <summary>Hapus konten</summary>
                    <form method="post" action="<?= escape($formAction) ?>">
                        <input type="hidden" name="csrf" value="<?= escape($csrf) ?>">
                        <input type="hidden" name="action" value="delete_content">
                        <input type="hidden" name="content_id" value="<?= (int) $content['id'] ?>">
                        <p>Hapus &ldquo;<?= escape($content['title']) ?>&rdquo;? Ide otomatis tidak akan dibuat ulang. Tidak tersedia tombol pulihkan.</p>
                        <label><input type="checkbox" name="confirm_delete" value="1" required> Saya yakin ingin menghapus konten ini.</label>
                        <button class="calendar-danger" type="submit">Ya, hapus konten</button>
                    </form>
                </details>
            <?php endif ?>
            <p class="event-close-hint">Tekan Esc atau klik di luar kartu untuk menutup.</p>
        </div>
    </details>
    <?php
};
?>
<div class="page-heading calendar-heading">
    <div><span>PERENCANAAN KONTEN</span><h1>Kalender konten</h1><p>Pantau tanggal konten dan status editorial dalam satu kalender.</p></div>
</div>
<?php $contentCatalog = $calendar; require __DIR__ . '/content-form.php'; ?>

<section class="dashboard-panel calendar-panel" aria-labelledby="calendar-title">
    <div class="calendar-toolbar">
        <div class="calendar-month">
            <nav class="calendar-navigation" aria-label="Navigasi bulan">
                <?php if ($calendar['previous_month'] !== null): ?><a href="<?= escape($calendarUrl . '&month=' . $calendar['previous_month']) ?>" aria-label="Bulan sebelumnya"><?= icon('back') ?></a><?php endif ?>
                <?php if ($calendar['next_month'] !== null): ?><a href="<?= escape($calendarUrl . '&month=' . $calendar['next_month']) ?>" aria-label="Bulan berikutnya"><?= icon('arrow') ?></a><?php endif ?>
            </nav>
            <h2 id="calendar-title"><?= escape($monthLabel) ?></h2>
            <a class="calendar-today-link" href="<?= escape($calendarUrl . '&month=' . substr($calendar['today'], 0, 7)) ?>">Bulan ini</a>
        </div>
        <div class="calendar-stats">
            <span><?= $calendar['total'] ?> konten bertanggal</span>
            <span><?= $calendar['observance_count'] ?> peringatan</span>
            <span><?= $calendar['unscheduled'] ?> tanpa tanggal</span>
        </div>
    </div>

    <form class="calendar-filters company-filter" method="get" action="<?= escape($app->basePath() . '/index.php') ?>" data-calendar-filters>
        <input type="hidden" name="page" value="admin">
        <input type="hidden" name="section" value="calendar">
        <div class="calendar-filter-field"><label for="calendar-company">Perusahaan</label><select id="calendar-company" name="company">
            <option value="all" <?= $selectedCompany === null ? 'selected' : '' ?>>Semua perusahaan</option>
            <?php foreach ($calendar['companies'] as $company): ?>
                <option value="<?= (int) $company['id'] ?>" <?= $selectedCompany !== null && (int) $selectedCompany['id'] === (int) $company['id'] ? 'selected' : '' ?>><?= escape($company['name']) ?></option>
            <?php endforeach ?>
        </select></div>
        <div class="calendar-filter-field"><label for="calendar-campaign">Kampanye</label><select id="calendar-campaign" name="campaign">
            <option value="all">Semua kampanye</option>
            <?php foreach ($calendar['campaigns'] as $campaign): ?>
                <option value="<?= (int) $campaign['id'] ?>" data-company-id="<?= (int) $campaign['company_id'] ?>" <?= $calendar['selected_campaign'] !== null && (int) $campaign['id'] === (int) $calendar['selected_campaign']['id'] ? 'selected' : '' ?> <?= $selectedCompany !== null && (int) $campaign['company_id'] !== (int) $selectedCompany['id'] ? 'hidden disabled' : '' ?>><?= escape($campaign['name'] . ' — ' . $campaign['company_name']) ?><?= $campaign['status'] === 'archived' ? ' (arsip)' : '' ?></option>
            <?php endforeach ?>
        </select></div>
        <div class="calendar-filter-field"><label for="calendar-status">Status konten</label><select id="calendar-status" name="status">
            <option value="all" <?= $calendar['status'] === 'all' ? 'selected' : '' ?>>Semua status</option>
            <?php foreach (Dashboard::STATUSES as $status => $label): ?>
                <option value="<?= escape($status) ?>" <?= $calendar['status'] === $status ? 'selected' : '' ?>><?= escape($label) ?></option>
            <?php endforeach ?>
        </select></div>
        <div class="calendar-filter-field"><label for="calendar-month">Bulan</label><input id="calendar-month" name="month" type="month" min="2000-01" max="2099-12" value="<?= escape($calendar['month']) ?>" required></div>
        <button type="submit">Terapkan filter</button>
    </form>

    <div class="calendar-meta">
        <span class="scope-chip"><?= icon('building') ?><?= escape($scopeName) ?></span>
        <span class="calendar-zone"><?= icon('clock') ?> <?= escape($calendar['timezone']) ?></span>
        <ul class="calendar-legend" aria-label="Warna status">
            <?php foreach ($legend as $status => $label): ?><li class="status-<?= $status ?>"><i></i><?= escape($label) ?></li><?php endforeach ?>
            <li class="legend-observance"><i></i>Peringatan</li>
        </ul>
    </div>

    <?php if ($calendar['total'] === 0): ?><p class="calendar-empty" role="status"><?= icon('calendar') ?> Belum ada konten bertanggal pada bulan ini untuk filter yang dipilih. Klik tanggal untuk menambahkan.</p><?php endif ?>

    <div class="calendar-scroll" tabindex="0" role="region" aria-label="Kalender <?= escape($monthLabel) ?>">
        <table class="calendar-table">
            <caption class="visually-hidden"><?= escape($monthLabel . ' — ' . $scopeName . ' — ' . $calendar['timezone']) ?></caption>
            <thead><tr><?php foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $index => $weekday): ?><th scope="col" class="<?= $index >= 5 ? 'is-weekend' : '' ?>"><abbr title="<?= ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'][$index] ?>"><?= $weekday ?></abbr></th><?php endforeach ?></tr></thead>
            <tbody>
            <?php for ($cell = 0; $cell < $cellCount; $cell++):
                $day = $cell - $offset + 1;
                $inMonth = $day >= 1 && $day <= $dayCount;
                $date = $inMonth ? sprintf('%s-%02d', $calendar['month'], $day) : '';
                $classes = [];
                if (!$inMonth) { $classes[] = 'calendar-outside'; }
                if ($inMonth && $date === $calendar['today']) { $classes[] = 'calendar-today'; }
                if ($inMonth && $date < $calendar['today']) { $classes[] = 'calendar-past'; }
                if ($cell % 7 >= 5) { $classes[] = 'is-weekend'; }
                $items = $inMonth ? ($calendar['days'][$date] ?? []) : [];
            ?>
                <?php if ($cell % 7 === 0): ?><tr><?php endif ?>
                <td class="<?= implode(' ', $classes) ?>" <?= $inMonth ? 'data-calendar-date="' . escape($date) . '"' : '' ?>>
                    <?php if ($inMonth): ?>
                        <div class="calendar-day-heading">
                            <a class="calendar-date-link" data-add-date="<?= escape($date) ?>" href="<?= escape($formAction . '&date=' . $date . '#content-create') ?>" aria-label="Tambah konten tanggal <?= escape($date) ?>"><time class="calendar-day" datetime="<?= escape($date) ?>" <?= $date === $calendar['today'] ? 'aria-current="date"' : '' ?>><?= $day ?><span class="visually-hidden"> <?= escape($monthLabel) ?></span></time></a>
                            <?php if ($items !== []): ?><span class="calendar-count"><?= count($items) ?></span><?php endif ?>
                            <a class="calendar-add" data-add-date="<?= escape($date) ?>" href="<?= escape($formAction . '&date=' . $date . '#content-create') ?>" aria-label="Tambah konten tanggal <?= escape($date) ?>">+<span class="visually-hidden"> Tambah</span></a>
                        </div>
                        <?php foreach ($calendar['observances'][$date] ?? [] as $observance): ?>
                            <details class="calendar-observance" data-calendar-popover>
                                <summary><span class="event-dot" aria-hidden="true"></span><strong><?= escape($observance['name']) ?></strong></summary>
                                <div class="event-card" role="dialog" aria-label="<?= escape($observance['name']) ?>">
                                    <div class="event-card-head"><span class="status-pill observance-pill"><?= $observance['category'] === 'national' ? 'Nasional' : 'Internasional' ?></span><span class="event-kind">Hari peringatan</span></div>
                                    <h3><?= escape($observance['name']) ?></h3>
                                    <p>Tanggal tetap; tidak selalu hari libur. Rujukan diperiksa <?= escape($observance['verified_on']) ?>.</p>
                                    <div class="event-actions"><a class="calendar-secondary" href="<?= escape($observance['source_url']) ?>" target="_blank" rel="noopener noreferrer">Lihat sumber tanggal</a></div>
                                    <p class="event-close-hint">Tekan Esc atau klik di luar kartu untuk menutup.</p>
                                </div>
                            </details>
                        <?php endforeach ?>
                        <?php foreach (array_slice($items, 0, $visiblePerDay) as $content) { $eventCard($content); } ?>
                        <?php if (count($items) > $visiblePerDay): ?>
                            <details class="calendar-more">
                                <summary>+<?= count($items) - $visiblePerDay ?> lainnya</summary>
                                <?php foreach (array_slice($items, $visiblePerDay) as $content) { $eventCard($content); } ?>
                            </details>
                        <?php endif ?>
                    <?php endif ?>
                </td>
                <?php if ($cell % 7 === 6): ?></tr><?php endif ?>
            <?php endfor ?>
            </tbody>
        </table>
    </div>
    <p class="calendar-hint"><?= icon('spark') ?> Klik tanggal atau tombol + untuk membuat konten. Klik konten untuk melihat detail, mengedit, atau menghapus Ide/Brief.</p>
</section>

<section class="dashboard-panel observance-automation" id="observance-automation" aria-labelledby="automation-title">
    <div class="panel-heading"><div><h2 id="automation-title">Ide otomatis dari hari peringatan</h2><p><?= $calendar['catalog_count'] ?> peringatan terkurasi nasional/internasional dengan tanggal tetap.</p></div><span class="count-chip <?= $automationEnabled ? 'chip-on' : 'chip-off' ?>"><?= $automationEnabled ? 'Aktif' : 'Belum aktif / dijeda' ?></span></div>
    <div class="automation-body">
        <ul class="automation-facts">
            <li><?= icon('check') ?> Satu ide per peringatan, tahun, dan perusahaan aktif, pukul 09:00 waktu perusahaan.</li>
            <li><?= icon('check') ?> Tidak menimpa konten yang sudah ada dan tidak menerbitkan posting.</li>
            <?php if ($calendar['automation'] !== null): ?><li><?= icon('users') ?> Pemilik ide baru: <?= escape($calendar['automation']['owner_name']) ?> · Proses terakhir: <?= $calendar['automation']['last_run_at'] === null ? 'Belum dijalankan' : escape(dashboardTime((int) $calendar['automation']['last_run_at'], 'Asia/Jakarta')) . ' WIB' ?></li><?php endif ?>
            <li><?= icon('clock') ?> Saat aktif, server melengkapi ide tahun berjalan secara berkala. Gunakan tombol di bawah untuk melengkapinya sekarang.</li>
        </ul>
        <form method="post" action="<?= escape($formAction) ?>">
            <input type="hidden" name="csrf" value="<?= escape($csrf) ?>">
            <?php if ($automationEnabled): ?>
                <button class="calendar-primary" type="submit" name="action" value="generate_ideas">Lengkapi ide tahun <?= escape(substr($calendar['month'], 0, 4)) ?></button>
                <button class="calendar-secondary" type="submit" name="action" value="automation_disable">Jeda ide otomatis</button>
            <?php else: ?>
                <button class="calendar-primary" type="submit" name="action" value="automation_enable">Aktifkan &amp; buat ide tahun <?= escape(substr($calendar['month'], 0, 4)) ?></button>
            <?php endif ?>
        </form>
    </div>
</section>
