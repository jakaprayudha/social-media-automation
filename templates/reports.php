<?php
declare(strict_types=1);
$totals = $reportData['totals'];
$reportQuery = ['section' => 'reports', 'company' => $selectedCompany['id'] ?? 'all', 'from' => $reportFrom, 'to' => $reportTo];
$exportUrl = $app->url('admin') . '&' . http_build_query($reportQuery + ['download' => 'csv']);
$zone = new DateTimeZone('Asia/Jakarta');
$presets = [
    'Bulan ini' => [(new DateTimeImmutable('first day of this month', $zone)), new DateTimeImmutable('today', $zone)],
    'Bulan lalu' => [(new DateTimeImmutable('first day of last month', $zone)), new DateTimeImmutable('last day of last month', $zone)],
    '30 hari' => [(new DateTimeImmutable('today -29 days', $zone)), new DateTimeImmutable('today', $zone)],
    'Tahun ini' => [(new DateTimeImmutable('first day of january this year', $zone)), new DateTimeImmutable('today', $zone)],
];
$meter = static fn (int $value, int $max): int => $max <= 0 ? 0 : (int) (ceil($value / $max * 20) * 5);
$statusMax = max([1, ...array_values($reportData['statuses'])]);
$companyMax = max([1, ...array_map(static fn (array $c): int => max((int) $c['created'], (int) $c['published']), $reportData['companies'])]);
$formatMax = max([1, ...array_values($reportData['formats'])]);
$publishRate = $totals['published'] + $totals['failed'] > 0 ? (int) round($totals['published'] / ($totals['published'] + $totals['failed']) * 100) : null;
$approvalRate = $totals['approved'] + $totals['revisions'] > 0 ? (int) round($totals['approved'] / ($totals['approved'] + $totals['revisions']) * 100) : null;
?>
<div class="page-heading page-heading-actions">
    <div><span>LAPORAN &amp; SISTEM</span><h1>Laporan &amp; ekspor</h1><p>Ringkasan produksi dan publikasi konten per periode. Unduh data konten sebagai CSV untuk Excel atau Google Sheets.</p></div>
    <a class="calendar-primary heading-action" href="<?= escape($exportUrl) ?>" data-no-swap><?= icon('download') ?> Unduh CSV</a>
</div>

<form class="calendar-filters company-filter" method="get" action="<?= escape($app->basePath() . '/index.php') ?>">
    <input type="hidden" name="page" value="admin"><input type="hidden" name="section" value="reports">
    <div class="calendar-filter-field"><label for="report-from">Dari tanggal</label><input id="report-from" type="date" name="from" value="<?= escape($reportFrom) ?>" required></div>
    <div class="calendar-filter-field"><label for="report-to">Sampai tanggal</label><input id="report-to" type="date" name="to" value="<?= escape($reportTo) ?>" required></div>
    <div class="calendar-filter-field"><label for="report-company">Perusahaan</label><select id="report-company" name="company"><option value="all">Semua perusahaan</option><?php foreach ($editorialCompanies as $company): ?><option value="<?= (int) $company['id'] ?>" <?= $selectedCompany !== null && (int) $company['id'] === (int) $selectedCompany['id'] ? 'selected' : '' ?>><?= escape($company['name']) ?></option><?php endforeach ?></select></div>
    <div class="filter-buttons"><button type="submit">Tampilkan</button></div>
</form>
<nav class="status-chips" aria-label="Periode cepat">
    <?php foreach ($presets as $label => [$from, $to]): $active = $from->format('Y-m-d') === $reportFrom && $to->format('Y-m-d') === $reportTo; ?>
        <a class="status-chip<?= $active ? ' is-active' : '' ?>" href="<?= escape($app->url('admin') . '&' . http_build_query(['section' => 'reports', 'company' => $selectedCompany['id'] ?? 'all', 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')])) ?>"><?= escape($label) ?></a>
    <?php endforeach ?>
</nav>

