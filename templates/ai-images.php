<?php
declare(strict_types=1);
?>
<div class="ai-gallery-head"><h3>Riwayat &amp; preview gambar</h3><a class="campaign-detail-link" href="<?= escape($app->url('admin') . '&section=media') ?>">Semua aset media <?= icon('arrow') ?></a></div>
<?php if ($aiImages === []): ?><p class="muted-text">Belum ada gambar. Buka Generate gambar pada salah satu platform di atas.</p><?php endif ?>
<div class="media-grid">
<?php foreach ($aiImages as $image): $imageUrl = $detailAction . '&image=' . (int) $image['id']; ?>
    <article class="media-card" id="ai-image-<?= (int) $image['id'] ?>">
        <?php if ($image['status'] === 'generated'): ?>
            <a class="media-thumb ratio-<?= escape(str_replace(':', '-', $image['aspect_ratio'])) ?>" href="<?= escape($imageUrl) ?>" target="_blank" rel="noopener"><img class="ai-image-preview" src="<?= escape($imageUrl) ?>" alt="<?= escape('Gambar AI: ' . $detail['title']) ?>" loading="lazy"></a>
        <?php else: ?>
            <div class="media-thumb media-thumb-empty ratio-<?= escape(str_replace(':', '-', $image['aspect_ratio'])) ?>"><?= icon('image') ?></div>
        <?php endif ?>
        <div class="media-body">
            <div class="platform-tags"><span class="platform-tag platform-<?= escape($image['platform']) ?>"><?= escape(AiStudio::PLATFORMS[$image['platform']] ?? $image['platform']) ?></span><span class="platform-tag"><?= escape($image['aspect_ratio']) ?></span><span class="platform-tag"><?= escape(AiImages::STYLES[$image['style']] ?? $image['style']) ?></span></div>
            <p class="media-prompt" title="<?= escape($image['prompt']) ?>"><?= escape($image['prompt']) ?></p>
            <?php if ($image['status'] === 'generated'): ?>
                <small><?= (int) $image['width'] ?> × <?= (int) $image['height'] ?> · <?= escape($image['model']) ?> · perlu pemeriksaan</small>
                <div class="media-actions">
                    <a class="calendar-secondary" href="<?= escape($imageUrl . '&image_download=1') ?>" data-no-swap><?= icon('download') ?> Unduh</a>
                    <?php if ($image['content_id'] !== null): ?><span class="count-chip chip-on"><?= icon('check') ?> Aset konten</span><?php endif ?>
                </div>
                <?php if ($image['content_id'] === null && $detail['content_id'] !== null): ?>
                    <form class="ai-action-form" method="post" action="<?= escape($detailAction) ?>">
                        <input type="hidden" name="csrf" value="<?= escape($csrf) ?>"><input type="hidden" name="action" value="attach_image"><input type="hidden" name="draft_id" value="<?= (int) $detail['id'] ?>"><input type="hidden" name="image_id" value="<?= (int) $image['id'] ?>">
                        <label><input type="checkbox" name="confirm_image" value="1" required> Visual, hak penggunaan, dan disclosure sudah saya periksa.</label>
                        <button class="calendar-primary" type="submit">Simpan sebagai aset konten</button>
                    </form>
                <?php elseif ($image['content_id'] === null): ?><small class="muted-text">Simpan hasil teks ke Ide &amp; Draft dulu untuk mengaitkan gambar.</small><?php endif ?>
            <?php elseif ($image['status'] === 'failed'): ?><p class="error-notice" role="alert"><?= escape($image['last_error'] === 'storage' ? 'Penyimpanan gambar gagal. Hubungi administrator.' : (AiStudio::ERRORS[$image['last_error']] ?? 'Pembuatan gambar gagal.')) ?></p>
            <?php else: ?><p class="soft-note"><span class="spinner" aria-hidden="true"></span> Sedang diproses. Muat ulang setelah selesai.</p><?php endif ?>
        </div>
    </article>
<?php endforeach ?>
</div>
