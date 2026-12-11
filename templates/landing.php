<?php
declare(strict_types=1);

require_once __DIR__ . '/icons.php';

$assetBase = $app->basePath() . '/assets';
$version = static fn (string $file): int => (int) filemtime(dirname(__DIR__) . '/public/assets/' . $file);
$ctaUrl = $user !== null ? $app->url('admin') : $app->url('login');
$ctaLabel = $user !== null ? 'Buka dashboard' : 'Masuk ke workspace';
$features = [
    ['calendar', 'Kalender konten', 'Lihat semua rencana posting per bulan, lengkap dengan hari peringatan nasional dan internasional yang terisi otomatis sebagai ide.'],
    ['spark', 'Studio AI teks', 'Ubah brief singkat menjadi draft caption, naskah, dan arahan visual per platform. Semua hasil tetap bisa direvisi tim.'],
    ['image', 'Gambar AI', 'Buat variasi visual dari brief yang sama, pilih rasio dan gaya, lalu lampirkan hasil terbaik ke konten.'],
    ['flag', 'Kampanye terarah', 'Kelompokkan ide dan konten berdasarkan tujuan, tema, dan periode agar setiap posting punya arah.'],
    ['grid', 'Dashboard multi-merek', 'Pantau status konten setiap merek dalam satu layar: ide, review, terjadwal, sampai gagal.'],
    ['shield', 'Aman sejak awal', 'Akses khusus pengguna terdaftar, sesi berbatas waktu, CSRF di setiap form, dan audit untuk setiap perubahan.'],
];
$problems = [
    ['Akun dan aplikasi tercecer', 'Tim berpindah-pindah aplikasi, spreadsheet, dan chat untuk mengelola beberapa merek.', 'Semua merek, kalender, dan draft ada di satu ruang kerja dengan satu login.'],
    ['Naskah dan aset sulit dilacak', 'Brief, caption, dan gambar tersebar di banyak folder dan percakapan.', 'Setiap konten menyimpan brief, draft AI, gambar, kampanye, dan statusnya di satu tempat.'],
    ['Satu konten untuk semua platform', 'Caption yang sama dipakai di semua kanal padahal gaya tiap platform berbeda.', 'Studio AI menyusun variasi per platform: hook, caption, hashtag, skrip, hingga alt text.'],
    ['Momen penting terlewat', 'Hari besar baru teringat saat sudah mepet, sehingga konten dibuat terburu-buru.', 'Kalender mengisi ide hari peringatan nasional dan internasional secara otomatis setiap tahun.'],
];
$platforms = ['Instagram', 'TikTok', 'Facebook', 'YouTube', 'Blog', 'Konten umum'];
$aiOutputs = ['Judul', 'Hook pembuka', 'Caption / deskripsi', 'Artikel / naskah utama', 'Skrip / storyboard', 'Call to action', 'Hashtag', 'Alt text', 'Deskripsi SEO', 'Brief gambar', 'Brief video', 'Naskah audio'];
$aiMedia = [
    ['file', 'Teks / caption', 'Caption, artikel, dan deskripsi siap sunting.'],
    ['image', 'Gambar + caption', 'Brief visual dan gambar AI dalam beberapa rasio.'],
    ['send', 'Video + caption', 'Skrip dan storyboard untuk Reels, TikTok, atau YouTube.'],
    ['mail', 'Audio + caption', 'Naskah narasi untuk podcast atau voice over.'],
];
$ratios = [['1:1', 'Feed persegi', 'r-square'], ['4:5', 'Instagram portrait', 'r-portrait'], ['9:16', 'Story / Reels', 'r-story'], ['16:9', 'YouTube / blog', 'r-wide']];
$imageStyles = ['Fotografi realistis', 'Ilustrasi modern', 'Minimalis profesional'];
$lifecycle = [
    ['Ide', 's-idea'], ['Brief', 's-idea'], ['Draft AI', 's-draft'], ['Menunggu review', 's-review'], ['Perlu revisi', 's-review'],
    ['Disetujui', 's-ok'], ['Terjadwal', 's-ok'], ['Terbit', 's-done'],
];
$observances = [
    ['8 Mar', 'Hari Perempuan Internasional', 'intl'], ['2 Mei', 'Hari Pendidikan Nasional', 'id'],
    ['5 Jun', 'Hari Lingkungan Hidup Sedunia', 'intl'], ['15 Jul', 'Hari Keterampilan Pemuda Sedunia', 'intl'],
    ['17 Agu', 'Hari Kemerdekaan RI', 'id'], ['21 Sep', 'Hari Perdamaian Internasional', 'intl'],
    ['2 Okt', 'Hari Batik Nasional', 'id'], ['28 Okt', 'Hari Sumpah Pemuda', 'id'],
];
$audiences = [
    ['users', 'Tim marketing in-house', 'Kelola beberapa merek atau lini bisnis perusahaan tanpa bertukar akun.'],
    ['building', 'Grup usaha multi-merek', 'Pisahkan konten, zona waktu, dan status setiap merek, namun tetap terpantau dari satu dashboard.'],
    ['palette', 'Agensi dan tim kreatif', 'Susun kampanye per klien, buat draft lebih cepat, dan simpan riwayat setiap perubahan.'],
];
$roadmap = [
    'now' => ['Login aman dan pemulihan kata sandi', 'Dashboard status konten multi-merek', 'Kalender konten dan ide hari peringatan otomatis', 'Kampanye dengan tujuan, tema, dan periode', 'Ide & draft konten dengan pencarian dan filter', 'Studio AI teks dan gambar (Google Gemini)'],
    'next' => ['Alur review dan persetujuan berjenjang', 'Penjadwalan dan publikasi lewat API resmi Instagram, Facebook, dan TikTok', 'Riwayat publikasi dan penanganan posting gagal', 'Peran pengguna per merek', 'Laporan dan metrik engagement'],
];
$faqs = [
    ['Apakah Postora memposting otomatis ke media sosial?', 'Belum. Saat ini Postora berfokus pada perencanaan, pembuatan draft, dan pengelolaan konten. Publikasi terjadwal melalui API resmi tiap platform ada di peta jalan, dan tidak ada konten yang diterbitkan tanpa kontrol tim.'],
    ['AI apa yang digunakan, dan apakah ada biaya?', 'Studio AI memakai Google Gemini dengan API key milik organisasi Anda. Sebelum data dikirim, admin harus menyetujui pengiriman brief ke penyedia AI. Biaya mengikuti pemakaian di akun Google Anda.'],
    ['Apakah hasil AI langsung dipakai?', 'Tidak. Setiap hasil AI berstatus draft yang perlu direview. Anda bisa menyunting, merevisi prompt untuk variasi baru, atau mengunduh paket teks dan gambar.'],
    ['Di mana data saya disimpan?', 'Postora dipasang di server Anda sendiri (VPS, hosting, atau container seperti Railway). Data tersimpan di database milik Anda, bukan di layanan pihak ketiga.'],
    ['Bagaimana cara mendapatkan akun?', 'Tidak ada pendaftaran publik. Akun dibuat oleh administrator sistem. Jika Anda belum punya akses, hubungi administrator di organisasi Anda.'],
    ['Apakah bisa dipakai dari ponsel?', 'Bisa. Seluruh halaman responsif, sehingga kalender, draft, dan dashboard tetap nyaman dibuka dari ponsel maupun tablet.'],
];
$steps = [
    ['01', 'Kumpulkan ide', 'Catat ide dan brief, atau biarkan kalender mengisi momen penting secara otomatis.'],
    ['02', 'Buat draft dengan AI', 'Studio AI menyusun caption dan visual sesuai audiens, gaya, dan fakta yang Anda berikan.'],
    ['03', 'Review bersama', 'Sunting, setujui, dan kaitkan konten ke kampanye agar semuanya tetap konsisten.'],
    ['04', 'Siap tayang', 'Konten tersusun rapi di kalender, lengkap dengan status yang jelas untuk setiap merek.'],
];
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="description" content="<?= escape(BRAND_NAME) ?> — studio konten media sosial untuk merencanakan, membuat dengan AI, dan mengelola konten banyak merek dalam satu ruang kerja.">
    <title><?= escape(BRAND_NAME) ?> — Studio konten media sosial</title>
    <link rel="icon" href="<?= escape($assetBase) ?>/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="<?= escape($assetBase) ?>/landing.css?v=<?= $version('landing.css') ?>">
    <script src="<?= escape($assetBase) ?>/landing.js?v=<?= $version('landing.js') ?>" defer></script>
