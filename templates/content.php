<?php
declare(strict_types=1);
$selectedCompany = $contentData['selected_company'];
$detail = $contentData['detail'];
$contentBase = $app->url('admin') . '&' . http_build_query([
    'section' => 'content', 'company' => $selectedCompany['id'] ?? 'all',
    'campaign' => $contentData['selected_campaign']['id'] ?? 'all',
    'status' => $contentData['status'], 'q' => $contentData['search'], 'p' => $contentData['page'],
]);
$formAction = $contentEdit ? $contentBase . '&id=' . (int) $detail['id'] : $contentBase;
$contentCatalog = $contentData;
$statusLink = static fn (string $status): string => $app->url('admin') . '&' . http_build_query([
    'section' => 'content', 'company' => $selectedCompany['id'] ?? 'all',
    'campaign' => $contentData['selected_campaign']['id'] ?? 'all', 'status' => $status, 'q' => $contentData['search'],
]);
$counts = $contentData['status_counts'];
$allCount = array_sum($counts);
$excerpt = static fn (string $text, int $length = 110): string => mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length)) . '…' : $text;
$origin = static fn (array $item): string => $item['ai_draft_id'] !== null ? 'Studio AI' : ($item['observance_id'] === null ? 'Manual' : 'Ide peringatan otomatis');
?>
<div class="page-heading page-heading-actions">
    <div><span>EDITORIAL &amp; PERENCANAAN</span><h1>Ide &amp; draft konten</h1><p>Kumpulkan ide, lengkapi brief, lalu ajukan ke Persetujuan. Tidak ada publikasi otomatis dari halaman ini.</p></div>
    <div class="heading-actions">
        <a class="calendar-secondary" href="<?= escape($app->url('admin') . '&section=templates') ?>"><?= icon('layers') ?> Pakai template</a>
        <a class="calendar-primary heading-action" href="<?= escape($contentBase . '#content-create') ?>" data-open-details="content-create"><?= icon('file') ?> Konten baru</a>
    </div>
</div>

<nav class="status-chips" aria-label="Filter cepat status konten">
    <a class="status-chip<?= $contentData['status'] === 'all' ? ' is-active' : '' ?>" href="<?= escape($statusLink('all')) ?>">Semua <b><?= $allCount ?></b></a>
    <?php foreach (Dashboard::STATUSES as $value => $label): if (($counts[$value] ?? 0) === 0 && $contentData['status'] !== $value) { continue; } ?>
        <a class="status-chip<?= $contentData['status'] === $value ? ' is-active' : '' ?>" href="<?= escape($statusLink($contentData['status'] === $value ? 'all' : $value)) ?>"><i class="dot dot-<?= escape($value) ?>"></i><?= escape($label) ?> <b><?= (int) ($counts[$value] ?? 0) ?></b></a>
    <?php endforeach ?>
</nav>

<?php require __DIR__ . '/content-form.php'; ?>

<form class="calendar-filters company-filter content-filters" method="get" action="<?= escape($app->basePath() . '/index.php') ?>" data-calendar-filters>
    <input type="hidden" name="page" value="admin"><input type="hidden" name="section" value="content">
    <div class="calendar-filter-field filter-search"><label for="library-search">Cari judul / brief</label><input id="library-search" type="search" name="q" maxlength="200" value="<?= escape($contentData['search']) ?>" placeholder="Cari ide konten..."></div>
    <div class="calendar-filter-field"><label for="library-company">Perusahaan</label><select id="library-company" name="company">
        <option value="all">Semua perusahaan</option>
        <?php foreach ($contentData['companies'] as $company): ?><option value="<?= (int) $company['id'] ?>" <?= $selectedCompany !== null && (int) $company['id'] === (int) $selectedCompany['id'] ? 'selected' : '' ?>><?= escape($company['name']) ?></option><?php endforeach ?>
    </select></div>
    <div class="calendar-filter-field"><label for="library-status">Status</label><select id="library-status" name="status">
        <option value="all">Semua status</option>
        <?php foreach (Dashboard::STATUSES as $value => $label): ?><option value="<?= escape($value) ?>" <?= $contentData['status'] === $value ? 'selected' : '' ?>><?= escape($label) ?></option><?php endforeach ?>
    </select></div>
    <div class="calendar-filter-field"><label for="library-campaign">Kampanye</label><select id="library-campaign" name="campaign">
        <option value="all">Semua kampanye</option>
        <?php foreach ($contentData['campaigns'] as $campaign): $hidden = $selectedCompany !== null && (int) $campaign['company_id'] !== (int) $selectedCompany['id']; ?>
            <option value="<?= (int) $campaign['id'] ?>" data-company-id="<?= (int) $campaign['company_id'] ?>" <?= $hidden ? 'hidden disabled' : '' ?> <?= $contentData['selected_campaign'] !== null && (int) $campaign['id'] === (int) $contentData['selected_campaign']['id'] ? 'selected' : '' ?>><?= escape($campaign['name'] . ' — ' . $campaign['company_name']) ?></option>
        <?php endforeach ?>
    </select></div>
    <div class="filter-buttons"><button type="submit">Terapkan</button>
    <a class="campaign-detail-link" href="<?= escape($app->url('admin') . '&section=content') ?>">Reset filter</a></div>
