<?php
declare(strict_types=1);
$usersBase = $app->url('admin') . '&section=users';
$activeUsers = count(array_filter($userItems, static fn (array $u): bool => (int) $u['is_active'] === 1));
?>
<div class="page-heading page-heading-actions">
    <div><span>ORGANISASI</span><h1>Pengguna &amp; hak akses</h1><p>Kelola siapa saja yang bisa masuk ke Postora. Admin baru membuat kata sandinya sendiri lewat tautan email.</p></div>
    <a class="calendar-primary heading-action" href="<?= escape($usersBase . '#user-form') ?>" data-open-details="user-form"><?= icon('users') ?> Tambah admin</a>
</div>

<?php if ($userResetLink !== null): ?>
    <div class="alert-banner alert-dev"><?= icon('mail') ?><div><strong>Mode pengembangan:</strong> email tidak benar-benar dikirim. Gunakan tautan ini untuk mencoba alur atur kata sandi.</div><a class="calendar-secondary" href="<?= escape($userResetLink) ?>" target="_blank" rel="noopener">Buka tautan</a></div>
<?php endif ?>

<section class="ops-stats" aria-label="Ringkasan pengguna">
    <div class="ops-stat"><strong><?= $activeUsers ?></strong><span>Admin aktif</span></div>
    <div class="ops-stat"><strong><?= count($userItems) - $activeUsers ?></strong><span>Nonaktif</span></div>
    <div class="ops-stat"><strong><?= Mailer::configured($app) ? 'Siap' : 'Belum' ?></strong><span>Pengiriman email</span></div>
</section>

<div class="role-card dashboard-panel">
    <span class="ai-engine-icon"><?= icon('shield') ?></span>
    <div><h2>Peran: Admin sistem</h2><p>Semua pengguna saat ini memiliki akses penuh lintas perusahaan: konten, persetujuan, publikasi, pengaturan, dan pengguna. Peran terpisah per perusahaan (editor, reviewer, viewer) belum tersedia, jadi tambahkan hanya orang yang dipercaya.</p></div>
</div>

<details class="content-create dashboard-panel" id="user-form" <?= $userFormOpen ? 'open' : '' ?>>
    <summary>+ Tambah admin</summary>
    <form class="content-create-form" method="post" action="<?= escape($usersBase) ?>">
        <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="create_user">
        <p>Postora tidak membuat atau menampilkan kata sandi. Admin baru menerima tautan sekali pakai untuk membuat kata sandinya sendiri.</p>
        <div class="content-form-grid">
            <div><label for="user-name">Nama lengkap</label><input id="user-name" name="name" maxlength="120" value="<?= escape($userForm['name']) ?>" required autocomplete="off"></div>
            <div><label for="user-email">Email</label><input id="user-email" type="email" name="email" maxlength="254" value="<?= escape($userForm['email']) ?>" required autocomplete="off"></div>
        </div>
        <div class="form-actions"><button class="calendar-primary" type="submit">Tambah &amp; kirim undangan</button></div>
    </form>
</details>

<section class="dashboard-panel library-panel" aria-labelledby="user-list-title">
    <div class="panel-heading"><div><h2 id="user-list-title">Daftar pengguna</h2><p>Menonaktifkan pengguna langsung mengakhiri semua sesinya. Riwayat dan konten miliknya tetap tersimpan.</p></div><span class="count-chip"><?= count($userItems) ?> pengguna</span></div>
    <div class="table-scroll"><table class="content-table library-table"><caption class="visually-hidden">Pengguna Postora</caption>
        <thead><tr><th scope="col">Pengguna</th><th scope="col">Status</th><th scope="col">Login terakhir</th><th scope="col">Konten</th><th scope="col"><span class="visually-hidden">Aksi</span></th></tr></thead>
        <tbody>
        <?php foreach ($userItems as $person): $isSelf = (int) $person['id'] === (int) $user['id']; $active = (int) $person['is_active'] === 1; ?>
            <tr>
                <td><div class="user-cell"><span class="avatar"><?= escape(mb_strtoupper(mb_substr($person['name'], 0, 1))) ?></span><div><strong class="row-title"><?= escape($person['name']) ?><?= $isSelf ? ' (Anda)' : '' ?></strong><small><?= escape($person['email']) ?></small></div></div></td>
                <td><span class="count-chip <?= $active ? 'chip-on' : '' ?>"><?= $active ? 'Aktif' : 'Nonaktif' ?></span><small>Admin sistem</small></td>
                <td><?= $person['last_login'] === null ? '<span class="muted-text">Belum pernah</span>' : escape(dashboardTime((int) $person['last_login'], 'Asia/Jakarta')) ?></td>
                <td><?= (int) $person['content_count'] ?></td>
                <td>
                    <details class="row-menu"><summary>Kelola</summary>
                        <div class="row-menu-body">
                            <form method="post" action="<?= escape($usersBase) ?>" class="queue-inline">
                                <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="rename_user"><input type="hidden" name="user_ref" value="<?= (int) $person['id'] ?>">
                                <label class="visually-hidden" for="rename-<?= (int) $person['id'] ?>">Nama</label><input id="rename-<?= (int) $person['id'] ?>" name="name" maxlength="120" value="<?= escape($person['name']) ?>" required>
                                <button class="calendar-secondary" type="submit">Simpan nama</button>
                            </form>
                            <?php if ($active): ?>
                                <form method="post" action="<?= escape($usersBase) ?>"><input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="send_reset"><input type="hidden" name="user_ref" value="<?= (int) $person['id'] ?>"><button class="calendar-secondary" type="submit"><?= icon('mail') ?> Kirim tautan atur kata sandi</button></form>
                            <?php endif ?>
                            <?php if (!$isSelf): ?>
                                <form method="post" action="<?= escape($usersBase) ?>"><input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="user_ref" value="<?= (int) $person['id'] ?>">
                                    <?php if ($active): ?><input type="hidden" name="action" value="deactivate_user"><button class="text-button" type="submit">Nonaktifkan pengguna</button>
                                    <?php else: ?><input type="hidden" name="action" value="activate_user"><button class="calendar-primary" type="submit">Aktifkan kembali</button><?php endif ?>
                                </form>
                            <?php else: ?><p class="muted-text">Ganti kata sandi Anda di menu <a class="campaign-detail-link" href="<?= escape($app->url('admin') . '&section=settings') ?>">Pengaturan</a>.</p><?php endif ?>
                        </div>
                    </details>
                </td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table></div>
</section>