</head>
<body>
<a class="skip-link" href="#isi">Lewati ke konten</a>
<header class="site-header" data-header>
    <div class="container nav-bar">
        <a class="brand" href="<?= escape($app->url('home')) ?>" aria-label="<?= escape(BRAND_NAME) ?>, beranda">
            <span class="brand-mark"><?= icon('logo') ?></span>
            <span>post<span class="brand-accent">ora</span></span>
        </a>
        <nav class="nav-links" id="site-nav" aria-label="Navigasi utama" data-nav>
            <a href="#fitur">Fitur</a>
            <a href="#alur">Cara kerja</a>
            <a href="#ai">Studio AI</a>
            <a href="#platform">Platform</a>
            <a href="#peta-jalan">Peta jalan</a>
            <a href="#faq">FAQ</a>
            <a class="nav-cta-mobile" href="<?= escape($ctaUrl) ?>"><?= escape($ctaLabel) ?></a>
        </nav>
        <div class="nav-actions">
            <a class="button button-primary button-small" href="<?= escape($ctaUrl) ?>"><?= escape($ctaLabel) ?> <?= icon('arrow') ?></a>
            <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="site-nav" aria-label="Buka menu" data-nav-toggle hidden><?= icon('menu') ?></button>
        </div>
    </div>
</header>

