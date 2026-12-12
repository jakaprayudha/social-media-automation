<?php
declare(strict_types=1);
$approvalBase = $app->url('admin') . '&' . http_build_query(['section' => 'approvals', 'company' => $selectedCompany['id'] ?? 'all', 'tab' => $approvalTab]);
$tabIcons = ['pending_review' => 'clock', 'needs_revision' => 'message', 'approved' => 'check'];
$tabTones = ['pending_review' => 'active', 'needs_revision' => 'draft', 'approved' => 'completed'];
$excerpt = static fn (string $text, int $length = 220): string => mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length)) . '…' : $text;
?>
<div class="page-heading page-heading-actions">
    <div><span>KONTROL KUALITAS</span><h1>Persetujuan</h1><p>Tinjau konten yang diajukan tim. Setujui bila siap, atau kembalikan dengan catatan revisi yang jelas. Persetujuan tidak mempublikasikan konten secara otomatis.</p></div>
    <form class="inline-filter" method="get" action="<?= escape($app->basePath() . '/index.php') ?>">
        <input type="hidden" name="page" value="admin"><input type="hidden" name="section" value="approvals"><input type="hidden" name="tab" value="<?= escape($approvalTab) ?>">
        <label class="visually-hidden" for="approval-company">Perusahaan</label>
        <select id="approval-company" name="company"><option value="all">Semua perusahaan</option><?php foreach ($editorialCompanies as $company): ?><option value="<?= (int) $company['id'] ?>" <?= $selectedCompany !== null && (int) $company['id'] === (int) $selectedCompany['id'] ? 'selected' : '' ?>><?= escape($company['name']) ?></option><?php endforeach ?></select>
        <button type="submit">Terapkan filter</button>
    </form>
</div>

<nav class="campaign-stats approval-tabs" aria-label="Tahap persetujuan">
    <?php foreach (Approvals::TABS as $value => $label): ?>
        <a class="campaign-stat campaign-stat-<?= $tabTones[$value] ?><?= $approvalTab === $value ? ' is-active' : '' ?>" href="<?= escape($app->url('admin') . '&' . http_build_query(['section' => 'approvals', 'company' => $selectedCompany['id'] ?? 'all', 'tab' => $value])) ?>"<?= $approvalTab === $value ? ' aria-current="true"' : '' ?>>
            <span class="campaign-stat-icon"><?= icon($tabIcons[$value]) ?></span><span><strong><?= $approvalData['counts'][$value] ?></strong><?= escape($label) ?></span>
        </a>
    <?php endforeach ?>
</nav>

<section class="campaign-list" aria-labelledby="approval-title">
    <div class="section-title-row"><div><h2 id="approval-title"><?= escape(Approvals::TABS[$approvalTab]) ?></h2><p><?= $approvalTab === 'pending_review' ? 'Yang paling lama menunggu tampil lebih dulu.' : 'Keputusan terbaru tampil lebih dulu.' ?></p></div><span class="count-chip"><?= count($approvalData['items']) ?> konten</span></div>
    <?php if ($approvalData['items'] === []): ?>
        <div class="dashboard-panel dashboard-empty"><?= icon('shield') ?><h3><?= $approvalTab === 'pending_review' ? 'Tidak ada konten yang menunggu review' : 'Belum ada konten di tahap ini' ?></h3><p>Konten diajukan dari detail di menu <a class="campaign-detail-link" href="<?= escape($app->url('admin') . '&section=content') ?>">Ide &amp; draft</a>.</p></div>
    <?php else: ?>
        <div class="review-list">
            <?php foreach ($approvalData['items'] as $item): $contentUrl = $app->url('admin') . '&section=content&id=' . (int) $item['id'] . '#content-detail'; ?>
                <article class="dashboard-panel review-card" id="review-<?= (int) $item['id'] ?>">
                    <div class="review-main">
                        <div class="campaign-card-top"><span class="status-pill status-<?= escape($item['status']) ?>"><?= escape(Dashboard::STATUSES[$item['status']]) ?></span>
                            <span class="campaign-when"><?= $item['last_review_at'] !== null ? escape(dashboardTime((int) $item['last_review_at'], $item['timezone'])) : escape(dashboardTime((int) $item['updated_at'], $item['timezone'])) ?></span></div>
                        <h3><a href="<?= escape($contentUrl) ?>"><?= escape($item['title']) ?></a></h3>
                        <p class="campaign-company"><?= escape($item['company_name']) ?> · <?= escape(ContentEditor::FORMATS[$item['format']] ?? $item['format']) ?> · <?= escape($item['campaign_name'] ?? 'Tanpa kampanye') ?> · Pemilik: <?= escape($item['owner_name']) ?></p>
                        <?php if ($item['brief'] !== ''): ?><p class="review-brief preserve-lines"><?= escape($excerpt($item['brief'])) ?></p><?php endif ?>
                        <div class="platform-tags">
                            <span class="platform-tag"><?= icon('calendar') ?> <?= $item['calendar_at'] === null ? 'Belum bertanggal' : escape(dashboardTime((int) $item['calendar_at'], $item['timezone'])) ?></span>
                            <?php if ($item['ai_draft_id'] !== null): ?><a class="platform-tag" href="<?= escape($app->url('admin') . '&section=ai&id=' . (int) $item['ai_draft_id'] . '#ai-detail') ?>"><?= icon('spark') ?> Hasil Studio AI</a><?php endif ?>
                            <?php if ((int) $item['image_count'] > 0): ?><span class="platform-tag"><?= icon('image') ?> <?= (int) $item['image_count'] ?> gambar</span><?php endif ?>
                        </div>
                        <?php if ($item['last_action'] !== null): ?>
                            <div class="review-last review-<?= escape($item['last_action']) ?>"><strong><?= escape(Approvals::ACTIONS[$item['last_action']] ?? '') ?></strong> oleh <?= escape($item['last_reviewer'] ?? '—') ?><?php if ($item['last_note'] !== ''): ?><p class="preserve-lines"><?= escape($item['last_note']) ?></p><?php endif ?></div>
                        <?php endif ?>
                    </div>
                    <div class="review-side">
                        <?php if ($item['status'] === 'pending_review'): ?>
                            <form class="review-form" method="post" action="<?= escape($approvalBase) ?>">
                                <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="content_id" value="<?= (int) $item['id'] ?>">
                                <label for="review-note-<?= (int) $item['id'] ?>">Catatan reviewer</label>
                                <textarea id="review-note-<?= (int) $item['id'] ?>" name="note" rows="4" maxlength="2000" placeholder="Wajib diisi bila meminta revisi."></textarea>
                                <div class="review-buttons">
                                    <button class="calendar-primary" type="submit" name="action" value="approve_content"><?= icon('check') ?> Setujui</button>
                                    <button class="calendar-secondary" type="submit" name="action" value="request_revision"><?= icon('message') ?> Minta revisi</button>
                                </div>
                            </form>
                        <?php elseif ($item['status'] === 'needs_revision'): ?>
                            <p class="soft-note"><?= icon('clock') ?> Menunggu pemilik memperbaiki dan mengajukan ulang.</p>
                        <?php else: ?>
                            <p class="soft-note soft-note-good"><?= icon('check') ?> Siap dijadwalkan. Tidak ada publikasi otomatis.</p>
                        <?php endif ?>
                        <a class="campaign-detail-link" href="<?= escape($contentUrl) ?>">Buka konten &amp; riwayat <?= icon('arrow') ?></a>
                    </div>
                </article>
            <?php endforeach ?>
        </div>
    <?php endif ?>
</section>
