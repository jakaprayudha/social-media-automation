<?php
declare(strict_types=1);
$selectedCompany = $studioData['selected_company'];
$detail = $studioData['detail'];
$studioBase = $app->url('admin') . '&' . http_build_query(['section' => 'ai', 'company' => $selectedCompany['id'] ?? 'all']);
$imageReady = GeminiImage::configured($app);
$statusCounts = array_fill_keys(array_keys(AiStudio::STATUSES), 0);
foreach ($studioData['items'] as $item) {
    $statusCounts[$item['status']] = ($statusCounts[$item['status']] ?? 0) + 1;
}
$aiStatusClass = ['brief' => 'idea', 'queued' => 'pending_review', 'processing' => 'pending_review', 'generated' => 'approved', 'failed' => 'failed'];
?>
<div class="page-heading page-heading-actions">
    <div><span>KREASI MULTIPLATFORM</span><h1>Studio AI</h1><p>Satu brief untuk blog, konten umum, Instagram, YouTube, TikTok, dan Facebook. Hasilnya draft yang tetap perlu diperiksa sebelum posting.</p></div>
    <a class="calendar-primary heading-action" href="<?= escape($studioBase . '#ai-create') ?>" data-open-details="ai-create"><?= icon('spark') ?> Brief baru</a>
</div>

<section class="ai-overview" aria-label="Status Studio AI">
    <div class="ai-engine<?= $studioData['configured'] ? ' is-ready' : '' ?>">
        <span class="ai-engine-icon"><?= icon('spark') ?></span>
        <div><strong>Teks Gemini</strong><span class="count-chip <?= $studioData['configured'] ? 'chip-on' : 'chip-off' ?>"><?= $studioData['configured'] ? 'Gemini terkonfigurasi' : 'Gemini belum dikonfigurasi' ?></span></div>
    </div>
    <div class="ai-engine<?= $imageReady ? ' is-ready' : '' ?>">
        <span class="ai-engine-icon"><?= icon('image') ?></span>
        <div><strong>Gambar</strong><span class="count-chip <?= $imageReady ? 'chip-on' : 'chip-off' ?>"><?= $imageReady ? 'Model gambar siap' : 'Model gambar belum diatur' ?></span></div>
    </div>
    <div class="ai-mini-stats">
        <div><strong><?= count($studioData['items']) ?></strong><span>Brief terbaru</span></div>
        <div><strong><?= $statusCounts['generated'] ?></strong><span>Draft dihasilkan</span></div>
        <div><strong><?= $statusCounts['queued'] + $statusCounts['processing'] ?></strong><span>Dalam antrean</span></div>
        <div><strong><?= $statusCounts['failed'] ?></strong><span>Gagal</span></div>
    </div>
</section>
<?php if (!$studioData['configured']): ?><p class="error-notice">API Gemini belum dikonfigurasi. Anda tetap bisa menyimpan brief, tetapi generate dinonaktifkan. Administrator perlu mengatur bagian <code>ai</code> di konfigurasi privat; jangan kirim API key lewat chat.</p><?php endif ?>

