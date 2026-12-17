<?php

use common\components\MeetingConfig;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var string $provider */
/** @var bool $googleConfigured */
/** @var bool $googleConnected */
/** @var string|null $googleEmail */
/** @var int $googleConnectedAt */
/** @var string $redirectUri */
/** @var bool $jaasConfigured */
/** @var int $used */
/** @var int $limit */
/** @var bool $recordingEnabled */
/** @var bool $autoRecord */
/** @var string|null $recordingFolder */
/** @var bool $canManageCohosts */

$this->title = 'Konfigurasi Rapat Online';
$this->params['breadcrumbs'][] = ['label' => 'Rapat Online', 'url' => ['meeting/index']];
$this->params['breadcrumbs'][] = $this->title;

$tz = new DateTimeZone(Yii::$app->params['meeting.timezone']);
?>
<?= $this->render('@backend/views/meeting/_flash') ?>

<div class="row">
    <div class="col-lg-6">
        <div class="card card-primary card-outline shadow-sm">
            <div class="card-header">
                <h3 class="card-title fw-bold"><i class="fas fa-sliders-h mr-2"></i>Layanan Rapat Online</h3>
            </div>
            <div class="card-body">
                <?= Html::beginForm(['index'], 'post') ?>
                <div class="custom-control custom-radio mb-3">
                    <input class="custom-control-input" type="radio" id="provider-jaas" name="provider"
                           value="<?= MeetingConfig::PROVIDER_JAAS ?>" <?= $provider === MeetingConfig::PROVIDER_JAAS ? 'checked' : '' ?>>
                    <label class="custom-control-label" for="provider-jaas">
                        <strong>JaaS (Free tier)</strong>
                        <?= $jaasConfigured ? '' : '<span class="badge badge-warning ml-1">belum dikonfigurasi</span>' ?>
                        <small class="d-block text-muted">
                            Ruang rapat langsung di halaman, tanpa batas durasi. Kuota <?= (int) $limit ?> perangkat per bulan
                            (terpakai <?= (int) $used ?>).
                        </small>
                    </label>
                </div>
                <div class="custom-control custom-radio mb-3">
                    <input class="custom-control-input" type="radio" id="provider-meet" name="provider"
                           value="<?= MeetingConfig::PROVIDER_MEET ?>" <?= $provider === MeetingConfig::PROVIDER_MEET ? 'checked' : '' ?>
                           <?= $googleConnected ? '' : 'disabled' ?>>
                    <label class="custom-control-label" for="provider-meet">
                        <strong>Google Meet (Google One)</strong>
                        <?= $googleConnected ? '' : '<span class="badge badge-secondary ml-1">hubungkan akun Google dulu</span>' ?>
                        <small class="d-block text-muted">
                            Link rapat dibuat otomatis dari akun Google yang terhubung. Peserta dibuka di Google Meet,
                            sampai 100 orang dan 24 jam (paket Google One 2 TB / AI Pro).
                        </small>
                    </label>
                </div>
                <?= Html::submitButton('<i class="fas fa-save mr-1"></i> Simpan', ['class' => 'btn btn-primary']) ?>
                <?= Html::endForm() ?>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card card-outline card-success shadow-sm">
            <div class="card-header">
                <h3 class="card-title fw-bold"><i class="fab fa-google mr-2"></i>Akun Google (API Google Meet)</h3>
            </div>
            <div class="card-body">
                <?php if (!$googleConfigured): ?>
                    <div class="alert alert-warning mb-0">
                        <i class="fas fa-exclamation-triangle mr-1"></i>
                        Client Google belum diisi di server. Isi <code>GOOGLE_CLIENT_ID</code> dan
                        <code>GOOGLE_CLIENT_SECRET</code> di file env, dengan Redirect URI:
                        <code class="d-block mt-2"><?= Html::encode($redirectUri) ?></code>
                    </div>
                <?php elseif ($googleConnected): ?>
                    <p class="mb-1"><i class="fas fa-check-circle text-success mr-1"></i> Terhubung sebagai
                        <strong><?= Html::encode($googleEmail ?: '(email tidak terbaca)') ?></strong></p>
                    <?php if ($googleConnectedAt > 0): ?>
                        <p class="text-muted small mb-3">Sejak <?= (new DateTimeImmutable('@' . $googleConnectedAt))->setTimezone($tz)->format('d M Y H:i') ?> WIB</p>
                    <?php endif; ?>
                    <?= Html::a('<i class="fab fa-google mr-1"></i> Login ulang', ['connect'], ['class' => 'btn btn-outline-primary btn-sm']) ?>
                    <?= Html::a('<i class="fas fa-unlink mr-1"></i> Putuskan', ['disconnect'], [
                        'class' => 'btn btn-outline-danger btn-sm',
                        'data' => ['confirm' => 'Putuskan akun Google? Layanan rapat akan kembali ke JaaS.', 'method' => 'post'],
                    ]) ?>
                <?php else: ?>
                    <p class="text-muted">Belum ada akun Google yang terhubung. Login dengan akun Google yang punya
                        langganan Google One 2 TB / AI Pro supaya rapat tidak dibatasi 60 menit.</p>
                    <?= Html::a('<i class="fab fa-google mr-1"></i> Login Google', ['connect'], ['class' => 'btn btn-danger']) ?>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($recordingEnabled): ?>
        <div class="card card-outline card-danger shadow-sm">
            <div class="card-header">
                <h3 class="card-title fw-bold"><i class="fas fa-record-vinyl mr-2"></i>Rekaman Google Meet</h3>
            </div>
            <div class="card-body">
                <?= Html::beginForm(['index'], 'post') ?>
                <?= Html::hiddenInput('form', 'recording') ?>
                <div class="custom-control custom-switch mb-3">
                    <input type="checkbox" class="custom-control-input" id="auto-record" name="auto_record" value="1" <?= $autoRecord ? 'checked' : '' ?>>
                    <label class="custom-control-label" for="auto-record">
                        <strong>Rekam otomatis</strong>
                        <small class="d-block text-muted">Rapat Google Meet yang dibuat setelah ini langsung merekam saat dimulai;
                            file masuk folder <em>Meet Recordings</em> di Google Drive akun yang terhubung.
                            Rapat yang diberi <em>Email perekam</em> selalu direkam otomatis.</small>
                    </label>
                </div>
                <div class="form-group">
                    <label for="recording-folder" class="mb-1">Link folder rekaman (Google Drive)</label>
                    <input type="url" class="form-control" id="recording-folder" name="recording_folder"
                           placeholder="https://drive.google.com/drive/folders/..." value="<?= Html::encode($recordingFolder ?? '') ?>">
                    <small class="text-muted">Bagikan folder <em>Meet Recordings</em> di Drive (mis. "Siapa saja yang memiliki link: Viewer"),
                        lalu tempel link-nya di sini. Tombol <em>Lihat Rekaman</em> muncul di halaman rapat.</small>
                </div>
                <?php if ($googleConnected && !$canManageCohosts): ?>
                    <div class="alert alert-warning small py-2"><i class="fas fa-exclamation-triangle mr-1"></i>
                        Izin menambah co-host (email perekam) belum diberikan. Klik <strong>Login ulang</strong> di kartu Akun Google
                        dan centang semua izin.</div>
                <?php endif; ?>
                <?= Html::submitButton('<i class="fas fa-save mr-1"></i> Simpan', ['class' => 'btn btn-primary']) ?>
                <?php if ($recordingFolder): ?>
                    <?= Html::a('<i class="fab fa-google-drive mr-1"></i> Buka folder', $recordingFolder, ['class' => 'btn btn-outline-secondary ml-1', 'target' => '_blank', 'rel' => 'noopener']) ?>
                <?php endif; ?>
                <?= Html::endForm() ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
