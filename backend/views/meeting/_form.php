<?php

use yii\bootstrap4\ActiveForm;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var common\models\Meeting $model */

$toInput = static function ($value) {
    return $value ? substr(str_replace(' ', 'T', $value), 0, 16) : '';
};
?>
<div class="card card-primary card-outline shadow-sm">
    <div class="card-body">
        <?php $form = ActiveForm::begin(); ?>

        <?= $form->field($model, 'title')->textInput(['maxlength' => true, 'placeholder' => 'Contoh: Rapat Pengurus Bulanan']) ?>

        <div class="row">
            <div class="col-md-6">
                <?= $form->field($model, 'start_at')->input('datetime-local', ['value' => $toInput($model->start_at)]) ?>
            </div>
            <div class="col-md-6">
                <?= $form->field($model, 'end_at')->input('datetime-local', ['value' => $toInput($model->end_at)]) ?>
            </div>
        </div>
        <small class="text-muted d-block mb-3">Waktu dalam <?= Html::encode(Yii::$app->params['meeting.timezone']) ?>. Tamu bisa masuk <?= (int) Yii::$app->params['meeting.openBeforeMinutes'] ?> menit sebelum mulai.</small>

        <?= $form->field($model, 'description')->textarea(['rows' => 4, 'placeholder' => 'Agenda rapat (opsional)']) ?>

        <?= $form->field($model, 'allow_guest')->checkbox() ?>

        <?= $form->field($model, 'fallback_url')->textInput([
            'maxlength' => true,
            'placeholder' => 'https://meet.google.com/xxx-xxxx-xxx (opsional)',
        ])->hint('Ditampilkan ke peserta kalau kuota rapat online bulan ini sudah penuh.') ?>

        <div class="d-flex justify-content-between mt-4">
            <?= Html::a('<i class="fas fa-arrow-left mr-1"></i> Kembali', ['index'], ['class' => 'btn btn-secondary']) ?>
            <?= Html::submitButton('<i class="fas fa-save mr-1"></i> Simpan', ['class' => 'btn btn-primary']) ?>
        </div>

        <?php ActiveForm::end(); ?>
    </div>
</div>
