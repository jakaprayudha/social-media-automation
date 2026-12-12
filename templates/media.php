<?php
declare(strict_types=1);
$mediaQuery = static fn (array $overrides = []): string => $app->url('admin') . '&' . http_build_query(array_merge([
    'section' => 'media', 'company' => $selectedCompany['id'] ?? 'all', 'platform' => $mediaFilters['platform'],
    'ratio' => $mediaFilters['ratio'], 'usage' => $mediaFilters['usage'],
], $overrides));
$unattached = $mediaData['all_total'] - $mediaData['attached'];
?>
<div class="page-heading page-heading-actions">
    <div><span>PERPUSTAKAAN VISUAL</span><h1>Aset media</h1><p>Semua gambar yang dihasilkan Studio AI di satu tempat. Pratinjau, unduh, lalu buka brief atau konten asalnya.</p></div>
    <a class="calendar-primary heading-action" href="<?= escape($app->url('admin') . '&section=ai') ?>"><?= icon('spark') ?> Buat di Studio AI</a>
</div>

<section class="campaign-stats media-stats" aria-label="Ringkasan aset">
    <a class="campaign-stat campaign-stat-active<?= $mediaFilters['usage'] === 'all' ? ' is-active' : '' ?>" href="<?= escape($mediaQuery(['usage' => 'all'])) ?>"><span class="campaign-stat-icon"><?= icon('image') ?></span><span><strong><?= $mediaData['all_total'] ?></strong>Total gambar</span></a>
    <a class="campaign-stat campaign-stat-completed<?= $mediaFilters['usage'] === 'attached' ? ' is-active' : '' ?>" href="<?= escape($mediaQuery(['usage' => 'attached'])) ?>"><span class="campaign-stat-icon"><?= icon('check') ?></span><span><strong><?= $mediaData['attached'] ?></strong>Terkait konten</span></a>
    <a class="campaign-stat campaign-stat-draft<?= $mediaFilters['usage'] === 'unattached' ? ' is-active' : '' ?>" href="<?= escape($mediaQuery(['usage' => 'unattached'])) ?>"><span class="campaign-stat-icon"><?= icon('layers') ?></span><span><strong><?= $unattached ?></strong>Belum dipakai</span></a>
</section>

<form class="calendar-filters company-filter" method="get" action="<?= escape($app->basePath() . '/index.php') ?>">
    <input type="hidden" name="page" value="admin"><input type="hidden" name="section" value="media">
    <div class="calendar-filter-field"><label for="media-company">Perusahaan</label><select id="media-company" name="company">
        <option value="all">Semua perusahaan</option>
        <?php foreach ($editorialCompanies as $company): ?><option value="<?= (int) $company['id'] ?>" <?= $selectedCompany !== null && (int) $company['id'] === (int) $selectedCompany['id'] ? 'selected' : '' ?>><?= escape($company['name']) ?></option><?php endforeach ?>
    </select></div>
    <div class="calendar-filter-field"><label for="media-platform">Platform</label><select id="media-platform" name="platform">
        <option value="all">Semua platform</option>
        <?php foreach (AiStudio::PLATFORMS as $value => $label): ?><option value="<?= escape($value) ?>" <?= $mediaFilters['platform'] === $value ? 'selected' : '' ?>><?= escape($label) ?></option><?php endforeach ?>
    </select></div>
    <div class="calendar-filter-field"><label for="media-ratio">Rasio</label><select id="media-ratio" name="ratio">
        <option value="all">Semua rasio</option>
        <?php foreach (AiImages::RATIOS as $value => $label): ?><option value="<?= escape($value) ?>" <?= $mediaFilters['ratio'] === $value ? 'selected' : '' ?>><?= escape($label) ?></option><?php endforeach ?>
    </select></div>
    <div class="calendar-filter-field"><label for="media-usage">Pemakaian</label><select id="media-usage" name="usage">
        <?php foreach (['all' => 'Semua', 'attached' => 'Terkait konten', 'unattached' => 'Belum dipakai'] as $value => $label): ?><option value="<?= escape($value) ?>" <?= $mediaFilters['usage'] === $value ? 'selected' : '' ?>><?= escape($label) ?></option><?php endforeach ?>
    </select></div>
    <div class="filter-buttons"><button type="submit">Terapkan</button><a class="campaign-detail-link" href="<?= escape($app->url('admin') . '&section=media') ?>">Reset filter</a></div>
