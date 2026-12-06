<?php

/** @var yii\web\View $this */
/** @var common\models\Meeting $model */

$this->title = 'Buat Rapat';
$this->params['breadcrumbs'][] = ['label' => 'Rapat Online', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;

echo $this->render('_flash');
echo $this->render('_form', ['model' => $model]);
