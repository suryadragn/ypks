<?php

use yii\bootstrap5\Html;

/** @var yii\web\View $this */
/** @var common\models\Meeting $meeting */
/** @var string $reason quota|config */

$this->title = 'Rapat Online: ' . $meeting->title;
$this->registerMetaTag(['name' => 'robots', 'content' => 'noindex, nofollow']);
?>
<div class="py-5 mt-4">
    <div class="container" style="max-width: 520px;">
        <div class="bg-white rounded-4 shadow-lg p-4 p-md-5 text-center">
            <?= $this->render('_header', ['meeting' => $meeting]) ?>

            <div class="alert alert-warning">
                <?php if ($reason === 'quota'): ?>
                    Kuota rapat online yayasan untuk bulan ini sudah penuh.
                <?php else: ?>
                    Ruang rapat online sedang tidak tersedia.
                <?php endif; ?>
            </div>

            <p class="mb-0 text-muted">Silakan hubungi panitia rapat.</p>
        </div>
    </div>
</div>
