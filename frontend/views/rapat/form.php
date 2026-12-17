<?php

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;

/** @var yii\web\View $this */
/** @var common\models\Meeting $meeting */
/** @var frontend\models\MeetingGuestForm $form */

$this->title = 'Rapat Online: ' . $meeting->title;
$this->registerMetaTag(['name' => 'robots', 'content' => 'noindex, nofollow']);
?>
<div class="py-5 mt-4">
    <div class="container" style="max-width: 520px;">
        <div class="bg-white rounded-4 shadow-lg p-4 p-md-5">
            <?= $this->render('_header', ['meeting' => $meeting]) ?>

            <?= Html::a('<i class="fas fa-user-check me-1"></i> Gabung dengan Akun', '/admin/meeting/join-invite?code=' . rawurlencode($meeting->invite_code), [
                'class' => 'btn btn-primary btn-lg w-100',
            ]) ?>
            <p class="small text-muted text-center mt-2 mb-0">Untuk yang punya akun yapendikra.</p>

            <div class="d-flex align-items-center my-4 text-muted small">
                <hr class="flex-grow-1 my-0"><span class="px-3">atau sebagai tamu</span><hr class="flex-grow-1 my-0">
            </div>

            <?php $f = ActiveForm::begin(); ?>
            <?= $f->field($form, 'name')->textInput(['maxlength' => true, 'placeholder' => 'Nama yang tampil di rapat']) ?>
            <?= $f->field($form, 'email')->input('email', ['maxlength' => true, 'placeholder' => 'nama@email.com'])
                ->hint('Dipakai sebagai identitas peserta, tidak ditampilkan ke peserta lain.') ?>
            <?= Html::submitButton('<i class="fas fa-sign-in-alt me-1"></i> Gabung Sekarang (Umum)', ['class' => 'btn btn-outline-primary btn-lg w-100 mt-2']) ?>
            <?php ActiveForm::end(); ?>

            <p class="small text-muted text-center mt-4 mb-0">
                Rapat berjalan di browser, tidak perlu install aplikasi. Izinkan akses kamera &amp; mikrofon saat diminta.
            </p>
        </div>
    </div>
</div>