<main id="isi">
    <section class="hero">
        <div class="hero-bg" aria-hidden="true"><span></span><span></span><span></span></div>
        <div class="container hero-grid">
            <div class="hero-copy">
                <span class="pill"><span class="pill-dot"></span> Studio konten media sosial</span>
                <h1>Satu ruang kerja untuk <span class="gradient-text">semua konten</span> merek Anda.</h1>
                <p class="lead">Rencanakan di kalender, buat draft dan visual dengan AI, lalu review bersama tim. <?= escape(BRAND_NAME) ?> merapikan seluruh alur konten dari ide sampai siap tayang.</p>
                <div class="hero-actions">
                    <a class="button button-primary" href="<?= escape($ctaUrl) ?>"><?= escape($ctaLabel) ?> <?= icon('arrow') ?></a>
                    <a class="button button-ghost" href="#fitur">Lihat fitur</a>
                </div>
                <ul class="hero-points">
                    <li><?= icon('check') ?> Banyak merek, satu login</li>
                    <li><?= icon('check') ?> Draft AI yang tetap bisa diedit</li>
                    <li><?= icon('check') ?> Tanpa publikasi otomatis diam-diam</li>
                </ul>
            </div>

            <div class="hero-visual" aria-hidden="true">
                <div class="mock-window">
                    <div class="mock-bar"><i></i><i></i><i></i><span>Kalender konten</span></div>
                    <div class="mock-body">
                        <div class="mock-side">
                            <span class="mock-logo"><?= icon('logo') ?></span>
                            <b class="on"></b><b></b><b></b><b></b><b></b>
                        </div>
                        <div class="mock-main">
                            <div class="mock-head"><strong>Desember</strong><span class="mock-chip">12 konten</span></div>
                            <div class="mock-cal">
                                <?php for ($day = 1; $day <= 21; $day++): ?>
                                    <span class="<?= in_array($day, [3, 9, 12, 17], true) ? 'has' : '' ?><?= $day === 12 ? ' today' : '' ?>"><em><?= $day ?></em><?php if (in_array($day, [3, 9, 12, 17], true)): ?><i class="tag-<?= $day % 3 ?>"></i><?php endif ?></span>
                                <?php endfor ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="float-card float-ai">
                    <span class="float-icon"><?= icon('spark') ?></span>
                    <div><strong>Draft AI siap</strong><small>Caption Instagram · 3 variasi</small></div>
                </div>
                <div class="float-card float-status">
                    <div class="status-row"><span class="dot dot-green"></span>Disetujui<b>8</b></div>
                    <div class="status-row"><span class="dot dot-amber"></span>Perlu review<b>3</b></div>
                    <div class="status-row"><span class="dot dot-purple"></span>Ide baru<b>5</b></div>
                </div>
            </div>
        </div>
    </section>

    <section class="platform-strip" id="platform" aria-label="Platform yang didukung">
        <div class="container">
            <p>Draft dan visual disesuaikan untuk</p>
            <ul class="platform-list">
                <?php foreach ($platforms as $platform): ?><li><?= escape($platform) ?></li><?php endforeach ?>
            </ul>
        </div>
    </section>

    <section class="section" id="masalah" aria-labelledby="masalah-title">
        <div class="container">
            <div class="section-head reveal">
                <span class="eyebrow">KENAPA <?= escape(mb_strtoupper(BRAND_NAME)) ?></span>
                <h2 id="masalah-title">Masalah yang sering dialami tim konten, dan cara kami menyelesaikannya.</h2>
            </div>
            <div class="problem-grid">
                <?php foreach ($problems as $index => [$name, $pain, $fix]): ?>
                    <article class="problem-card reveal" data-delay="<?= $index % 2 ?>">
                        <h3><?= escape($name) ?></h3>
                        <p class="pain"><span>Sebelum</span><?= escape($pain) ?></p>
                        <p class="fix"><span>Dengan <?= escape(BRAND_NAME) ?></span><?= escape($fix) ?></p>
                    </article>
                <?php endforeach ?>
            </div>
        </div>
    </section>

    <section class="section section-tint" id="fitur" aria-labelledby="fitur-title">
        <div class="container">
            <div class="section-head reveal">
                <span class="eyebrow">FITUR</span>
                <h2 id="fitur-title">Semua yang tim konten butuhkan, tanpa pindah aplikasi.</h2>
                <p>Dari perencanaan sampai materi visual, setiap langkah tercatat dan mudah dipantau.</p>
            </div>
            <div class="feature-grid">
                <?php foreach ($features as $index => [$icon, $name, $text]): ?>
                    <article class="feature-card reveal" data-delay="<?= $index % 3 ?>">
                        <span class="feature-icon tone-<?= $index % 3 ?>"><?= icon($icon) ?></span>
                        <h3><?= escape($name) ?></h3>
                        <p><?= escape($text) ?></p>
                    </article>
                <?php endforeach ?>
            </div>
        </div>
    </section>

    <section class="section" id="alur" aria-labelledby="alur-title">
        <div class="container">
            <div class="section-head reveal">
                <span class="eyebrow">CARA KERJA</span>
                <h2 id="alur-title">Dari ide ke konten siap tayang dalam empat langkah.</h2>
            </div>
            <ol class="steps">
                <?php foreach ($steps as $index => [$number, $name, $text]): ?>
                    <li class="step reveal" data-delay="<?= $index ?>">
                        <span class="step-number"><?= $number ?></span>
                        <h3><?= escape($name) ?></h3>
                        <p><?= escape($text) ?></p>
                    </li>
                <?php endforeach ?>
            </ol>
        </div>
    </section>

    <section class="section" id="status" aria-labelledby="status-title">
        <div class="container">
            <div class="section-head reveal">
                <span class="eyebrow">STATUS KONTEN</span>
                <h2 id="status-title">Setiap konten punya status yang jelas.</h2>
                <p>Tidak ada lagi pertanyaan "ini sudah sampai mana?". Dashboard merangkum jumlah ide, draft, review, terjadwal, terbit, dan gagal untuk setiap merek.</p>
            </div>
            <ol class="lifecycle reveal">
                <?php foreach ($lifecycle as [$label, $tone]): ?><li class="<?= $tone ?>"><?= escape($label) ?></li><?php endforeach ?>
            </ol>
            <p class="lifecycle-note reveal">Konten juga dapat berstatus <strong>Gagal</strong> atau <strong>Dibatalkan</strong> agar mudah ditindaklanjuti.</p>
        </div>
    </section>

    <section class="section section-tint" id="kalender" aria-labelledby="kalender-title">
        <div class="container split">
            <div class="split-copy reveal">
                <span class="eyebrow">KALENDER CERDAS</span>
                <h2 id="kalender-title">Momen penting tidak akan terlewat lagi.</h2>
                <p>Kalender bulanan menampilkan seluruh rencana konten per merek sesuai zona waktunya. Aktifkan ide otomatis dan <?= escape(BRAND_NAME) ?> akan menyiapkan satu ide untuk setiap merek pada hari peringatan berikut, lengkap dengan sumber tanggalnya.</p>
                <ul class="check-list">
                    <li><?= icon('check') ?> Filter per merek, kampanye, dan status</li>
                    <li><?= icon('check') ?> Klik tanggal untuk langsung menambah konten</li>
                    <li><?= icon('check') ?> Ide otomatis tidak menimpa perubahan tim</li>
                </ul>
            </div>
            <ul class="observance-list reveal" aria-label="Hari peringatan yang didukung">
                <?php foreach ($observances as [$date, $name, $type]): ?>
                    <li><span class="obs-date"><?= escape($date) ?></span><span class="obs-name"><?= escape($name) ?></span><span class="obs-type obs-<?= $type ?>"><?= $type === 'id' ? 'Nasional' : 'Internasional' ?></span></li>
                <?php endforeach ?>
            </ul>
        </div>
    </section>

    <section class="section" id="ai" aria-labelledby="ai-title">
        <div class="container split">
            <div class="split-copy reveal">
                <span class="eyebrow">STUDIO AI</span>
                <h2 id="ai-title">AI yang membantu, bukan mengambil alih.</h2>
                <p>Berikan brief, audiens, gaya, dan fakta yang sudah disetujui. AI menyusun draft per platform, sementara keputusan akhir tetap di tangan tim Anda.</p>
                <ul class="check-list">
                    <li><?= icon('check') ?> Persetujuan eksplisit sebelum data dikirim ke penyedia AI</li>
                    <li><?= icon('check') ?> Revisi prompt untuk variasi baru tanpa menghapus hasil lama</li>
                    <li><?= icon('check') ?> Unduh paket teks dan gambar untuk dipakai di mana saja</li>
                </ul>
            </div>
            <div class="ai-demo reveal" aria-hidden="true">
                <div class="ai-prompt"><span class="ai-label">Brief</span><p>Promo akhir tahun untuk pelanggan bisnis, nada hangat dan profesional, sertakan ajakan konsultasi gratis.</p></div>
                <div class="ai-arrow"><?= icon('spark') ?></div>
                <div class="ai-output">
                    <div class="ai-tabs"><span class="on">Instagram</span><span>LinkedIn</span><span>Facebook</span></div>
                    <p class="typing" data-typing="Tutup tahun dengan langkah yang lebih pasti. ✨ Tim kami siap membantu bisnis Anda merencanakan 2027 — jadwalkan konsultasi gratis hari ini."></p>
                    <div class="ai-tags"><span>#AkhirTahun</span><span>#BisnisTumbuh</span></div>
                </div>
            </div>
        </div>
    </section>

    <section class="section section-tint section-tight" aria-labelledby="ai-detail-title">
        <div class="container">
            <h2 class="visually-hidden" id="ai-detail-title">Detail Studio AI</h2>
            <div class="ai-detail-grid">
                <article class="detail-card reveal">
                    <h3>4 jenis media</h3>
                    <ul class="media-list">
                        <?php foreach ($aiMedia as [$icon, $name, $text]): ?>
                            <li><span class="feature-icon feature-icon-sm tone-0"><?= icon($icon) ?></span><div><strong><?= escape($name) ?></strong><small><?= escape($text) ?></small></div></li>
                        <?php endforeach ?>
                    </ul>
                </article>
                <article class="detail-card reveal" data-delay="1">
                    <h3>12 jenis output teks</h3>
                    <ul class="chip-list">
                        <?php foreach ($aiOutputs as $output): ?><li><?= escape($output) ?></li><?php endforeach ?>
                    </ul>
                    <p class="detail-note">Pilih bagian yang dibutuhkan; AI hanya menyusun apa yang Anda minta, per platform.</p>
                </article>
                <article class="detail-card reveal" data-delay="2">
                    <h3>Gambar dalam 4 rasio</h3>
                    <ul class="ratio-list">
                        <?php foreach ($ratios as [$ratio, $use, $class]): ?>
                            <li><span class="ratio-box <?= $class ?>"></span><strong><?= $ratio ?></strong><small><?= escape($use) ?></small></li>
                        <?php endforeach ?>
                    </ul>
                    <p class="detail-note">Gaya: <?= escape(implode(', ', $imageStyles)) ?>. Hingga 10 variasi per brief, hasil sebelumnya tetap tersimpan.</p>
                </article>
            </div>
        </div>
    </section>

    <section class="section" id="untuk-siapa" aria-labelledby="audiens-title">
        <div class="container">
            <div class="section-head reveal">
                <span class="eyebrow">UNTUK SIAPA</span>
                <h2 id="audiens-title">Dibuat untuk tim yang mengelola lebih dari satu merek.</h2>
            </div>
            <div class="feature-grid">
                <?php foreach ($audiences as $index => [$icon, $name, $text]): ?>
                    <article class="feature-card audience-card reveal" data-delay="<?= $index ?>">
                        <span class="feature-icon tone-<?= ($index + 1) % 3 ?>"><?= icon($icon) ?></span>
                        <h3><?= escape($name) ?></h3>
                        <p><?= escape($text) ?></p>
                    </article>
                <?php endforeach ?>
            </div>
        </div>
    </section>

    <section class="section section-dark" id="keamanan" aria-labelledby="keamanan-title">
        <div class="container split split-reverse">
            <div class="security-visual reveal" aria-hidden="true">
                <div class="shield-ring"><span><?= icon('shield') ?></span></div>
            </div>
            <div class="split-copy reveal">
                <span class="eyebrow eyebrow-light">KEAMANAN</span>
                <h2 id="keamanan-title">Dibangun untuk data internal tim Anda.</h2>
                <ul class="check-list check-list-light">
                    <li><?= icon('lock') ?> Tanpa pendaftaran publik dan tanpa akun bawaan</li>
                    <li><?= icon('clock') ?> Sesi otomatis berakhir saat tidak aktif</li>
                    <li><?= icon('mail') ?> Reset kata sandi dengan tautan sekali pakai</li>
                    <li><?= icon('list') ?> Jejak audit untuk setiap perubahan penting</li>
                </ul>
            </div>
        </div>
    </section>

    <section class="section" id="peta-jalan" aria-labelledby="roadmap-title">
        <div class="container">
            <div class="section-head reveal">
                <span class="eyebrow">PETA JALAN</span>
                <h2 id="roadmap-title">Apa yang sudah bisa dipakai, dan apa yang segera hadir.</h2>
                <p>Kami terbuka soal kemampuan produk. Fitur berikut ditandai sesuai kondisi sebenarnya.</p>
            </div>
            <div class="roadmap">
                <div class="roadmap-col reveal">
                    <h3><span class="badge badge-live">Tersedia sekarang</span></h3>
                    <ul><?php foreach ($roadmap['now'] as $item): ?><li><?= icon('check') ?><?= escape($item) ?></li><?php endforeach ?></ul>
                </div>
                <div class="roadmap-col roadmap-next reveal" data-delay="1">
                    <h3><span class="badge badge-soon">Segera hadir</span></h3>
                    <ul><?php foreach ($roadmap['next'] as $item): ?><li><?= icon('clock') ?><?= escape($item) ?></li><?php endforeach ?></ul>
                </div>
            </div>
        </div>
    </section>

    <section class="section section-tint" id="faq" aria-labelledby="faq-title">
        <div class="container faq-wrap">
            <div class="section-head reveal">
                <span class="eyebrow">FAQ</span>
                <h2 id="faq-title">Pertanyaan yang sering diajukan</h2>
            </div>
            <div class="faq-list">
                <?php foreach ($faqs as $index => [$question, $answer]): ?>
                    <details class="faq-item reveal"<?= $index === 0 ? ' open' : '' ?>>
                        <summary><?= escape($question) ?><span class="faq-icon" aria-hidden="true"></span></summary>
                        <p><?= escape($answer) ?></p>
                    </details>
                <?php endforeach ?>
            </div>
        </div>
    </section>

    <section class="section cta-section">
        <div class="container">
            <div class="cta-card reveal">
                <h2>Siap merapikan alur konten tim Anda?</h2>
                <p>Masuk dengan akun yang diberikan administrator dan mulai susun kalender hari ini.</p>
                <a class="button button-light" href="<?= escape($ctaUrl) ?>"><?= escape($ctaLabel) ?> <?= icon('arrow') ?></a>
            </div>
        </div>
    </section>
