<?php

use yii\helpers\Html;

foreach (['success' => 'success', 'error' => 'danger', 'warning' => 'warning'] as $key => $class) {
    if (Yii::$app->session->hasFlash($key)) {
        echo Html::tag('div', Html::encode(Yii::$app->session->getFlash($key)), ['class' => "alert alert-$class shadow-sm"]);
    }
}
