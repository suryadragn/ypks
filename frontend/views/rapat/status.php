<?php

use common\models\Meeting;

/** @var yii\web\View $this */
/** @var common\models\Meeting $meeting */
/** @var string $status */

$this->title = 'Rapat Online: ' . $meeting->title;
$this->registerMetaTag(['name' => 'robots', 'content' => 'noindex, nofollow']);
$openBefore = (int) Yii::$app->params['meeting.openBeforeMinutes'];
?>
<div class="py-5 mt-4">
    <div class="container" style="max-width: 520px;">
        <div class="bg-white rounded-4 shadow-lg p-4 p-md-5 text-center">
            <?= $this->render('_header', ['meeting' => $meeting]) ?>
            <?php if ($status === Meeting::STATUS_UPCOMING): ?>
                <div class="alert alert-info mb-0">
                    Rapat belum dibuka. Silakan kembali ke halaman ini <?= $openBefore ?> menit sebelum rapat dimulai.
                </div>
            <?php else: ?>
                <div class="alert alert-secondary mb-0">Rapat ini sudah selesai.</div>
            <?php endif; ?>
        </div>
    </div>
</div>