</main>

<footer class="site-footer">
    <div class="container footer-grid">
        <div class="footer-about">
            <a class="brand brand-small" href="<?= escape($app->url('home')) ?>"><span class="brand-mark"><?= icon('logo') ?></span><span>post<span class="brand-accent">ora</span></span></a>
            <p>Studio konten media sosial untuk merencanakan, membuat dengan AI, dan mengelola konten banyak merek dalam satu ruang kerja.</p>
        </div>
        <nav aria-label="Produk">
            <h3>Produk</h3>
            <a href="#fitur">Fitur</a><a href="#ai">Studio AI</a><a href="#kalender">Kalender</a><a href="#status">Status konten</a>
        </nav>
        <nav aria-label="Informasi">
            <h3>Informasi</h3>
            <a href="#untuk-siapa">Untuk siapa</a><a href="#keamanan">Keamanan</a><a href="#peta-jalan">Peta jalan</a><a href="#faq">FAQ</a>
        </nav>
        <nav aria-label="Akun">
            <h3>Akun</h3>
            <a href="<?= escape($app->url('login')) ?>">Masuk</a><a href="<?= escape($app->url('forgot')) ?>">Lupa kata sandi</a>
        </nav>
    </div>
    <div class="container footer-bottom">
        <span>© <?= date('Y') ?> <?= escape(BRAND_NAME) ?> · <?= escape(ucwords(strtolower(BRAND_TAGLINE))) ?></span>
        <span><?= icon('lock') ?> Akses khusus pengguna terdaftar</span>
    </div>
</footer>
</body>
</html>
