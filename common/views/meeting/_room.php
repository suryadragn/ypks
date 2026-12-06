<?php

use common\components\JaasService;
use yii\helpers\Html;
use yii\helpers\Json;

/**
 * Ruang rapat JaaS layar penuh. Dipakai backend (moderator) dan frontend (tamu).
 *
 * @var yii\web\View $this
 * @var common\models\Meeting $model
 * @var string $jwt
 * @var string $displayName
 * @var string $leaveUrl  tujuan setelah keluar rapat
 * @var bool   $moderator true = boleh rekam lokal
 */

$moderator = !empty($moderator);

$this->title = $model->title;
$appId = JaasService::appId();

$this->registerJsFile('https://' . JaasService::DOMAIN . '/' . rawurlencode($appId) . '/external_api.js', [
    'position' => \yii\web\View::POS_HEAD,
]);

$options = [
    'roomName' => $appId . '/' . $model->room_name,
    'jwt' => $jwt,
    'lang' => 'id',
    'userInfo' => ['displayName' => $displayName],
    'configOverwrite' => [
        'subject' => $model->title,
        'prejoinPageEnabled' => true,
        'disableDeepLinking' => true,
        // Rekam lokal (gratis): file disimpan di komputer moderator lewat browser
        // (Chrome/Edge desktop). Tamu tidak diberi tombol rekam. Rekam cloud JaaS
        // (berbayar) tetap mati lewat klaim JWT features.recording = false.
        'localRecording' => [
            'disable' => !$moderator,
            'notifyAllParticipants' => true,
        ],
    ],
];
?>
<style>
    html, body { height: 100%; background: #111; }
    #jaas-container { position: fixed; inset: 0; }
    #jaas-error { color: #fff; font-family: sans-serif; padding: 2rem; text-align: center; }
</style>
<div id="jaas-container"></div>
<noscript><div id="jaas-error">Aktifkan JavaScript untuk mengikuti rapat.</div></noscript>

<?php
$domain = Json::htmlEncode(JaasService::DOMAIN);
$opts = Json::htmlEncode($options);
$leave = Json::htmlEncode($leaveUrl);
$this->registerJs(<<<JS
(function () {
    var box = document.getElementById('jaas-container');
    if (typeof JitsiMeetExternalAPI === 'undefined') {
        box.innerHTML = '<div id="jaas-error">Gagal memuat ruang rapat. Periksa koneksi internet lalu muat ulang halaman.</div>';
        return;
    }
    var opts = $opts;
    opts.parentNode = box;
    opts.width = '100%';
    opts.height = '100%';
    var api = new JitsiMeetExternalAPI($domain, opts);
    api.addListener('readyToClose', function () { window.location.href = $leave; });
})();
JS, \yii\web\View::POS_END);
