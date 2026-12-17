<?php

use common\models\Meeting;
use yii\grid\GridView;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var int $used */
/** @var int $limit */
/** @var bool $configured */
/** @var string $provider jaas|meet */

$isJaas = $provider === \common\components\MeetingConfig::PROVIDER_JAAS;

$this->title = 'Rapat Online';
$this->params['breadcrumbs'][] = $this->title;

$percent = $limit > 0 ? min(100, (int) round($used / $limit * 100)) : 100;
$barClass = $percent >= 90 ? 'bg-danger' : ($percent >= 70 ? 'bg-warning' : 'bg-success');
?>
<?= $this->render('_flash') ?>

<?php if ($isJaas && !$configured): ?>
    <div class="alert alert-warning shadow-sm">
        <i class="fas fa-exclamation-triangle mr-1"></i>
        JaaS belum dikonfigurasi di server. Isi <code>JAAS_APP_ID</code>, <code>JAAS_API_KEY_ID</code>, dan
        <code>JAAS_PRIVATE_KEY_PATH</code> di file <code>.env</code>. Jadwal tetap bisa dibuat, tapi belum bisa masuk room.
    </div>
<?php endif; ?>

<?php if ($isJaas): ?>
<div class="card card-outline card-info shadow-sm">
    <div class="card-body py-3">
        <div class="d-flex justify-content-between mb-1">
            <strong><i class="fas fa-users mr-1"></i> Kuota pengguna bulan ini (<?= gmdate('M Y') ?>)</strong>
            <span><?= $used ?> / <?= $limit ?> perangkat</span>
        </div>
        <div class="progress" style="height: 10px;">
            <div class="progress-bar <?= $barClass ?>" style="width: <?= $percent ?>%"></div>
        </div>
        <small class="text-muted">
            Dihitung per perangkat/browser per bulan, sama seperti JaaS: orang yang ikut dari laptop dan HP terhitung 2.
            Berapa kali pun ikut rapat dari perangkat yang sama tetap 1. Kalau penuh, ganti layanan ke Google Meet di Konfigurasi Rapat Online.
        </small>
    </div>
</div>
<?php endif; ?>

<div class="card card-primary card-outline shadow-sm">
    <div class="card-header">
        <h3 class="card-title text-uppercase fw-bold"><i class="fas fa-video mr-2"></i> <?= Html::encode($this->title) ?></h3>
        <div class="card-tools">
            <?= Html::a('<i class="fas fa-plus"></i> Buat Rapat', ['create'], ['class' => 'btn btn-success btn-sm']) ?>
        </div>
    </div>
    <div class="card-body p-0">
        <?= GridView::widget([
            'dataProvider' => $dataProvider,
            'tableOptions' => ['class' => 'table table-hover mb-0'],
            'layout' => "{items}\n<div class='p-3 d-flex justify-content-between align-items-center'>{summary}{pager}</div>",
            'emptyText' => 'Belum ada rapat.',
            'columns' => [
                ['class' => 'yii\grid\SerialColumn'],
                [
                    'attribute' => 'title',
                    'format' => 'raw',
                    'value' => fn (Meeting $m) => Html::a(Html::encode($m->title), ['view', 'id' => $m->id]),
                ],
                [
                    'label' => 'Jadwal',
                    'value' => fn (Meeting $m) => $m->formatRange(),
                ],
                [
                    'label' => 'Status',
                    'format' => 'raw',
                    'value' => function (Meeting $m) {
                        $map = [
                            Meeting::STATUS_UPCOMING => ['secondary', 'Terjadwal'],
                            Meeting::STATUS_OPEN => ['success', 'Dibuka'],
                            Meeting::STATUS_FINISHED => ['dark', 'Selesai'],
                        ];
                        [$cls, $txt] = $map[$m->getStatus()];
                        return "<span class=\"badge badge-$cls\">$txt</span>";
                    },
                ],
                [
                    'label' => 'Aksi',
                    'format' => 'raw',
                    'headerOptions' => ['style' => 'width:200px'],
                    'value' => function (Meeting $m) {
                        $btns = [];
                        if ($m->getStatus() !== Meeting::STATUS_FINISHED) {
                            $btns[] = Html::a('<i class="fas fa-sign-in-alt"></i> Masuk', ['join', 'id' => $m->id], [
                                'class' => 'btn btn-primary btn-xs', 'target' => '_blank', 'title' => 'Masuk sebagai moderator',
                            ]);
                        }
                        $btns[] = Html::a('<i class="fas fa-edit"></i>', ['update', 'id' => $m->id], ['class' => 'btn btn-info btn-xs', 'title' => 'Edit']);
                        $btns[] = Html::a('<i class="fas fa-trash"></i>', ['delete', 'id' => $m->id], [
                            'class' => 'btn btn-danger btn-xs',
                            'title' => 'Hapus',
                            'data' => ['confirm' => 'Hapus rapat ini?', 'method' => 'post'],
                        ]);
                        return implode(' ', $btns);
                    },
                ],
            ],
        ]) ?>
    </div>
</div>