</form>

<?php if ($detail !== null):
    $detailAction = $contentBase . '&id=' . (int) $detail['id'];
    $canEdit = isset(ContentEditor::INITIAL_STATUSES[$detail['status']]) && $detail['company_status'] === 'active';
    $canSubmit = in_array($detail['status'], Approvals::SUBMITTABLE, true) && $detail['company_status'] === 'active';
    $calendarAt = $detail['scheduled_at'] ?? $detail['planned_at'];
    $calendarMonth = (new DateTimeImmutable($calendarAt === null ? 'now' : '@' . $calendarAt))
        ->setTimezone(new DateTimeZone($detail['company_timezone']))->format('Y-m');
    $steps = ['idea' => 'Ide', 'brief' => 'Brief / draft', 'pending_review' => 'Review', 'approved' => 'Disetujui', 'published' => 'Terbit'];
    $stepIndex = match ($detail['status']) {
        'idea' => 0, 'brief', 'ai_draft', 'needs_revision' => 1, 'pending_review' => 2,
        'approved', 'scheduled', 'processing' => 3, 'published' => 4, default => -1,
    };
?>
<section class="dashboard-panel campaign-detail" id="content-detail" aria-labelledby="content-detail-title">
    <div class="campaign-detail-head">
        <div>
            <span class="status-pill status-<?= escape($detail['status']) ?>"><?= escape(Dashboard::STATUSES[$detail['status']]) ?></span>
            <h2 id="content-detail-title"><?= escape($detail['title']) ?></h2>
            <p><?= icon('building') ?> <?= escape($detail['company_name']) ?> · <?= icon('file') ?> <?= escape(ContentEditor::FORMATS[$detail['format']] ?? $detail['format']) ?> · <?= escape($origin($detail)) ?></p>
        </div>
        <div class="campaign-detail-actions">
            <a class="calendar-secondary" href="<?= escape($contentBase) ?>"><?= icon('close') ?> Tutup</a>
            <?php if ($canEdit): ?><a class="calendar-secondary" href="<?= escape($detailAction . '&edit=1#content-create') ?>"><?= icon('edit') ?> Edit konten</a><?php endif ?>
        </div>
    </div>
    <?php if ($stepIndex >= 0): ?>
        <ol class="workflow-steps" aria-label="Tahap konten">
            <?php $i = 0; foreach ($steps as $label): ?>
                <li class="<?= $i < $stepIndex ? 'is-done' : ($i === $stepIndex ? 'is-current' : '') ?>"<?= $i === $stepIndex ? ' aria-current="step"' : '' ?>><span><?= $i < $stepIndex ? icon('check') : $i + 1 ?></span><?= escape($label) ?></li>
            <?php $i++; endforeach ?>
        </ol>
    <?php endif ?>
    <div class="campaign-detail-body">
        <div class="campaign-overview">
            <dl class="campaign-description">
                <dt>Brief</dt><dd class="preserve-lines"><?= escape($detail['brief'] === '' ? 'Belum ada brief.' : $detail['brief']) ?></dd>
                <dt>Pemilik</dt><dd><?= escape($detail['owner_name']) ?></dd>
                <dt>Tanggal rencana</dt><dd><?= $detail['planned_at'] === null ? 'Belum bertanggal' : escape(dashboardTime((int) $detail['planned_at'], $detail['company_timezone'])) ?> · <?= escape($detail['company_timezone']) ?></dd>
                <dt>Jadwal publikasi tersimpan</dt><dd><?= $detail['scheduled_at'] === null ? 'Belum dijadwalkan' : escape(dashboardTime((int) $detail['scheduled_at'], $detail['company_timezone'])) ?></dd>
                <dt>Kampanye</dt><dd><?php if ($detail['campaign_id'] !== null): ?><a class="campaign-detail-link" href="<?= escape($app->url('admin') . '&section=campaigns&id=' . (int) $detail['campaign_id'] . '#campaign-detail') ?>"><?= escape($detail['campaign_name']) ?></a><?php else: ?>Tanpa kampanye — kaitkan melalui detail kampanye.<?php endif ?></dd>
                <dt>Asal konten</dt><dd><?= $detail['ai_draft_id'] !== null ? 'Draft teks dari Studio AI.' : ($detail['observance_id'] === null ? 'Dibuat manual.' : 'Ide otomatis dari peringatan tahunan; menghapusnya tidak membuat ide ini muncul kembali.') ?></dd>
            </dl>
            <div class="form-actions">
                <a class="calendar-secondary" href="<?= escape($app->url('admin') . '&' . http_build_query(['section' => 'calendar', 'company' => $detail['company_id'], 'month' => $calendarMonth])) ?>"><?= icon('calendar') ?> Buka kalender</a>
                <?php if ($detail['ai_draft_id'] !== null): ?><a class="calendar-secondary" href="<?= escape($app->url('admin') . '&section=ai&id=' . (int) $detail['ai_draft_id'] . '#ai-detail') ?>"><?= icon('spark') ?> Lihat hasil AI per platform</a><?php endif ?>
            </div>
            <?php if ($contentData['images'] !== []): ?>
                <h3 class="campaign-content-heading">Aset gambar (<?= count($contentData['images']) ?>)</h3>
                <div class="media-strip">
                    <?php foreach ($contentData['images'] as $image): $imageUrl = $app->url('admin') . '&section=ai&id=' . (int) $image['draft_id'] . '&image=' . (int) $image['id']; ?>
                        <figure><a href="<?= escape($imageUrl) ?>" target="_blank" rel="noopener"><img class="ai-image-preview" src="<?= escape($imageUrl) ?>" alt="<?= escape('Aset gambar AI: ' . $detail['title']) ?>" loading="lazy"></a><figcaption><?= (int) $image['width'] ?> × <?= (int) $image['height'] ?> · belum dipublikasikan</figcaption></figure>
                    <?php endforeach ?>
                </div>
            <?php endif ?>
        </div>
        <div class="campaign-related">
            <h3 class="campaign-content-heading">Persetujuan</h3>
            <?php if ($canSubmit): ?>
                <form class="review-form" method="post" action="<?= escape($detailAction) ?>">
                    <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="submit_review"><input type="hidden" name="content_id" value="<?= (int) $detail['id'] ?>">
                    <label for="review-note"><?= $detail['status'] === 'needs_revision' ? 'Ringkas perbaikan yang sudah dilakukan (opsional)' : 'Catatan untuk reviewer (opsional)' ?></label>
                    <textarea id="review-note" name="note" rows="3" maxlength="2000" placeholder="Contoh: mohon cek klaim promo dan CTA."></textarea>
                    <button class="calendar-primary" type="submit"><?= icon('send') ?> Ajukan untuk review</button>
                </form>
            <?php elseif ($detail['status'] === 'pending_review'): ?>
                <p class="soft-note"><?= icon('clock') ?> Menunggu keputusan reviewer. <a class="campaign-detail-link" href="<?= escape($app->url('admin') . '&section=approvals') ?>">Buka antrean persetujuan</a></p>
            <?php elseif ($detail['status'] === 'approved'): ?>
                <p class="soft-note soft-note-good"><?= icon('check') ?> Konten sudah disetujui. Persetujuan tidak memicu publikasi otomatis.</p>
            <?php else: ?>
                <p class="soft-note">Konten tahap ini hanya dapat dibaca.</p>
            <?php endif ?>
            <?php if ($reviewHistory !== []): ?>
                <ol class="review-timeline" aria-label="Riwayat review">
                    <?php foreach ($reviewHistory as $entry): ?>
                        <li class="review-<?= escape($entry['action']) ?>"><strong><?= escape(Approvals::ACTIONS[$entry['action']] ?? $entry['action']) ?></strong><small><?= escape($entry['actor_name']) ?> · <?= escape(dashboardTime((int) $entry['created_at'], $detail['company_timezone'])) ?></small><?php if ($entry['note'] !== ''): ?><p class="preserve-lines"><?= escape($entry['note']) ?></p><?php endif ?></li>
                    <?php endforeach ?>
                </ol>
            <?php else: ?><p class="muted-text">Belum ada riwayat review.</p><?php endif ?>
            <?php if (isset(ContentEditor::INITIAL_STATUSES[$detail['status']])): ?>
                <details class="calendar-delete"><summary>Hapus konten</summary>
                    <form class="content-delete-form" method="post" action="<?= escape($detailAction) ?>">
                        <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="delete_content"><input type="hidden" name="content_id" value="<?= (int) $detail['id'] ?>">
                        <label><input type="checkbox" name="confirm_delete" value="1" required> Saya yakin menghapus konten ini dari daftar dan kalender.</label>
                        <button class="calendar-danger" type="submit">Hapus konten</button>
                    </form>
                </details>
            <?php endif ?>
        </div>
    </div>
