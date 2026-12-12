<?php
declare(strict_types=1);
$auditLink = static fn (array $overrides = []): string => $app->url('admin') . '&' . http_build_query(array_merge([
    'section' => 'audit', 'group' => $auditGroup, 'actor' => $auditActor ?? '', 'from' => $auditFrom, 'to' => $auditTo,
], $overrides));
$groupNames = array_unique(AuditLog::GROUPS);
$stats = $auditData['stats'];
$lastDay = null;
?>
<div class="page-heading">
    <span>LAPORAN &amp; SISTEM</span><h1>Audit log</h1><p>Catatan aktivitas penting: login, perubahan konten, persetujuan, publikasi, dan pengaturan. Catatan tidak dapat diubah atau dihapus dari aplikasi.</p>
</div>

<section class="ops-stats" aria-label="Aktivitas hari ini">
    <div class="ops-stat"><strong><?= (int) $stats['today'] ?></strong><span>Aktivitas hari ini</span></div>
    <div class="ops-stat"><strong><?= (int) $stats['actors'] ?></strong><span>Pengguna aktif hari ini</span></div>
    <div class="ops-stat<?= (int) $stats['failed_logins'] > 0 ? ' is-alert' : '' ?>"><strong><?= (int) $stats['failed_logins'] ?></strong><span>Login gagal hari ini</span></div>
</section>

<form class="calendar-filters company-filter" method="get" action="<?= escape($app->basePath() . '/index.php') ?>">
    <input type="hidden" name="page" value="admin"><input type="hidden" name="section" value="audit">
    <div class="calendar-filter-field"><label for="audit-group">Kategori</label><select id="audit-group" name="group"><option value="all">Semua kategori</option>
        <?php foreach ($groupNames as $key => $label): ?><option value="<?= escape($key) ?>" <?= $auditGroup !== 'all' && AuditLog::GROUPS[$auditGroup] === $label ? 'selected' : '' ?>><?= escape($label) ?></option><?php endforeach ?>
    </select></div>
    <div class="calendar-filter-field"><label for="audit-actor">Pengguna</label><select id="audit-actor" name="actor"><option value="">Semua pengguna</option>
        <?php foreach ($auditUsers as $person): ?><option value="<?= (int) $person['id'] ?>" <?= $auditActor === (int) $person['id'] ? 'selected' : '' ?>><?= escape($person['name']) ?></option><?php endforeach ?>
    </select></div>
    <div class="calendar-filter-field"><label for="audit-from">Dari</label><input id="audit-from" type="date" name="from" value="<?= escape($auditFrom) ?>"></div>
    <div class="calendar-filter-field"><label for="audit-to">Sampai</label><input id="audit-to" type="date" name="to" value="<?= escape($auditTo) ?>"></div>
    <div class="filter-buttons"><button type="submit">Terapkan</button><a class="campaign-detail-link" href="<?= escape($app->url('admin') . '&section=audit') ?>">Reset filter</a></div>
</form>

<section class="dashboard-panel library-panel" aria-labelledby="audit-title">
    <div class="panel-heading"><div><h2 id="audit-title">Aktivitas</h2><p>Terbaru lebih dulu, waktu dalam WIB. Alamat IP, kata sandi, dan isi email tidak dicatat.</p></div><span class="count-chip"><?= number_format($auditData['total'], 0, ',', '.') ?> catatan</span></div>
    <?php if ($auditData['items'] === []): ?>
        <div class="dashboard-empty"><?= icon('list') ?><h3>Tidak ada catatan sesuai filter</h3><p>Ubah kategori, pengguna, atau rentang tanggal.</p></div>
    <?php else: ?>
        <ol class="audit-list">
            <?php foreach ($auditData['items'] as $event):
                $time = (new DateTimeImmutable('@' . $event['created_at']))->setTimezone(new DateTimeZone('Asia/Jakarta'));
                $day = $time->format('d/m/Y');
                if ($day !== $lastDay): $lastDay = $day; ?><li class="audit-day"><?= escape($day) ?></li><?php endif ?>
                <li class="audit-item<?= in_array($event['action'], AuditLog::SENSITIVE, true) ? ' is-sensitive' : '' ?>">
                    <time datetime="<?= escape($time->format(DATE_ATOM)) ?>"><?= escape($time->format('H:i:s')) ?></time>
                    <span class="audit-group"><?= escape(AuditLog::group($event['action'])) ?></span>
                    <span class="audit-label"><strong><?= escape(AuditLog::label($event['action'])) ?></strong><code><?= escape($event['action']) ?></code></span>
                    <span class="audit-actor"><?php if ($event['actor_name'] !== null): ?><a href="<?= escape($auditLink(['actor' => (int) $event['actor_id'], 'p' => 1])) ?>"><?= escape($event['actor_name']) ?></a><?php else: ?><span class="muted-text">Sistem / tamu</span><?php endif ?></span>
                </li>
            <?php endforeach ?>
        </ol>
    <?php endif ?>
    <?php if ($auditData['pages'] > 1): ?>
        <nav class="content-pagination" aria-label="Halaman audit log">
            <?php if ($auditData['page'] > 1): ?><a class="calendar-secondary" href="<?= escape($auditLink(['p' => $auditData['page'] - 1])) ?>"><?= icon('back') ?> Lebih baru</a><?php endif ?>
            <span>Halaman <?= $auditData['page'] ?> dari <?= $auditData['pages'] ?></span>
            <?php if ($auditData['page'] < $auditData['pages']): ?><a class="calendar-secondary" href="<?= escape($auditLink(['p' => $auditData['page'] + 1])) ?>">Lebih lama <?= icon('arrow') ?></a><?php endif ?>
        </nav>
    <?php endif ?>
</section>