</form>

<section class="campaign-list" aria-labelledby="media-title">
    <div class="section-title-row"><div><h2 id="media-title">Galeri</h2><p>Gambar terbaru lebih dulu. Semua gambar adalah hasil AI dan perlu diperiksa sebelum dipakai.</p></div><span class="count-chip"><?= $mediaData['total'] ?> gambar</span></div>
    <?php if ($mediaData['items'] === []): ?>
        <div class="dashboard-panel dashboard-empty"><?= icon('image') ?><h3>Belum ada gambar sesuai filter</h3><p>Buka brief di Studio AI yang sudah menghasilkan draft, lalu gunakan Generate gambar.</p></div>
    <?php else: ?>
        <div class="media-grid media-grid-library">
            <?php foreach ($mediaData['items'] as $image):
                $imageUrl = $app->url('admin') . '&section=ai&id=' . (int) $image['draft_id'] . '&image=' . (int) $image['id'];
            ?>
                <article class="media-card">
                    <a class="media-thumb ratio-<?= escape(str_replace(':', '-', $image['aspect_ratio'])) ?>" href="<?= escape($imageUrl) ?>" target="_blank" rel="noopener"><img src="<?= escape($imageUrl) ?>" alt="<?= escape('Gambar AI untuk ' . $image['draft_title']) ?>" loading="lazy"></a>
                    <div class="media-body">
                        <div class="platform-tags"><span class="platform-tag platform-<?= escape($image['platform']) ?>"><?= escape(AiStudio::PLATFORMS[$image['platform']] ?? $image['platform']) ?></span><span class="platform-tag"><?= escape($image['aspect_ratio']) ?></span></div>
                        <h3><?= escape($image['draft_title']) ?></h3>
                        <small><?= escape($image['company_name']) ?> · <?= (int) $image['width'] ?> × <?= (int) $image['height'] ?> · <?= escape(dashboardTime((int) $image['created_at'], $image['timezone'])) ?></small>
                        <?php if ($image['content_title'] !== null): ?><p class="media-usage"><?= icon('check') ?> Dipakai di <a href="<?= escape($app->url('admin') . '&section=content&id=' . (int) $image['content_id'] . '#content-detail') ?>"><?= escape($image['content_title']) ?></a></p><?php endif ?>
                        <div class="media-actions">
                            <a class="calendar-secondary" href="<?= escape($imageUrl . '&image_download=1') ?>" data-no-swap><?= icon('download') ?> Unduh</a>
                            <a class="campaign-detail-link" href="<?= escape($app->url('admin') . '&section=ai&id=' . (int) $image['draft_id'] . '#ai-image-' . (int) $image['id']) ?>">Brief asal <?= icon('arrow') ?></a>
                        </div>
                    </div>
                </article>
            <?php endforeach ?>
        </div>
        <?php if ($mediaData['pages'] > 1): ?>
            <nav class="content-pagination" aria-label="Halaman galeri">
                <?php if ($mediaData['page'] > 1): ?><a class="calendar-secondary" href="<?= escape($mediaQuery(['p' => $mediaData['page'] - 1])) ?>"><?= icon('back') ?> Sebelumnya</a><?php endif ?>
                <span>Halaman <?= $mediaData['page'] ?> dari <?= $mediaData['pages'] ?></span>
                <?php if ($mediaData['page'] < $mediaData['pages']): ?><a class="calendar-secondary" href="<?= escape($mediaQuery(['p' => $mediaData['page'] + 1])) ?>">Berikutnya <?= icon('arrow') ?></a><?php endif ?>
            </nav>
        <?php endif ?>
    <?php endif ?>
</section>
