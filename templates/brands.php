<?php
declare(strict_types=1);
$swatch = static fn (string $color): string => preg_match('/\A#[0-9a-f]{6}\z/', $color)
    ? '<svg class="brand-swatch" viewBox="0 0 24 24" aria-hidden="true"><rect width="24" height="24" rx="6" fill="' . $color . '"/></svg>' : '';
$filled = static fn (?array $profile): int => $profile === null ? 0 : count(array_filter(
    array_merge(array_keys(BrandProfiles::FIELDS), ['website', 'primary_color', 'secondary_color']),
    static fn (string $field): bool => trim((string) $profile[$field]) !== ''));
$totalFields = count(BrandProfiles::FIELDS) + 3;
$placeholders = [
    'tagline' => 'Contoh: Koneksi andal untuk bisnis Indonesia', 'voice' => 'Contoh: profesional, hangat, tidak berlebihan',
    'audience' => 'Contoh: pemilik UMKM dan tim IT perusahaan menengah', 'pillars' => "Contoh:\n- Edukasi teknologi\n- Studi kasus pelanggan\n- Promo & event",
    'do_words' => 'Contoh: solusi, andal, tim kami siap membantu', 'dont_words' => 'Contoh: termurah, 100% tanpa gangguan, klaim tanpa data',
    'hashtags' => '#namabrand #kampanye',
];
?>
<div class="page-heading">
    <span>ORGANISASI</span><h1>Profil merek</h1><p>Panduan suara merek setiap perusahaan. Audiens dan gaya bahasa di sini otomatis mengisi form brief Studio AI.</p>
</div>

<nav class="brand-tabs" aria-label="Pilih perusahaan">
    <?php foreach ($editorialCompanies as $company): $profile = $brandProfiles[(int) $company['id']] ?? null; $isCurrent = $brandCompany !== null && (int) $company['id'] === (int) $brandCompany['id']; ?>
        <a class="brand-tab<?= $isCurrent ? ' is-active' : '' ?>" href="<?= escape($app->url('admin') . '&section=brands&company=' . (int) $company['id']) ?>"<?= $isCurrent ? ' aria-current="true"' : '' ?>>
            <span class="brand-tab-mark"><?= $profile !== null && $profile['primary_color'] !== '' ? $swatch($profile['primary_color']) : escape(mb_strtoupper(mb_substr($company['name'], 0, 1))) ?></span>
            <span><strong><?= escape($company['name']) ?></strong><small><?= $filled($profile) ?>/<?= $totalFields ?> terisi<?= $company['status'] !== 'active' ? ' · nonaktif' : '' ?></small></span>
        </a>
    <?php endforeach ?>
</nav>

<?php if ($brandCompany === null): ?>
    <div class="dashboard-panel dashboard-empty"><?= icon('palette') ?><h3>Belum ada perusahaan</h3><p>Tambahkan perusahaan terlebih dahulu.</p></div>
