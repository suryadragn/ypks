<?php

use yii\helpers\Url;

/** @var yii\web\View $this */
/** @var common\models\Meeting $model */
/** @var string $jwt */
/** @var string $displayName */

echo $this->render('@common/views/meeting/_room', [
    'model' => $model,
    'jwt' => $jwt,
    'displayName' => $displayName,
    'leaveUrl' => Url::to(['view', 'id' => $model->id]),
    'moderator' => true,
]);
