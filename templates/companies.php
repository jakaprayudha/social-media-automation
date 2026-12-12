<?php
declare(strict_types=1);
$companyBase = $app->url('admin') . '&section=companies';
$activeCompanies = count(array_filter($companyItems, static fn (array $c): bool => $c['status'] === 'active'));
?>
<div class="page-heading page-heading-actions">
    <div><span>ORGANISASI</span><h1>Perusahaan</h1><p>Ruang kerja setiap perusahaan: nama, zona waktu, dan status. Zona waktu dipakai untuk kalender, jadwal, dan laporan.</p></div>
    <a class="calendar-primary heading-action" href="<?= escape($companyBase . '#company-form') ?>" data-open-details="company-form"><?= icon('building') ?> Perusahaan baru</a>
</div>

<section class="ops-stats" aria-label="Ringkasan perusahaan">
    <div class="ops-stat"><strong><?= $activeCompanies ?></strong><span>Perusahaan aktif</span></div>
    <div class="ops-stat"><strong><?= count($companyItems) - $activeCompanies ?></strong><span>Nonaktif</span></div>
    <div class="ops-stat"><strong><?= array_sum(array_column($companyItems, 'content_count')) ?></strong><span>Total konten</span></div>
    <div class="ops-stat"><strong><?= array_sum(array_column($companyItems, 'account_count')) ?></strong><span>Akun kanal</span></div>
</section>

<details class="content-create dashboard-panel" id="company-form" <?= $companyFormOpen ? 'open' : '' ?>>
    <summary><?= $companyEdit !== null ? 'Edit perusahaan: ' . escape($companyEdit['name']) : '+ Tambah perusahaan' ?></summary>
    <form class="content-create-form" method="post" action="<?= escape($companyBase) ?>">
        <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="save_company">
        <input type="hidden" name="company_ref" value="<?= $companyEdit !== null ? (int) $companyEdit['id'] : '' ?>">
        <?php if ($companyEdit !== null): ?><p>Mengubah zona waktu menggeser tampilan jam pada kalender dan jadwal yang sudah ada, bukan waktu absolutnya.</p><?php endif ?>
        <div class="content-form-grid">
            <div><label for="company-name">Nama perusahaan</label><input id="company-name" name="name" maxlength="120" value="<?= escape($companyForm['name']) ?>" required></div>
            <div><label for="company-timezone">Zona waktu</label><select id="company-timezone" name="timezone"><?php foreach (CompanyDirectory::TIMEZONES as $value => $label): ?><option value="<?= escape($value) ?>" <?= $companyForm['timezone'] === $value ? 'selected' : '' ?>><?= escape($label) ?></option><?php endforeach ?></select></div>
        </div>
        <div class="form-actions"><button class="calendar-primary" type="submit">Simpan perusahaan</button><?php if ($companyEdit !== null): ?><a class="calendar-secondary" href="<?= escape($companyBase) ?>">Batal edit</a><?php endif ?></div>
    </form>
</details>

<section class="campaign-list" aria-labelledby="company-list-title">
    <div class="section-title-row"><div><h2 id="company-list-title">Daftar perusahaan</h2><p>Perusahaan nonaktif tetap menyimpan seluruh data, tetapi tidak menerima konten, brief AI, atau jadwal baru.</p></div><span class="count-chip"><?= count($companyItems) ?> perusahaan</span></div>
    <div class="campaign-cards">
        <?php foreach ($companyItems as $company): $isActive = $company['status'] === 'active'; ?>
            <article class="campaign-card company-card<?= $isActive ? '' : ' campaign-card-archived' ?>">
                <div class="campaign-card-top"><span class="count-chip <?= $isActive ? 'chip-on' : '' ?>"><?= $isActive ? 'Aktif' : 'Nonaktif' ?></span><span class="campaign-when"><?= escape($company['timezone']) ?></span></div>
                <h3><?= escape($company['name']) ?></h3>
                <p class="campaign-company">/<?= escape($company['slug']) ?> · <?= (int) $company['has_brand'] ? 'Profil merek terisi' : 'Profil merek belum diisi' ?></p>
                <div class="company-kpis">
                    <div><strong><?= (int) $company['content_count'] ?></strong><span>Konten</span></div>
                    <div><strong><?= (int) $company['published_count'] ?></strong><span>Terbit</span></div>
                    <div><strong><?= (int) $company['campaign_count'] ?></strong><span>Kampanye</span></div>
                    <div><strong><?= (int) $company['account_count'] ?></strong><span>Akun</span></div>
                </div>
                <div class="template-actions">
                    <a class="calendar-secondary" href="<?= escape($companyBase . '&edit=' . (int) $company['id'] . '#company-form') ?>"><?= icon('edit') ?> Edit</a>
                    <a class="calendar-secondary" href="<?= escape($app->url('admin') . '&section=brands&company=' . (int) $company['id']) ?>"><?= icon('palette') ?> Profil merek</a>
                    <form method="post" action="<?= escape($companyBase) ?>">
                        <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="company_ref" value="<?= (int) $company['id'] ?>">
                        <?php if ($isActive): ?><input type="hidden" name="action" value="deactivate_company"><button class="text-button" type="submit">Nonaktifkan</button>
                        <?php else: ?><input type="hidden" name="action" value="activate_company"><button class="calendar-primary" type="submit">Aktifkan</button><?php endif ?>
                    </form>
                </div>
                <small class="campaign-owner">Dibuat <?= escape(dashboardTime((int) $company['created_at'], $company['timezone'])) ?></small>
            </article>
        <?php endforeach ?>
    </div>
</section>