<details class="content-create dashboard-panel" id="ai-create" <?= $aiFormOpen ? 'open' : '' ?>>
    <summary>+ Buat brief Studio AI</summary>
    <form class="content-create-form" method="post" action="<?= escape($studioBase) ?>">
        <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="create_ai_brief"><input type="hidden" name="creation_key" value="<?= escape($aiForm['creation_key']) ?>">
        <p>Brief disimpan dulu tanpa dikirim ke Gemini. Gunakan informasi publik yang disetujui, bukan password, data pelanggan, atau rahasia perusahaan. Brief tersimpan tidak dapat diedit; buat brief baru untuk revisi.</p>
        <div class="content-form-grid">
            <div><label for="content-company">Perusahaan</label><select id="content-company" name="company_id" required><option value="">Pilih perusahaan aktif</option>
                <?php foreach ($studioData['companies'] as $company): if ($company['status'] !== 'active') { continue; } $brand = $aiBrands[(int) $company['id']] ?? null; ?><option value="<?= (int) $company['id'] ?>" data-brand-audience="<?= escape(mb_substr((string) ($brand['audience'] ?? ''), 0, 500)) ?>" data-brand-tone="<?= escape(mb_substr((string) ($brand['voice'] ?? ''), 0, 200)) ?>" <?= (string) $company['id'] === ($aiForm['company_id'] ?: (string) ($selectedCompany['id'] ?? '')) ? 'selected' : '' ?>><?= escape($company['name']) ?></option><?php endforeach ?>
            </select></div>
            <div><label for="content-campaign">Kampanye (opsional)</label><select id="content-campaign" name="campaign_id"><option value="">Tanpa kampanye</option>
                <?php foreach ($studioData['campaigns'] as $campaign): if ($campaign['status'] === 'archived') { continue; } ?><option value="<?= (int) $campaign['id'] ?>" data-company-id="<?= (int) $campaign['company_id'] ?>" <?= (string) $campaign['id'] === $aiForm['campaign_id'] ? 'selected' : '' ?>><?= escape($campaign['name'] . ' — ' . $campaign['company_name']) ?></option><?php endforeach ?>
            </select></div>
            <div><label for="ai-title">Judul / topik</label><input id="ai-title" name="title" maxlength="200" value="<?= escape($aiForm['title']) ?>" required></div>
            <div><label for="ai-media">Jenis hasil yang direncanakan</label><select id="ai-media" name="media_type"><?php foreach (AiStudio::MEDIA as $value => $label): ?><option value="<?= escape($value) ?>" <?= $aiForm['media_type'] === $value ? 'selected' : '' ?>><?= escape($label) ?></option><?php endforeach ?></select></div>
            <div><label for="ai-audience">Audiens</label><input id="ai-audience" name="audience" maxlength="500" value="<?= escape($aiForm['audience']) ?>" placeholder="Contoh: pemilik UMKM Indonesia" required></div>
            <div><label for="ai-tone">Gaya bahasa</label><input id="ai-tone" name="tone" maxlength="200" value="<?= escape($aiForm['tone']) ?>" required></div>
            <div class="campaign-wide"><label for="ai-brief">Brief &amp; tujuan</label><textarea id="ai-brief" name="brief" rows="5" maxlength="5000" required><?= escape($aiForm['brief']) ?></textarea></div>
            <div class="campaign-wide"><label for="ai-facts">Fakta publik yang disetujui (opsional)</label><textarea id="ai-facts" name="facts" rows="3" maxlength="3000"><?= escape($aiForm['facts']) ?></textarea><small>Masukkan hanya fakta yang boleh dikirim ke Gemini. Tanpa fakta, AI tidak boleh mengarang klaim produk.</small></div>
        </div>
        <p class="muted-text">Audiens dan gaya bahasa terisi otomatis dari <a class="campaign-detail-link" href="<?= escape($app->url('admin') . '&section=brands') ?>">Profil merek</a> saat perusahaan dipilih. Anda tetap bisa mengubahnya.</p>
        <fieldset class="ai-platforms"><legend>Platform tujuan (pilih minimal satu)</legend><?php foreach (AiStudio::PLATFORMS as $value => $label): ?><label class="platform-option"><input type="checkbox" name="platforms[]" value="<?= escape($value) ?>" <?= in_array($value, $aiPlatforms, true) ? 'checked' : '' ?>> <span><?= escape($label) ?></span></label><?php endforeach ?></fieldset>
        <div class="form-actions"><button class="calendar-primary" type="submit">Simpan brief</button></div>
    </form>
</details>

<?php if ($detail !== null):
    $detailAction = $studioBase . '&id=' . (int) $detail['id'];
    $pending = in_array($detail['status'], ['queued', 'processing'], true);
