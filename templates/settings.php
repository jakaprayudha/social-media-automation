<?php
declare(strict_types=1);
$s = $systemStatus;
$size = static function (int $bytes): string {
    foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
        if ($bytes < 1024 || $unit === 'GB') {
            return ($unit === 'B' ? $bytes : number_format($bytes, 1, ',', '.')) . ' ' . $unit;
        }
        $bytes /= 1024;
    }
    return '';
};
$check = static fn (bool $ok, string $yes, string $no): string => '<span class="count-chip ' . ($ok ? 'chip-on' : 'chip-off') . '">' . icon($ok ? 'check' : 'clock') . ' ' . escape($ok ? $yes : $no) . '</span>';
?>
<div class="page-heading">
    <span>LAPORAN &amp; SISTEM</span><h1>Pengaturan</h1><p>Akun Anda dan kondisi sistem. Kunci API dan kredensial email diatur di konfigurasi server atau environment variable, tidak lewat halaman ini.</p>
</div>

<div class="settings-grid">
    <section class="dashboard-panel" aria-labelledby="settings-account-title">
        <div class="panel-heading"><div><h2 id="settings-account-title">Akun saya</h2><p><?= escape($user['name']) ?> · <?= escape($user['email']) ?></p></div><span class="count-chip">Admin sistem</span></div>
        <form class="content-create-form settings-form" method="post" action="<?= escape($app->url('admin') . '&section=settings') ?>">
            <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="change_password">
            <h3>Ganti kata sandi</h3>
            <div class="content-form-grid">
                <div class="campaign-wide"><label for="current-password">Kata sandi saat ini</label><input id="current-password" type="password" name="current_password" autocomplete="current-password" required></div>
                <div><label for="new-password">Kata sandi baru</label><input id="new-password" type="password" name="new_password" autocomplete="new-password" minlength="4" maxlength="72" required></div>
                <div><label for="confirm-password">Ulangi kata sandi baru</label><input id="confirm-password" type="password" name="confirm_password" autocomplete="new-password" minlength="4" maxlength="72" required></div>
            </div>
            <p class="muted-text">Setelah diganti, sesi di perangkat lain otomatis keluar. Sesi ini tetap masuk.</p>
            <div class="form-actions"><button class="calendar-primary" type="submit">Simpan kata sandi baru</button></div>
        </form>
        <dl class="settings-facts">
            <div><dt>Keluar otomatis bila tidak aktif</dt><dd><?= $s['session_idle_minutes'] ?> menit</dd></div>
            <div><dt>Batas maksimal satu sesi</dt><dd><?= escape((string) $s['session_lifetime_hours']) ?> jam</dd></div>
        </dl>
    </section>

    <section class="dashboard-panel" aria-labelledby="settings-integrations-title">
        <div class="panel-heading"><div><h2 id="settings-integrations-title">Integrasi</h2><p>Status dibaca dari konfigurasi server.</p></div></div>
        <ul class="settings-list">
            <li><span class="ai-engine-icon"><?= icon('mail') ?></span><div><strong>Email (reset & undangan)</strong><small>Transport: <?= escape($s['mail_transport']) ?> · <?= $s['mail_pending'] ?> antre · <?= $s['mail_failed'] ?> gagal</small></div><?= $check($s['mail_configured'], 'Siap', 'Belum diatur') ?></li>
            <li><span class="ai-engine-icon"><?= icon('spark') ?></span><div><strong>Gemini teks</strong><small>Model: <?= escape($s['ai_model']) ?> · <?= $s['ai_queue'] ?> brief dalam antrean</small></div><?= $check($s['ai_configured'], 'Siap', 'Belum diatur') ?></li>
            <li><span class="ai-engine-icon"><?= icon('image') ?></span><div><strong>Gemini gambar</strong><small>Model: <?= escape($s['image_model']) ?></small></div><?= $check($s['image_configured'], 'Siap', 'Belum diatur') ?></li>
            <li><span class="ai-engine-icon"><?= icon('calendar') ?></span><div><strong>Ide otomatis hari peringatan</strong><small>Diatur dari menu <a class="campaign-detail-link" href="<?= escape($app->url('admin') . '&section=calendar#observance-automation') ?>">Kalender konten</a></small></div><?= $check($s['automation'], 'Aktif', 'Dijeda') ?></li>
            <li><span class="ai-engine-icon"><?= icon('send') ?></span><div><strong>API Instagram / TikTok / Facebook</strong><small>Publikasi dan metrik otomatis memerlukan integrasi resmi platform.</small></div><?= $check(false, '', 'Belum tersedia') ?></li>
        </ul>
        <p class="soft-note"><?= icon('lock') ?> Untuk Railway: atur <code>GEMINI_API_KEY</code>, <code>GEMINI_MODEL</code>, dan variabel SMTP pada tab Variables, lalu deploy ulang. Jangan kirim kunci lewat chat atau form.</p>
    </section>

    <section class="dashboard-panel settings-wide" aria-labelledby="settings-system-title">
        <div class="panel-heading"><div><h2 id="settings-system-title">Informasi sistem</h2><p>Berguna saat menghubungi administrator server.</p></div></div>
        <dl class="settings-facts settings-facts-grid">
            <div><dt>Lingkungan</dt><dd><?= escape($s['environment'] === 'production' ? 'Produksi' : ucfirst($s['environment'])) ?></dd></div>
            <div><dt>Alamat aplikasi</dt><dd><?= escape($s['base_url']) ?></dd></div>
            <div><dt>Versi database</dt><dd><?= escape(preg_replace('/\.sql\z/', '', $s['migration']) ?? '') ?></dd></div>
            <div><dt>Ukuran database</dt><dd><?= escape($size($s['db_size'])) ?></dd></div>
            <div><dt>PHP / SQLite</dt><dd><?= escape($s['php'] . ' / ' . $s['sqlite']) ?></dd></div>
            <div><dt>Admin aktif</dt><dd><?= $s['counts']['users'] ?></dd></div>
            <div><dt>Perusahaan aktif</dt><dd><?= $s['counts']['companies'] ?></dd></div>
            <div><dt>Total konten</dt><dd><?= $s['counts']['content'] ?></dd></div>
        </dl>
    </section>
</div>
