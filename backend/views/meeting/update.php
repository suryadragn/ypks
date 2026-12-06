<?php

/** @var yii\web\View $this */
/** @var common\models\Meeting $model */

$this->title = 'Edit Rapat: ' . $model->title;
$this->params['breadcrumbs'][] = ['label' => 'Rapat Online', 'url' => ['index']];
$this->params['breadcrumbs'][] = ['label' => $model->title, 'url' => ['view', 'id' => $model->id]];
$this->params['breadcrumbs'][] = 'Edit';

echo $this->render('_flash');
echo $this->render('_form', ['model' => $model]);