?>
<section class="dashboard-panel campaign-detail" id="ai-detail" aria-labelledby="ai-detail-title"<?= $pending ? ' data-auto-refresh="8"' : '' ?>>
    <div class="campaign-detail-head">
        <div>
            <span class="status-pill status-<?= escape($aiStatusClass[$detail['status']] ?? 'idea') ?>"><?= escape(AiStudio::STATUSES[$detail['status']]) ?></span>
            <h2 id="ai-detail-title"><?= escape($detail['title']) ?></h2>
            <p><?= icon('building') ?> <?= escape($detail['company_name']) ?> · <?= icon('file') ?> <?= escape(AiStudio::MEDIA[$detail['media_type']]) ?> · <?= escape($detail['campaign_name'] ?? 'Tanpa kampanye') ?></p>
        </div>
        <div class="campaign-detail-actions">
            <a class="calendar-secondary" href="<?= escape($studioBase) ?>"><?= icon('close') ?> Tutup</a>
            <a class="calendar-secondary" href="<?= escape($detailAction . '#ai-detail') ?>"><?= icon('clock') ?> Muat ulang status</a>
        </div>
    </div>
    <div class="automation-body">
        <div class="platform-tags"><?php foreach ($detail['platform_list'] as $platform): ?><span class="platform-tag platform-<?= escape($platform) ?>"><?= escape(AiStudio::PLATFORMS[$platform]) ?></span><?php endforeach ?></div>
        <dl class="campaign-description ai-brief-facts"><dt>Brief</dt><dd class="preserve-lines"><?= escape($detail['brief']) ?></dd><dt>Audiens / gaya</dt><dd><?= escape($detail['audience'] . ' / ' . $detail['tone']) ?></dd><dt>Fakta publik</dt><dd class="preserve-lines"><?= escape($detail['facts'] ?: 'Tidak diberikan; jangan mengarang klaim.') ?></dd><dt>Model / percobaan</dt><dd><?= escape($detail['model'] ?? 'Belum dijalankan') ?> · <?= (int) $detail['attempt_count'] ?> dari 3 · <?= escape($detail['prompt_version']) ?></dd></dl>
        <?php if ($detail['last_error'] !== null): ?><p class="error-notice" role="alert"><?= escape(AiStudio::ERRORS[$detail['last_error']] ?? 'Generasi gagal.') ?></p><?php endif ?>
        <?php if (in_array($detail['status'], ['brief', 'failed'], true) && (int) $detail['attempt_count'] < 3): ?>
            <form class="ai-action-form consent-card" method="post" action="<?= escape($detailAction) ?>">
                <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="generate_ai"><input type="hidden" name="draft_id" value="<?= (int) $detail['id'] ?>"><input type="hidden" name="version" value="<?= (int) $detail['version'] ?>">
                <label><input type="checkbox" name="consent" value="1" required <?= $studioData['configured'] ? '' : 'disabled' ?>> Saya menyetujui pengiriman nama perusahaan, brief, audiens, gaya, fakta publik, dan platform ke Google Gemini serta kemungkinan biaya API. Tidak memuat data rahasia.</label>
                <button class="calendar-primary" type="submit" <?= $studioData['configured'] ? '' : 'disabled' ?>><?= $detail['status'] === 'failed' ? 'Coba ulang generasi' : 'Generate draft teks' ?></button>
            </form>
        <?php elseif ($pending): ?>
            <p class="soft-note ai-pending"><span class="spinner" aria-hidden="true"></span> <?= $detail['status'] === 'queued' ? 'Menunggu giliran diproses server.' : 'Sedang diproses Gemini.' ?> Halaman ini memeriksa status secara otomatis. Tidak ada retry otomatis untuk menghindari biaya ganda.</p>
        <?php elseif ($detail['status'] === 'failed'): ?><p class="soft-note">Batas tiga percobaan tercapai. Perbaiki konfigurasi atau buat brief baru.</p><?php endif ?>

        <?php if ($detail['result'] !== null): ?>
            <div class="ai-result-bar">
                <p class="notice">Draft teks berhasil dihasilkan dan belum disetujui atau diposting. Gunakan Generate gambar untuk membuat file visual terpisah.</p>
                <div class="form-actions">
                    <a class="calendar-secondary" href="<?= escape($detailAction . '&download=1') ?>" data-no-swap><?= icon('download') ?> Unduh paket teks (.txt)</a>
                    <?php if ($detail['content_id'] !== null): ?><a class="calendar-primary" href="<?= escape($app->url('admin') . '&section=content&id=' . (int) $detail['content_id'] . '#content-detail') ?>"><?= icon('file') ?> Buka Draft AI tersimpan</a><?php endif ?>
                </div>
            </div>
            <?php foreach ($detail['result']['variants'] as $index => $variant): ?>
                <details class="ai-result" data-variant <?= $index === 0 ? 'open' : '' ?>><summary><span class="platform-tag platform-<?= escape($variant['platform']) ?>"><?= escape(AiStudio::PLATFORMS[$variant['platform']]) ?></span> <?= escape($variant['title']) ?></summary>
                    <div class="ai-fields">
                        <?php foreach (AiStudio::OUTPUT_FIELDS as $field => $label): if ($variant[$field] === '') { continue; } $fieldId = 'result-' . $variant['platform'] . '-' . $field; ?>
                            <div class="ai-field<?= in_array($field, ['body', 'script', 'caption'], true) ? ' is-wide' : '' ?>">
                                <div class="ai-field-head"><label for="<?= escape($fieldId) ?>"><?= escape($label) ?></label><button class="copy-button" type="button" data-copy="<?= escape($fieldId) ?>"><?= icon('copy') ?> <span>Salin</span></button></div>
                                <textarea id="<?= escape($fieldId) ?>" rows="<?= in_array($field, ['body', 'script'], true) ? '9' : ($field === 'caption' ? '5' : '3') ?>" readonly><?= escape($variant[$field]) ?></textarea>
                            </div>
                        <?php endforeach ?>
                    </div>
                    <?php require __DIR__ . '/ai-image-form.php'; ?>
                    <div class="ai-checks"><h3><?= icon('shield') ?> Pemeriksaan sebelum posting</h3><ul><?php foreach ($variant['checks'] as $check): ?><li><?= escape($check) ?></li><?php endforeach ?></ul></div>
                </details>
            <?php endforeach ?>
            <?php if ($detail['content_id'] === null): ?>
                <form class="ai-action-form consent-card" method="post" action="<?= escape($detailAction) ?>">
                    <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="save_ai_content"><input type="hidden" name="draft_id" value="<?= (int) $detail['id'] ?>">
                    <label><input type="checkbox" name="confirm_draft" value="1" required> Simpan sebagai Draft AI yang masih perlu review, bukan persetujuan atau publikasi.</label><button class="calendar-primary" type="submit">Simpan ke Ide &amp; Draft</button>
                </form>
            <?php endif ?>
            <?php require __DIR__ . '/ai-images.php'; ?>
        <?php endif ?>
    </div>
