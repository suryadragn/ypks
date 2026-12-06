<?php

use yii\bootstrap5\Html;

/** @var common\models\Meeting $meeting */
?>
<div class="text-center mb-4">
    <div class="d-inline-flex align-items-center justify-content-center bg-primary text-white rounded-circle mb-3" style="width:64px;height:64px;">
        <i class="fas fa-video fs-3"></i>
    </div>
    <h1 class="h3 fw-bold mb-1"><?= Html::encode($meeting->title) ?></h1>
    <p class="text-muted mb-0"><i class="far fa-clock me-1"></i><?= Html::encode($meeting->formatRange()) ?></p>
    <?php if ($meeting->description): ?>
        <p class="text-muted small mt-2 mb-0"><?= nl2br(Html::encode($meeting->description)) ?></p>
    <?php endif; ?>
</div>