<?php else: ?>
<div class="brand-layout">
    <form class="dashboard-panel brand-form content-create-form" method="post" action="<?= escape($app->url('admin') . '&section=brands&company=' . (int) $brandCompany['id']) ?>">
        <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="save_brand">
        <input type="hidden" name="company_id" value="<?= (int) $brandCompany['id'] ?>"><input type="hidden" name="version" value="<?= (int) ($brandProfile['version'] ?? 0) ?>">
        <div class="panel-heading"><div><h2><?= escape($brandCompany['name']) ?></h2><p><?= $brandProfile === null ? 'Profil belum dibuat.' : 'Terakhir diperbarui ' . escape(dashboardTime((int) $brandProfile['updated_at'], $brandCompany['timezone'])) . ($brandProfile['updated_by_name'] !== null ? ' oleh ' . escape($brandProfile['updated_by_name']) : '') ?></p></div></div>
        <div class="content-form-grid brand-grid">
            <?php foreach (BrandProfiles::FIELDS as $field => [$label, $max]): $long = $max >= 1000; ?>
                <div class="<?= $long ? 'campaign-wide' : '' ?>"><label for="brand-<?= $field ?>"><?= escape($label) ?></label>
                    <?php if ($long || $field === 'voice' || $field === 'audience'): ?><textarea id="brand-<?= $field ?>" name="<?= $field ?>" rows="<?= $long ? 4 : 2 ?>" maxlength="<?= $max ?>" placeholder="<?= escape($placeholders[$field]) ?>"><?= escape($brandForm[$field]) ?></textarea>
                    <?php else: ?><input id="brand-<?= $field ?>" name="<?= $field ?>" maxlength="<?= $max ?>" value="<?= escape($brandForm[$field]) ?>" placeholder="<?= escape($placeholders[$field]) ?>"><?php endif ?>
                </div>
            <?php endforeach ?>
            <div><label for="brand-website">Website</label><input id="brand-website" type="url" name="website" maxlength="500" value="<?= escape($brandForm['website']) ?>" placeholder="https://"></div>
            <div class="brand-colors">
                <div><label for="brand-primary">Warna utama</label><div class="color-field"><input id="brand-primary" type="color" value="<?= escape($brandForm['primary_color'] ?: '#6d4dff') ?>" data-color-for="brand-primary-text"><input id="brand-primary-text" name="primary_color" maxlength="7" value="<?= escape($brandForm['primary_color']) ?>" placeholder="#RRGGBB" data-color-text="brand-primary"></div></div>
                <div><label for="brand-secondary">Warna pendamping</label><div class="color-field"><input id="brand-secondary" type="color" value="<?= escape($brandForm['secondary_color'] ?: '#00b894') ?>" data-color-for="brand-secondary-text"><input id="brand-secondary-text" name="secondary_color" maxlength="7" value="<?= escape($brandForm['secondary_color']) ?>" placeholder="#RRGGBB" data-color-text="brand-secondary"></div></div>
            </div>
        </div>
        <div class="form-actions"><button class="calendar-primary" type="submit">Simpan profil merek</button></div>
    </form>
    <aside class="dashboard-panel brand-preview" aria-label="Ringkasan profil">
        <div class="brand-preview-head">
            <div class="brand-preview-colors"><?= $swatch($brandProfile['primary_color'] ?? '') ?><?= $swatch($brandProfile['secondary_color'] ?? '') ?></div>
            <h3><?= escape($brandCompany['name']) ?></h3>
            <p><?= escape(($brandProfile['tagline'] ?? '') !== '' ? $brandProfile['tagline'] : 'Tagline belum diisi') ?></p>
        </div>
        <dl class="campaign-description">
            <dt>Gaya bahasa</dt><dd><?= escape(($brandProfile['voice'] ?? '') ?: '—') ?></dd>
            <dt>Audiens</dt><dd><?= escape(($brandProfile['audience'] ?? '') ?: '—') ?></dd>
            <dt>Hashtag</dt><dd><?= escape(($brandProfile['hashtags'] ?? '') ?: '—') ?></dd>
            <?php if (($brandProfile['website'] ?? '') !== ''): ?><dt>Website</dt><dd><a class="campaign-detail-link" href="<?= escape($brandProfile['website']) ?>" target="_blank" rel="noopener noreferrer"><?= escape($brandProfile['website']) ?></a></dd><?php endif ?>
        </dl>
        <div class="brand-meter"><span>Kelengkapan profil</span><strong><?= (int) round($filled($brandProfile) / $totalFields * 100) ?>%</strong>
            <span class="progress" role="img" aria-label="Kelengkapan profil"><span class="meter-w-<?= (int) (round($filled($brandProfile) / $totalFields * 20) * 5) ?>"></span></span></div>
        <a class="calendar-secondary" href="<?= escape($app->url('admin') . '&section=ai&company=' . (int) $brandCompany['id'] . '#ai-create') ?>"><?= icon('spark') ?> Buat brief AI dengan profil ini</a>
    </aside>
</div>
<?php endif ?>