</section>
<?php endif ?>

<section class="campaign-list" aria-labelledby="ai-history-title">
    <div class="section-title-row">
        <div><h2 id="ai-history-title">Riwayat Studio AI</h2><p>Maksimal 50 brief terbaru. Semua brief tetap tersimpan.</p></div>
        <form class="inline-filter" method="get" action="<?= escape($app->basePath() . '/index.php') ?>">
            <input type="hidden" name="page" value="admin"><input type="hidden" name="section" value="ai">
            <label class="visually-hidden" for="ai-company-filter">Perusahaan</label><select id="ai-company-filter" name="company"><option value="all">Semua perusahaan</option><?php foreach ($studioData['companies'] as $company): ?><option value="<?= (int) $company['id'] ?>" <?= $selectedCompany !== null && (int) $company['id'] === (int) $selectedCompany['id'] ? 'selected' : '' ?>><?= escape($company['name']) ?></option><?php endforeach ?></select><button type="submit">Terapkan filter</button>
        </form>
    </div>
    <?php if ($studioData['items'] === []): ?><div class="dashboard-panel dashboard-empty"><?= icon('spark') ?><h3>Belum ada brief AI</h3><p>Mulai dari topik, audiens, dan platform tujuan. Tidak ada hasil AI contoh yang dibuat otomatis.</p></div>
    <?php else: ?>
        <div class="campaign-cards">
            <?php foreach ($studioData['items'] as $item): $isOpen = $detail !== null && (int) $detail['id'] === (int) $item['id']; $platforms = json_decode($item['platforms'], true) ?: []; ?>
                <article class="campaign-card<?= $isOpen ? ' is-open' : '' ?>">
                    <div class="campaign-card-top"><span class="status-pill status-<?= escape($aiStatusClass[$item['status']] ?? 'idea') ?>"><?= escape(AiStudio::STATUSES[$item['status']]) ?></span><span class="campaign-when"><?= escape(dashboardTime((int) $item['updated_at'], 'Asia/Jakarta')) ?></span></div>
                    <h3><a href="<?= escape($studioBase . '&id=' . (int) $item['id'] . '#ai-detail') ?>"><?= escape($item['title']) ?></a></h3>
                    <p class="campaign-company"><?= escape($item['company_name']) ?> · <?= escape(AiStudio::MEDIA[$item['media_type']]) ?></p>
                    <div class="platform-tags"><?php foreach ($platforms as $platform): if (!is_string($platform) || !isset(AiStudio::PLATFORMS[$platform])) { continue; } ?><span class="platform-tag platform-<?= escape($platform) ?>"><?= escape(AiStudio::PLATFORMS[$platform]) ?></span><?php endforeach ?></div>
                    <div class="campaign-card-foot">
                        <span><?= $item['content_id'] === null ? 'Belum disimpan ke konten' : 'Tersimpan sebagai Draft AI' ?></span>
                        <a class="campaign-detail-link" href="<?= escape($studioBase . '&id=' . (int) $item['id'] . '#ai-detail') ?>">Lihat detail <?= icon('arrow') ?></a>
                    </div>
                    <small class="campaign-owner">Pemilik: <?= escape($item['owner_name']) ?></small>
                </article>
            <?php endforeach ?>
        </div>
    <?php endif ?>
</section>
