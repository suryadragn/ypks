<?php

use yii\helpers\Html;
use yii\bootstrap4\ActiveForm;

/** @var yii\web\View $this */
/** @var common\models\Gallery $model */
?>

<div class="gallery-form p-3">

    <?php $form = ActiveForm::begin([
        'id' => 'gallery-form-ajax',
        'options' => ['enctype' => 'multipart/form-data'],
    ]); ?>

    <div class="form-group">
        <label for="gallery-batch-title">Judul</label>
        <input type="text" id="gallery-batch-title" name="title" class="form-control" placeholder="Judul untuk semua foto (kosongkan = pakai nama file)">
        <small class="form-text text-muted">Judul ini dipakai untuk semua foto yang diunggah sekaligus.</small>
    </div>

    <div class="card bg-light border-0 shadow-none mb-3">
        <div class="card-body p-3">
            <label class="control-label">Pilih Foto (bisa pilih banyak sekaligus)</label>
            <input type="file" id="gallery-images" name="images[]" class="form-control-file" accept="image/*" multiple required>
            <div id="image-gallery-preview" class="mt-3 d-flex flex-wrap gap-2"></div>
        </div>
    </div>

    <div class="modal-footer px-0 pb-0 pt-3">
        <?= Html::submitButton('<i class="fas fa-upload me-1"></i> Unggah Sekarang', ['class' => 'btn btn-success btn-block shadow-sm']) ?>
    </div>

    <?php ActiveForm::end(); ?>

</div>

<?php
$js = <<<JS
$('#gallery-images').on('change', function() {
    var files = this.files;
    var preview = $('#image-gallery-preview');
    preview.empty();

    if (!files || !files.length) {
        return;
    }

    preview.append('<div class="w-100 small text-muted mb-1">' + files.length + ' foto dipilih:</div>');

    $.each(files, function(i, file) {
        var reader = new FileReader();
        reader.onload = function(e) {
            preview.append('<img src="' + e.target.result + '" class="rounded border" style="width: 80px; height: 80px; object-fit: cover;">');
        };
        reader.readAsDataURL(file);
    });
});

$('#gallery-form-ajax').on('beforeSubmit', function(e) {
    var form = $(this);
    var formData = new FormData(this);
    var submitBtn = form.find('button[type="submit"]');

    submitBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Sedang Mengunggah...');

    $.ajax({
        url: form.attr('action'),
        type: 'POST',
        data: formData,
        contentType: false,
        processData: false,
        success: function(response) {
            if (response.success) {
                $('#modal').modal('hide');
                $.pjax.reload({container: '#pjax-container'});
                if (typeof toastr !== "undefined") toastr.success(response.message);
                else alert(response.message);
            } else {
                submitBtn.prop('disabled', false).html('<i class="fas fa-upload me-1"></i> Unggah Sekarang');
                if (typeof toastr !== "undefined") toastr.error(response.message);
                else alert(response.message);
            }
        },
        error: function() {
            submitBtn.prop('disabled', false).html('<i class="fas fa-upload me-1"></i> Unggah Sekarang');
            alert('Terjadi kesalahan server.');
        }
    });
    return false; // Hentikan pengiriman form standar
});
JS;
$this->registerJs($js);
?>