</section>
<?php endif ?>

<section class="dashboard-panel campaign-list library-panel" aria-labelledby="library-title">
    <div class="panel-heading"><div><h2 id="library-title">Daftar konten</h2><p>Diurutkan dari yang terakhir diperbarui. Ide dan Brief dapat diedit; tahap lanjut hanya dibaca.</p></div><span class="count-chip"><?= $contentData['total'] ?> konten</span></div>
    <?php if ($contentData['items'] === []): ?>
        <div class="dashboard-empty"><?= icon('file') ?><h3>Belum ada konten sesuai filter</h3><p>Tambahkan ide baru atau ubah pencarian dan filter.</p></div>
    <?php else: ?>
        <div class="table-scroll"><table class="content-table library-table"><caption class="visually-hidden">Konten sesuai pencarian dan filter</caption><thead><tr><th scope="col">Konten</th><th scope="col">Status</th><th scope="col">Kampanye</th><th scope="col">Rencana</th><th scope="col"><span class="visually-hidden">Detail</span></th></tr></thead><tbody>
            <?php foreach ($contentData['items'] as $item): $isOpen = $detail !== null && (int) $detail['id'] === (int) $item['id']; ?>
                <tr<?= $isOpen ? ' class="is-open"' : '' ?>>
                    <td><a class="row-title" href="<?= escape($contentBase . '&id=' . (int) $item['id'] . '#content-detail') ?>"><?= escape($item['title']) ?></a>
                        <?php if ($item['brief'] !== ''): ?><small class="row-excerpt"><?= escape($excerpt($item['brief'])) ?></small><?php endif ?>
                        <small><?= escape($item['company_name']) ?> · <?= escape(ContentEditor::FORMATS[$item['format']] ?? $item['format']) ?> · <?= escape($origin($item)) ?></small></td>
                    <td><span class="status-pill status-<?= escape($item['status']) ?>"><?= escape(Dashboard::STATUSES[$item['status']]) ?></span></td>
                    <td><?= escape($item['campaign_name'] ?? '—') ?></td>
                    <td><?= $item['planned_at'] === null ? '<span class="muted-text">Belum bertanggal</span>' : escape(dashboardTime((int) $item['planned_at'], $item['company_timezone'])) ?></td>
                    <td><a class="campaign-detail-link" href="<?= escape($contentBase . '&id=' . (int) $item['id'] . '#content-detail') ?>">Lihat detail <?= icon('arrow') ?></a></td></tr>
            <?php endforeach ?>
        </tbody></table></div>
    <?php endif ?>
    <nav class="content-pagination" aria-label="Halaman daftar konten">
        <?php if ($contentData['page'] > 1): ?><a class="calendar-secondary" href="<?= escape(preg_replace('/&p=[0-9]+$/', '&p=' . ($contentData['page'] - 1), $contentBase)) ?>"><?= icon('back') ?> Sebelumnya</a><?php endif ?>
        <span>Halaman <?= $contentData['page'] ?> dari <?= $contentData['pages'] ?></span>
        <?php if ($contentData['page'] < $contentData['pages']): ?><a class="calendar-secondary" href="<?= escape(preg_replace('/&p=[0-9]+$/', '&p=' . ($contentData['page'] + 1), $contentBase)) ?>">Berikutnya <?= icon('arrow') ?></a><?php endif ?>
    </nav>
</section>
