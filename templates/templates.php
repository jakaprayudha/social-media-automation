<?php
declare(strict_types=1);
$templateBase = $app->url('admin') . '&' . http_build_query([
    'section' => 'templates', 'company' => $selectedCompany['id'] ?? 'all', 'status' => $templateStatus, 'q' => $templateSearch,
]);
$activeCount = count(array_filter($templateItems, static fn (array $t): bool => $t['status'] === 'active'));
?>
<div class="page-heading page-heading-actions">
    <div><span>EDITORIAL &amp; KONSISTENSI</span><h1>Template konten</h1><p>Simpan pola caption, struktur brief, dan hashtag yang sering dipakai. Gunakan template untuk mengisi form Ide &amp; draft dalam sekali klik.</p></div>
    <a class="calendar-primary heading-action" href="<?= escape($templateBase . '#template-form') ?>" data-open-details="template-form"><?= icon('layers') ?> Template baru</a>
</div>

<details class="content-create dashboard-panel" id="template-form" <?= $templateFormOpen ? 'open' : '' ?>>
    <summary><?= $templateEdit !== null ? 'Edit template: ' . escape($templateEdit['name']) : '+ Tambah template' ?></summary>
    <form class="content-create-form" method="post" action="<?= escape($templateBase) ?>">
        <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="save_template">
        <input type="hidden" name="creation_key" value="<?= escape($templateForm['creation_key']) ?>">
        <input type="hidden" name="template_id" value="<?= $templateEdit !== null ? (int) $templateEdit['id'] : '' ?>">
        <?php if ($templateEdit !== null): ?><input type="hidden" name="version" value="<?= (int) $templateEdit['version'] ?>"><?php endif ?>
        <p>Template tidak memicu publikasi. Gunakan penanda seperti <code>[produk]</code> atau <code>[tanggal]</code> untuk bagian yang perlu diganti.</p>
        <div class="content-form-grid">
            <div><label for="template-name">Nama template</label><input id="template-name" name="name" maxlength="120" value="<?= escape($templateForm['name']) ?>" placeholder="Contoh: Promo produk mingguan" required></div>
            <div><label for="template-company">Berlaku untuk</label><select id="template-company" name="company_id">
                <option value="">Semua perusahaan</option>
                <?php foreach ($editorialCompanies as $company): if ($company['status'] !== 'active') { continue; } ?><option value="<?= (int) $company['id'] ?>" <?= (string) $company['id'] === $templateForm['company_id'] ? 'selected' : '' ?>><?= escape($company['name']) ?></option><?php endforeach ?>
            </select></div>
            <div><label for="template-platform">Platform utama</label><select id="template-platform" name="platform">
                <?php foreach (AiStudio::PLATFORMS as $value => $label): ?><option value="<?= escape($value) ?>" <?= $templateForm['platform'] === $value ? 'selected' : '' ?>><?= escape($label) ?></option><?php endforeach ?>
            </select></div>
            <div><label for="template-format">Format konten</label><select id="template-format" name="format">
                <?php foreach (ContentEditor::FORMATS as $value => $label): ?><option value="<?= escape($value) ?>" <?= $templateForm['format'] === $value ? 'selected' : '' ?>><?= escape($label) ?></option><?php endforeach ?>
            </select></div>
            <div class="campaign-wide"><label for="template-body">Isi template</label><textarea id="template-body" name="body" rows="7" maxlength="5000" required placeholder="Hook pembuka…&#10;&#10;Isi pesan utama tentang [produk]…&#10;&#10;CTA: …"><?= escape($templateForm['body']) ?></textarea></div>
            <div><label for="template-hashtags">Hashtag (opsional)</label><input id="template-hashtags" name="hashtags" maxlength="500" value="<?= escape($templateForm['hashtags']) ?>" placeholder="#promo #umkm"></div>
            <div><label for="template-notes">Catatan internal (opsional)</label><input id="template-notes" name="notes" maxlength="1000" value="<?= escape($templateForm['notes']) ?>" placeholder="Kapan template ini cocok dipakai"></div>
        </div>
        <div class="form-actions">
            <button class="calendar-primary" type="submit">Simpan template</button>
            <?php if ($templateEdit !== null): ?><a class="calendar-secondary" href="<?= escape($templateBase) ?>">Batal edit</a><?php endif ?>
        </div>
    </form>
</details>

