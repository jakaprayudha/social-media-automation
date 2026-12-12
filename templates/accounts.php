<?php
declare(strict_types=1);
$accountBase = $app->url('admin') . '&' . http_build_query(['section' => 'accounts', 'company' => $selectedCompany['id'] ?? 'all']);
$byStatus = array_fill_keys(array_keys(ChannelAccounts::STATUSES), 0);
foreach ($accountItems as $account) {
    $byStatus[$account['connection_status']]++;
}
$statusTone = ['connected' => 'chip-on', 'needs_authorization' => 'chip-off', 'disconnected' => '', 'error' => 'chip-bad'];
$grouped = [];
foreach ($accountItems as $account) {
    $grouped[$account['company_name']][] = $account;
}
?>
<div class="page-heading page-heading-actions">
    <div><span>PUBLIKASI</span><h1>Akun kanal</h1><p>Daftar akun Instagram, TikTok, dan Facebook Page milik setiap perusahaan, untuk dipilih saat menjadwalkan konten.</p></div>
    <a class="calendar-primary heading-action" href="<?= escape($accountBase . '#account-form') ?>" data-open-details="account-form"><?= icon('link') ?> Tambah akun</a>
</div>

<section class="ops-stats" aria-label="Ringkasan akun">
    <?php foreach (ChannelAccounts::STATUSES as $value => $label): ?><div class="ops-stat"><strong><?= $byStatus[$value] ?></strong><span><?= escape($label) ?></span></div><?php endforeach ?>
</section>
<p class="soft-note ops-honest"><?= icon('lock') ?> Integrasi login resmi (OAuth) belum tersedia, jadi Postora tidak menyimpan kata sandi atau token akun. Jangan pernah memasukkan kata sandi media sosial di sini.</p>

<details class="content-create dashboard-panel" id="account-form" <?= $accountFormOpen ? 'open' : '' ?>>
    <summary><?= $accountEdit !== null ? 'Edit akun: ' . escape($accountEdit['display_name']) : '+ Tambah akun kanal' ?></summary>
    <form class="content-create-form" method="post" action="<?= escape($accountBase) ?>">
        <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="save_account">
        <input type="hidden" name="account_ref" value="<?= $accountEdit !== null ? (int) $accountEdit['id'] : '' ?>">
        <div class="content-form-grid">
            <?php if ($accountEdit !== null): ?>
                <div><strong>Perusahaan / platform</strong><p><?= escape($accountEdit['company_name'] . ' · ' . (Dashboard::PLATFORMS[$accountEdit['platform']] ?? $accountEdit['platform'])) ?> (tidak dapat diganti)</p>
                    <input type="hidden" name="company_id" value="<?= (int) $accountEdit['company_id'] ?>"><input type="hidden" name="platform" value="<?= escape($accountEdit['platform']) ?>"></div>
            <?php else: ?>
                <div><label for="account-company">Perusahaan</label><select id="account-company" name="company_id" required><option value="">Pilih perusahaan aktif</option>
                    <?php foreach ($editorialCompanies as $company): if ($company['status'] !== 'active') { continue; } ?><option value="<?= (int) $company['id'] ?>" <?= (string) $company['id'] === $accountForm['company_id'] ? 'selected' : '' ?>><?= escape($company['name']) ?></option><?php endforeach ?>
                </select></div>
                <div><label for="account-platform">Platform</label><select id="account-platform" name="platform"><?php foreach (Dashboard::PLATFORMS as $value => $label): ?><option value="<?= escape($value) ?>" <?= $accountForm['platform'] === $value ? 'selected' : '' ?>><?= escape($label) ?></option><?php endforeach ?></select></div>
            <?php endif ?>
            <div><label for="account-handle">Username / ID akun</label><input id="account-handle" name="account_id" maxlength="100" value="<?= escape($accountForm['account_id']) ?>" placeholder="@namaakun" required></div>
            <div><label for="account-name">Nama tampilan</label><input id="account-name" name="display_name" maxlength="120" value="<?= escape($accountForm['display_name']) ?>" placeholder="Contoh: Signal Prima Official" required></div>
            <div><label for="account-status">Status</label><select id="account-status" name="connection_status"><?php foreach (ChannelAccounts::STATUSES as $value => $label): ?><option value="<?= escape($value) ?>" <?= $accountForm['connection_status'] === $value ? 'selected' : '' ?>><?= escape($label) ?></option><?php endforeach ?></select><small>Dicatat manual oleh admin, bukan hasil pengecekan otomatis.</small></div>
        </div>
        <div class="form-actions"><button class="calendar-primary" type="submit">Simpan akun</button><?php if ($accountEdit !== null): ?><a class="calendar-secondary" href="<?= escape($accountBase) ?>">Batal edit</a><?php endif ?></div>
    </form>
