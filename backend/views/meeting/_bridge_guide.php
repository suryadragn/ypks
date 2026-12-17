<?php

use yii\helpers\Html;

/**
 * Panduan menyambungkan ruang JaaS dengan Google Meet saat kuota JaaS bulan ini penuh.
 * Ditampilkan di daftar & detail rapat bila kuota terpakai >= batas.
 *
 * @var yii\web\View $this
 * @var int $used
 * @var int $limit
 * @var common\models\Meeting|null $model  rapat yang sedang dilihat (opsional)
 */

$model = $model ?? null;
$fallback = $model ? $model->fallback_url : null;
?>
<div class="card card-outline card-danger shadow-sm">
    <div class="card-header">
        <h3 class="card-title fw-bold text-danger">
            <i class="fas fa-exclamation-circle mr-1"></i>
            Kuota JaaS bulan ini penuh (<?= (int) $used ?> / <?= (int) $limit ?> perangkat)
        </h3>
        <div class="card-tools">
            <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-minus"></i></button>
        </div>
    </div>
    <div class="card-body">
        <p class="mb-2">
            Peserta baru tidak bisa masuk JaaS dan diarahkan ke <strong>link cadangan (Google Meet)</strong>.
            JaaS dan Meet adalah dua ruang terpisah, jadi peserta di dua tempat itu
            <strong>tidak saling melihat/mendengar</strong> kecuali disambungkan manual oleh admin seperti di bawah.
        </p>

        <?php if ($model !== null && !$fallback): ?>
            <div class="alert alert-warning py-2">
                Rapat ini belum punya link cadangan. Isi dulu lewat
                <?= Html::a('Edit rapat', ['update', 'id' => $model->id], ['class' => 'alert-link']) ?>
                supaya tamu yang tertolak tahu harus ke mana.
            </div>
        <?php endif; ?>

        <h5 class="fw-bold mt-3">Pilihan paling mudah</h5>
        <p class="mb-3">
            Kalau rapat belum dimulai, pindahkan saja <strong>semua peserta ke Google Meet</strong>: bagikan link Meet ke
            semua orang dan tidak usah memakai ruang JaaS. Tidak perlu langkah penyambungan.
        </p>

        <h5 class="fw-bold">Menyambungkan JaaS ↔ Google Meet (perangkat jembatan)</h5>
        <p class="text-muted small mb-2">
            Dipakai bila sebagian peserta sudah terlanjur di JaaS dan sebagian lain hanya bisa lewat Meet.
            Butuh <strong>satu laptop khusus jembatan</strong> dengan Chrome/Edge versi terbaru dan internet stabil.
            Laptop jembatan harus <strong>sudah pernah dipakai masuk JaaS bulan ini</strong> dengan akun admin dan
            browser yang sama (perangkat yang sudah tercatat tetap boleh masuk walau kuota penuh).
        </p>
        <ol class="pl-3">
            <li class="mb-2">
                <strong>Siapkan laptop jembatan.</strong> Pasang headset/earphone (jangan pakai speaker laptop) supaya suara
                tidak memantul. Tutup aplikasi lain yang memakai kamera/mikrofon.
            </li>
            <li class="mb-2">
                <strong>Tab 1 – masuk JaaS.</strong> Login admin di <code>rapat.yapendikra.org</code>, buka rapat ini, klik
                <em>Masuk sebagai Moderator</em>. Ganti nama tampilan menjadi <code>JEMBATAN MEET</code>.
                <strong>Matikan mikrofon dan kamera</strong> di tab ini.
            </li>
            <li class="mb-2">
                <strong>Tab 2 – masuk Google Meet.</strong> Buka link cadangan<?= $fallback ? ' (' . Html::a(Html::encode($fallback), $fallback, ['target' => '_blank', 'rel' => 'noopener']) . ')' : '' ?>
                di tab baru browser yang sama, masuk dengan nama <code>JEMBATAN JaaS</code>.
                <strong>Matikan mikrofon dan kamera</strong> di tab ini juga.
            </li>
            <li class="mb-2">
                <strong>JaaS → Meet.</strong> Di tab Meet klik <em>Present now / Bagikan layar → A tab / Tab</em>, pilih
                <strong>tab JaaS</strong>, centang <em>Also share tab audio / Bagikan juga audio tab</em>, lalu Share.
                Peserta Meet sekarang melihat dan mendengar ruang JaaS.
            </li>
            <li class="mb-2">
                <strong>Meet → JaaS.</strong> Kembali ke tab JaaS, klik <em>Bagikan layar</em>, pilih
                <strong>tab Meet</strong>, centang <em>bagikan audio tab</em>, lalu Share.
                Peserta JaaS sekarang melihat dan mendengar ruang Meet.
            </li>
            <li class="mb-2">
                <strong>Uji singkat.</strong> Minta satu orang di JaaS dan satu orang di Meet bergantian bicara. Kalau ada
                gema, pastikan mikrofon laptop jembatan mati di kedua tab dan suara hanya keluar lewat headset.
            </li>
            <li class="mb-2">
                <strong>Selama rapat</strong> jangan menutup, me-mute, atau memindah tab mana pun di laptop jembatan.
                Pimpinan rapat sebaiknya ada di JaaS agar bisa mengatur (mute/keluarkan peserta).
            </li>
            <li>
                <strong>Selesai.</strong> Hentikan berbagi layar di kedua tab, lalu keluar dari Meet dan JaaS.
            </li>
        </ol>

        <p class="small text-muted mb-0">
            Catatan: kualitas gambar/suara lewat jembatan lebih rendah dari rapat langsung, dan peserta Meet tidak bisa
            berbicara langsung ke fitur moderator JaaS. Kuota reset setiap awal bulan (UTC).
        </p>
    </div>
</div>
