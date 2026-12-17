<?php

use common\models\Meeting;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var common\models\Meeting $model */
/** @var common\models\JaasUsage[] $participants */
/** @var array<string, true> $accountKeys kunci kuota milik akun YPKS */
/** @var int $used */
/** @var int $limit */

$this->title = $model->title;
$this->params['breadcrumbs'][] = ['label' => 'Rapat Online', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;

$status = $model->getStatus();
$inviteUrl = $model->getInviteUrl();
?>
<?= $this->render('_flash') ?>

<?php if ($used >= $limit && $status !== Meeting::STATUS_FINISHED): ?>
    <?= $this->render('_bridge_guide', ['used' => $used, 'limit' => $limit, 'model' => $model]) ?>
<?php endif; ?>

<div class="row">
    <div class="col-lg-7">
        <div class="card card-primary card-outline shadow-sm">
            <div class="card-header">
                <h3 class="card-title fw-bold"><i class="fas fa-video mr-2"></i><?= Html::encode($model->title) ?></h3>
            </div>
            <div class="card-body">
                <p class="mb-2"><i class="far fa-clock mr-1"></i> <?= Html::encode($model->formatRange()) ?></p>
                <?php if ($model->description): ?>
                    <p class="text-muted"><?= nl2br(Html::encode($model->description)) ?></p>
                <?php endif; ?>

                <div class="mt-3">
                    <?php if ($status !== Meeting::STATUS_FINISHED): ?>
                        <?= Html::a('<i class="fas fa-sign-in-alt mr-1"></i> Masuk sebagai Moderator', ['join', 'id' => $model->id], [
                            'class' => 'btn btn-primary', 'target' => '_blank',
                        ]) ?>
                    <?php else: ?>
                        <span class="badge badge-dark p-2">Rapat sudah selesai</span>
                    <?php endif; ?>
                    <?= Html::a('<i class="fas fa-edit mr-1"></i> Edit', ['update', 'id' => $model->id], ['class' => 'btn btn-info']) ?>
                </div>
                <small class="text-muted d-block mt-3">
                    <i class="fas fa-record-vinyl mr-1"></i> Merekam: di dalam rapat buka menu <em>⋯ → Mulai merekam</em>,
                    pilih simpan ke komputer. Gunakan Chrome/Edge di laptop; file tersimpan di komputer moderator dan
                    semua peserta diberi tahu saat rekaman berjalan.
                </small>
            </div>
        </div>

        <div class="card card-outline card-success shadow-sm">
            <div class="card-header"><h3 class="card-title fw-bold"><i class="fas fa-link mr-2"></i>Link Undangan Tamu</h3></div>
            <div class="card-body">
                <?php if ($model->allow_guest): ?>
                    <div class="input-group">
                        <input type="text" class="form-control" id="invite-url" value="<?= Html::encode($inviteUrl) ?>" readonly>
                        <div class="input-group-append">
                            <button class="btn btn-outline-secondary" type="button" id="btn-copy-invite"><i class="fas fa-copy"></i> Salin</button>
                        </div>
                    </div>
                    <small class="text-muted d-block mt-2">
                        Tamu mengisi nama dan email, lalu masuk sebagai peserta biasa. Link hanya bisa dipakai
                        <?= (int) Yii::$app->params['meeting.openBeforeMinutes'] ?> menit sebelum mulai sampai rapat selesai.
                    </small>
                    <?= Html::a('<i class="fas fa-sync-alt mr-1"></i> Buat link baru', ['reset-invite', 'id' => $model->id], [
                        'class' => 'btn btn-outline-danger btn-sm mt-3',
                        'data' => ['confirm' => 'Link lama akan tidak berlaku. Lanjutkan?', 'method' => 'post'],
                    ]) ?>
                <?php else: ?>
                    <p class="mb-0 text-muted">Tamu tidak diizinkan. Hanya akun admin dengan izin Rapat Online yang bisa masuk.</p>
                <?php endif; ?>

                <?php if ($model->fallback_url): ?>
                    <hr>
                    <p class="mb-0"><strong>Link cadangan:</strong> <?= Html::a(Html::encode($model->fallback_url), $model->fallback_url, ['target' => '_blank', 'rel' => 'noopener']) ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card card-outline card-secondary shadow-sm">
            <div class="card-header"><h3 class="card-title fw-bold"><i class="fas fa-user-check mr-2"></i>Peserta tercatat</h3></div>
            <div class="card-body p-0">
                <?php if (!$participants): ?>
                    <p class="p-3 mb-0 text-muted">Belum ada peserta.</p>
                <?php else: ?>
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Nama</th><th>Jenis</th><th>Pertama masuk</th></tr></thead>
                        <tbody>
                        <?php foreach ($participants as $p): ?>
                            <tr>
                                <td><?= Html::encode($p->display_name) ?></td>
                                <td><?= (strpos($p->user_key, 'u:') === 0 || isset($accountKeys[$p->user_key])) ? 'Pengurus' : 'Tamu' ?></td>
                                <td><?= (new \DateTimeImmutable('@' . (int) $p->created_at))->setTimezone(Meeting::timezone())->format('d M Y H:i') ?> WIB</td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <small class="text-muted d-block p-2">
                        Satu baris per perangkat/browser yang masuk bulan itu (untuk kuota), bukan absensi lengkap.
                        Nama yang sama bisa muncul dua kali bila orang itu masuk dari dua perangkat.
                    </small>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
$this->registerJs(<<<JS
$('#btn-copy-invite').on('click', function () {
    var input = document.getElementById('invite-url');
    input.select();
    (navigator.clipboard ? navigator.clipboard.writeText(input.value) : Promise.resolve(document.execCommand('copy')))
        .then(function () { $('#btn-copy-invite').html('<i class="fas fa-check"></i> Tersalin'); });
});
JS);
