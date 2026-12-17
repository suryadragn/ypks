<?php

/** @var yii\web\View $this */

use yii\bootstrap5\Html;

$this->title = 'Kebijakan Privasi';
$this->params['breadcrumbs'][] = $this->title;
$app = Yii::$app->params['appFullName'] ?? 'Yayasan Pendidikan Karanganyar Surakarta';
?>
<div class="site-privacy py-5 mt-4">
    <div class="container bg-white rounded-4 shadow-lg p-4 p-md-5" style="max-width: 860px;">
        <h1 class="h2 fw-bold mb-1"><?= Html::encode($this->title) ?></h1>
        <p class="text-muted mb-4">Berlaku sejak 17 Desember 2026</p>

        <p>Halaman ini menjelaskan data yang dikumpulkan dan dipakai oleh situs <?= Html::encode($app) ?>
            (yapendikra.org dan rapat.yapendikra.org), termasuk layanan Rapat Online.</p>

        <h2 class="h5 fw-bold mt-4">Data yang kami kumpulkan</h2>
        <ul>
            <li><strong>Peserta Rapat Online:</strong> nama yang Anda isi saat bergabung, waktu pertama masuk, dan
                penanda browser (cookie) untuk menghitung kuota layanan rapat per perangkat.</li>
            <li><strong>Pengguna akun yayasan:</strong> nama pengguna dan email akun untuk login ke panel admin.</li>
            <li><strong>Formulir kontak:</strong> nama, email, dan isi pesan yang Anda kirim.</li>
        </ul>

        <h2 class="h5 fw-bold mt-4">Akun Google untuk Rapat Online</h2>
        <p>Pengurus yayasan dapat menghubungkan satu akun Google agar sistem bisa membuat ruang rapat Google Meet.
            Izin yang diminta hanya untuk membuat ruang rapat (<code>meetings.space.created</code>) dan membaca alamat
            email akun tersebut. Kami menyimpan token akses akun itu di server yayasan dan tidak membaca email, kontak,
            kalender, atau berkas Google lainnya. Akses dapat dicabut kapan saja lewat menu Konfigurasi Rapat Online
            atau di <a href="https://myaccount.google.com/permissions" target="_blank" rel="noopener">pengaturan akun Google</a>.</p>
        <p>Penggunaan data dari Google API mematuhi
            <a href="https://developers.google.com/terms/api-services-user-data-policy" target="_blank" rel="noopener">Google API Services User Data Policy</a>,
            termasuk ketentuan Limited Use.</p>

        <h2 class="h5 fw-bold mt-4">Layanan pihak ketiga</h2>
        <p>Rapat berlangsung di layanan pihak ketiga (JaaS dari 8x8 atau Google Meet). Data audio, video, dan obrolan
            selama rapat diproses oleh penyedia tersebut sesuai kebijakan privasi masing-masing.</p>

        <h2 class="h5 fw-bold mt-4">Penggunaan dan penyimpanan</h2>
        <p>Data hanya dipakai untuk menjalankan layanan yayasan (mengatur rapat, mencatat peserta, membalas pesan)
            dan tidak dijual atau dibagikan kepada pihak lain untuk iklan. Data disimpan di server yayasan selama
            masih diperlukan untuk keperluan tersebut.</p>

        <h2 class="h5 fw-bold mt-4">Kontak</h2>
        <p class="mb-0">Untuk pertanyaan atau permintaan penghapusan data, hubungi kami melalui
            <?= Html::a('halaman Kontak', ['/site/contact']) ?>.</p>
    </div>
</div>