<form class="calendar-filters company-filter" method="get" action="<?= escape($app->basePath() . '/index.php') ?>">
    <input type="hidden" name="page" value="admin"><input type="hidden" name="section" value="templates">
    <div class="calendar-filter-field filter-search"><label for="template-search">Cari template</label><input id="template-search" type="search" name="q" maxlength="200" value="<?= escape($templateSearch) ?>" placeholder="Nama, isi, atau hashtag"></div>
    <div class="calendar-filter-field"><label for="template-company-filter">Perusahaan</label><select id="template-company-filter" name="company">
        <option value="all">Semua perusahaan</option>
        <?php foreach ($editorialCompanies as $company): ?><option value="<?= (int) $company['id'] ?>" <?= $selectedCompany !== null && (int) $company['id'] === (int) $selectedCompany['id'] ? 'selected' : '' ?>><?= escape($company['name']) ?></option><?php endforeach ?>
    </select></div>
    <div class="calendar-filter-field"><label for="template-status-filter">Status</label><select id="template-status-filter" name="status">
        <option value="all" <?= $templateStatus === 'all' ? 'selected' : '' ?>>Semua</option>
        <?php foreach (ContentTemplates::STATUSES as $value => $label): ?><option value="<?= escape($value) ?>" <?= $templateStatus === $value ? 'selected' : '' ?>><?= escape($label) ?></option><?php endforeach ?>
    </select></div>
    <div class="filter-buttons"><button type="submit">Terapkan</button><a class="campaign-detail-link" href="<?= escape($app->url('admin') . '&section=templates') ?>">Reset filter</a></div>
</form>

<section class="campaign-list" aria-labelledby="template-list-title">
    <div class="section-title-row"><div><h2 id="template-list-title">Pustaka template</h2><p>Template paling sering dipakai tampil lebih dulu. Template perusahaan hanya muncul saat perusahaan itu dipilih atau tanpa filter.</p></div><span class="count-chip"><?= count($templateItems) ?> template · <?= $activeCount ?> aktif</span></div>
    <?php if ($templateItems === []): ?>
        <div class="dashboard-panel dashboard-empty"><?= icon('layers') ?><h3>Belum ada template</h3><p>Buat template pertama dari caption yang paling sering Anda tulis ulang.</p></div>
    <?php else: ?>
        <div class="campaign-cards template-cards">
            <?php foreach ($templateItems as $template):
                $useUrl = $app->url('admin') . '&' . http_build_query(['section' => 'content', 'template' => $template['id']]) . '#content-create';
                $bodyId = 'template-body-' . (int) $template['id'];
            ?>
                <article class="campaign-card template-card<?= $template['status'] === 'archived' ? ' campaign-card-archived' : '' ?><?= $templateEdit !== null && (int) $templateEdit['id'] === (int) $template['id'] ? ' is-open' : '' ?>">
                    <div class="campaign-card-top">
                        <span class="platform-tag platform-<?= escape($template['platform']) ?>"><?= escape(AiStudio::PLATFORMS[$template['platform']] ?? $template['platform']) ?></span>
                        <span class="campaign-when"><?= $template['status'] === 'archived' ? 'Diarsipkan' : 'Dipakai ' . (int) $template['usage_count'] . '×' ?></span>
                    </div>
                    <h3><?= escape($template['name']) ?></h3>
                    <p class="campaign-company"><?= escape($template['company_name'] ?? 'Semua perusahaan') ?> · <?= escape(ContentEditor::FORMATS[$template['format']] ?? $template['format']) ?></p>
                    <textarea class="template-preview" id="<?= escape($bodyId) ?>" rows="5" readonly aria-label="<?= escape('Isi template ' . $template['name']) ?>"><?= escape(ContentTemplates::briefFrom($template)) ?></textarea>
                    <?php if ($template['notes'] !== ''): ?><p class="template-notes"><?= icon('message') ?> <?= escape($template['notes']) ?></p><?php endif ?>
                    <div class="template-actions">
                        <?php if ($template['status'] === 'active'): ?>
                            <a class="calendar-primary" href="<?= escape($useUrl) ?>"><?= icon('file') ?> Gunakan</a>
                            <button class="copy-button" type="button" data-copy="<?= escape($bodyId) ?>"><?= icon('copy') ?> <span>Salin</span></button>
                            <a class="calendar-secondary" href="<?= escape($templateBase . '&edit=' . (int) $template['id'] . '#template-form') ?>"><?= icon('edit') ?> Edit</a>
                        <?php endif ?>
                        <form method="post" action="<?= escape($templateBase) ?>">
                            <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="template_id" value="<?= (int) $template['id'] ?>"><input type="hidden" name="version" value="<?= (int) $template['version'] ?>">
                            <?php if ($template['status'] === 'active'): ?>
                                <input type="hidden" name="action" value="archive_template"><button class="text-button" type="submit">Arsipkan</button>
                            <?php else: ?>
                                <input type="hidden" name="action" value="restore_template"><button class="calendar-secondary" type="submit">Aktifkan kembali</button>
                            <?php endif ?>
                        </form>
                    </div>
                    <small class="campaign-owner">Dibuat oleh <?= escape($template['owner_name']) ?> · diperbarui <?= escape(dashboardTime((int) $template['updated_at'], 'Asia/Jakarta')) ?></small>
                </article>
            <?php endforeach ?>
        </div>
    <?php endif ?>
</section>