</details>

<form class="calendar-filters company-filter" method="get" action="<?= escape($app->basePath() . '/index.php') ?>">
    <input type="hidden" name="page" value="admin"><input type="hidden" name="section" value="accounts">
    <div class="calendar-filter-field"><label for="account-company-filter">Perusahaan</label><select id="account-company-filter" name="company"><option value="all">Semua perusahaan</option><?php foreach ($editorialCompanies as $company): ?><option value="<?= (int) $company['id'] ?>" <?= $selectedCompany !== null && (int) $company['id'] === (int) $selectedCompany['id'] ? 'selected' : '' ?>><?= escape($company['name']) ?></option><?php endforeach ?></select></div>
    <div class="filter-buttons"><button type="submit">Terapkan</button></div>
</form>

<?php if ($accountItems === []): ?>
    <section class="campaign-list"><div class="dashboard-panel dashboard-empty"><?= icon('link') ?><h3>Belum ada akun kanal</h3><p>Tambahkan akun agar bisa dipilih saat menjadwalkan konten.</p></div></section>
<?php else: foreach ($grouped as $companyName => $accounts): ?>
    <section class="campaign-list" aria-label="<?= escape('Akun ' . $companyName) ?>">
        <div class="section-title-row"><div><h2><?= escape($companyName) ?></h2></div><span class="count-chip"><?= count($accounts) ?> akun</span></div>
        <div class="campaign-cards">
            <?php foreach ($accounts as $account): ?>
                <article class="campaign-card account-card">
                    <div class="campaign-card-top"><span class="platform-tag platform-<?= escape($account['platform']) ?>"><?= escape(Dashboard::PLATFORMS[$account['platform']] ?? $account['platform']) ?></span><span class="count-chip <?= $statusTone[$account['connection_status']] ?? '' ?>"><?= escape(ChannelAccounts::STATUSES[$account['connection_status']] ?? $account['connection_status']) ?></span></div>
                    <h3><?= escape($account['display_name']) ?></h3>
                    <p class="campaign-company"><?= escape($account['account_id']) ?></p>
                    <div class="campaign-card-foot"><span><b><?= (int) $account['scheduled_count'] ?></b> terjadwal · <b><?= (int) $account['published_count'] ?></b> terbit</span>
                        <a class="campaign-detail-link" href="<?= escape($accountBase . '&edit=' . (int) $account['id'] . '#account-form') ?>"><?= icon('edit') ?> Edit</a></div>
                    <?php if ((int) $account['scheduled_count'] === 0 && (int) $account['published_count'] === 0): ?>
                        <form method="post" action="<?= escape($accountBase) ?>" class="account-delete">
                            <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="delete_account"><input type="hidden" name="account_ref" value="<?= (int) $account['id'] ?>">
                            <button class="text-button" type="submit">Hapus akun</button>
                        </form>
                    <?php endif ?>
                    <small class="campaign-owner">Diperbarui <?= escape(dashboardTime((int) $account['updated_at'], 'Asia/Jakarta')) ?></small>
                </article>
            <?php endforeach ?>
        </div>
    </section>
<?php endforeach; endif ?>
