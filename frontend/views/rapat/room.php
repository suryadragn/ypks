<?php

/** @var yii\web\View $this */
/** @var common\models\Meeting $meeting */
/** @var string $jwt */
/** @var string $displayName */

$this->registerMetaTag(['name' => 'robots', 'content' => 'noindex, nofollow']);

echo $this->render('@common/views/meeting/_room', [
    'model' => $meeting,
    'jwt' => $jwt,
    'displayName' => $displayName,
    'leaveUrl' => '/',
    'moderator' => false,
]);