<section class="report-kpis" aria-label="Angka utama periode">
    <div class="report-kpi"><span>Konten dibuat</span><strong><?= $totals['created'] ?></strong><small>ide, brief, dan draft baru</small></div>
    <div class="report-kpi"><span>Disetujui</span><strong><?= $totals['approved'] ?></strong><small><?= $approvalRate === null ? 'belum ada keputusan review' : $approvalRate . '% keputusan berupa persetujuan' ?></small></div>
    <div class="report-kpi"><span>Terbit</span><strong><?= $totals['published'] ?></strong><small><?= $publishRate === null ? 'belum ada publikasi' : $publishRate . '% berhasil dari yang dicatat' ?></small></div>
    <div class="report-kpi<?= $totals['failed'] > 0 ? ' is-alert' : '' ?>"><span>Gagal terbit</span><strong><?= $totals['failed'] ?></strong><small>dicatat di Riwayat &amp; kegagalan</small></div>
    <div class="report-kpi"><span>Brief AI</span><strong><?= $totals['ai'] ?></strong><small><?= $totals['images'] ?> gambar AI dihasilkan</small></div>
</section>

<div class="report-grid">
    <section class="dashboard-panel" aria-labelledby="report-company-title">
        <div class="panel-heading"><div><h2 id="report-company-title">Per perusahaan</h2><p>Konten dibuat dibandingkan konten terbit dalam periode.</p></div></div>
        <div class="report-bars">
            <div class="legend-inline"><span><i class="dot dot-idea"></i> Dibuat</span><span><i class="dot dot-published"></i> Terbit</span></div>
            <?php foreach ($reportData['companies'] as $row): ?>
                <div class="report-bar-row">
                    <div class="report-bar-label"><strong><?= escape($row['name']) ?></strong><small><?= (int) $row['approved'] ?> disetujui · <?= (int) $row['failed'] ?> gagal</small></div>
                    <div class="report-bar-track" data-tip="<?= escape($row['name'] . ': ' . (int) $row['created'] . ' dibuat, ' . (int) $row['published'] . ' terbit') ?>">
                        <span class="bar bar-created meter-w-<?= $meter((int) $row['created'], $companyMax) ?>"></span><b><?= (int) $row['created'] ?></b>
                        <span class="bar bar-published meter-w-<?= $meter((int) $row['published'], $companyMax) ?>"></span><b><?= (int) $row['published'] ?></b>
                    </div>
                </div>
            <?php endforeach ?>
        </div>
        <table class="visually-hidden"><caption>Per perusahaan</caption><thead><tr><th>Perusahaan</th><th>Dibuat</th><th>Disetujui</th><th>Terbit</th><th>Gagal</th></tr></thead><tbody><?php foreach ($reportData['companies'] as $row): ?><tr><td><?= escape($row['name']) ?></td><td><?= (int) $row['created'] ?></td><td><?= (int) $row['approved'] ?></td><td><?= (int) $row['published'] ?></td><td><?= (int) $row['failed'] ?></td></tr><?php endforeach ?></tbody></table>
    </section>
    <section class="dashboard-panel" aria-labelledby="report-status-title">
        <div class="panel-heading"><div><h2 id="report-status-title">Status saat ini</h2><p>Untuk konten yang dibuat dalam periode.</p></div><span class="count-chip"><?= array_sum($reportData['statuses']) ?> konten</span></div>
        <?php if ($reportData['statuses'] === []): ?><div class="dashboard-empty"><?= icon('chart') ?><p>Belum ada konten dibuat pada periode ini.</p></div>
        <?php else: ?>
            <ul class="report-list">
                <?php foreach (Dashboard::STATUSES as $value => $label): if (!isset($reportData['statuses'][$value])) { continue; } $count = $reportData['statuses'][$value]; ?>
                    <li><span class="report-list-label"><i class="dot dot-<?= escape($value) ?>"></i><?= escape($label) ?></span><span class="progress"><span class="meter-w-<?= $meter($count, $statusMax) ?>"></span></span><b><?= $count ?></b></li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
        <h3 class="report-subtitle">Format</h3>
        <?php if ($reportData['formats'] === []): ?><p class="muted-text report-pad">—</p><?php else: ?>
            <ul class="report-list">
                <?php foreach ($reportData['formats'] as $format => $count): ?>
                    <li><span class="report-list-label"><?= escape(ContentEditor::FORMATS[$format] ?? $format) ?></span><span class="progress"><span class="meter-w-<?= $meter($count, $formatMax) ?>"></span></span><b><?= $count ?></b></li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </section>
</div>
<p class="muted-text report-foot">Batas hari memakai zona Asia/Jakarta. CSV berisi konten yang dibuat atau direncanakan/dijadwalkan dalam periode, dengan waktu sesuai zona masing-masing perusahaan. Metrik engagement (like, reach) memerlukan integrasi API platform dan belum tersedia.</p>
