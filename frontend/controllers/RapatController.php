<?php

namespace frontend\controllers;

use common\components\JaasService;
use common\components\MeetingConfig;
use common\models\JaasUsage;
use common\models\Meeting;
use frontend\models\MeetingGuestForm;
use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * Halaman tamu rapat online: /r/<kode undangan>
 */
class RapatController extends Controller
{
    /** Maksimal browser tamu BARU per IP per hari (cegah kuota dihabiskan dengan ganti browser/incognito). */
    private const MAX_NEW_GUESTS_PER_IP_PER_DAY = 5;

    public function actionJoin($code)
    {
        $meeting = Meeting::findOne(['invite_code' => (string) $code, 'allow_guest' => true]);
        if ($meeting === null) {
            throw new NotFoundHttpException('Link undangan tidak ditemukan atau sudah tidak berlaku.');
        }

        $status = $meeting->getStatus();
        if ($status !== Meeting::STATUS_OPEN) {
            return $this->render('status', ['meeting' => $meeting, 'status' => $status]);
        }

        if (MeetingConfig::isMeet()) {
            return $this->joinMeet($meeting);
        }

        if (!JaasService::isConfigured()) {
            return $this->render('full', ['meeting' => $meeting, 'reason' => 'config']);
        }

        // Kembali dari "Gabung dengan Akun" (/admin/meeting/join-invite) saat kuota penuh.
        if ($this->request->isGet && $this->request->get('penuh')) {
            return $this->render('full', ['meeting' => $meeting, 'reason' => 'quota']);
        }

        $form = new MeetingGuestForm();
        if (!($this->request->isPost && $form->load($this->request->post()) && $form->validate())) {
            return $this->render('form', ['meeting' => $meeting, 'form' => $form]);
        }

        $userKey = JaasService::keyForDevice();
        $isNew = !JaasUsage::find()->where(['period' => JaasService::currentPeriod(), 'user_key' => $userKey])->exists();

        if ($isNew && !$this->allowNewGuestFromIp()) {
            $form->addError('name', 'Terlalu banyak pendaftaran tamu baru dari jaringan ini hari ini. Hubungi panitia rapat.');
            return $this->render('form', ['meeting' => $meeting, 'form' => $form]);
        }

        if (!JaasService::claimSlot($userKey, $form->name, $meeting->id)) {
            return $this->render('full', ['meeting' => $meeting, 'reason' => 'quota']);
        }

        $jwt = JaasService::createToken(
            $meeting,
            $userKey,
            $form->name,
            '',
            false,
            JaasService::tokenExpiry($meeting)
        );

        $this->layout = 'blank';
        return $this->render('room', [
            'meeting' => $meeting,
            'jwt' => $jwt,
            'displayName' => $form->name,
        ]);
    }

    /** Mode Google Meet: tamu cukup isi nama, dicatat, lalu diarahkan ke link Meet. */
    private function joinMeet(Meeting $meeting)
    {
        $form = new MeetingGuestForm();
        if (!($this->request->isPost && $form->load($this->request->post()) && $form->validate())) {
            return $this->render('form', ['meeting' => $meeting, 'form' => $form, 'meetMode' => true]);
        }

        try {
            $url = $meeting->ensureMeetUrl();
        } catch (\Throwable $e) {
            Yii::error('Gagal membuat link Google Meet: ' . $e->getMessage(), __METHOD__);
            return $this->render('full', ['meeting' => $meeting, 'reason' => 'config']);
        }

        JaasService::recordMeetParticipant((int) $meeting->id, $form->name);
        return $this->redirect($url);
    }

    private function allowNewGuestFromIp(): bool
    {
        $ip = (string) $this->request->userIP;
        $key = ['meeting-new-guest', $ip, gmdate('Y-m-d')];
        $count = (int) Yii::$app->cache->get($key);
        if ($count >= self::MAX_NEW_GUESTS_PER_IP_PER_DAY) {
            return false;
        }
        Yii::$app->cache->set($key, $count + 1, 86400);
        return true;
    }
}
