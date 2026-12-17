<?php

namespace backend\controllers;

use common\components\JaasService;
use common\components\MeetingConfig;
use common\models\JaasUsage;
use common\models\Meeting;
use common\models\User;
use Yii;
use yii\data\ActiveDataProvider;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\helpers\Url;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * Rapat Online (JaaS): jadwal rapat, link undangan tamu, masuk sebagai moderator.
 */
class MeetingController extends Controller
{
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    // Gabung lewat link undangan (/r/<kode>) cukup punya akun aktif.
                    [
                        'allow' => true,
                        'actions' => ['join-invite'],
                        'roles' => ['@'],
                    ],
                    [
                        'allow' => true,
                        'roles' => ['@'],
                        'matchCallback' => function () {
                            /** @var User $user */
                            $user = Yii::$app->user->identity;
                            return $user->canAccess(User::PERM_MEETING);
                        },
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => ['delete' => ['POST']],
            ],
        ];
    }

    public function actionIndex()
    {
        $dataProvider = new ActiveDataProvider([
            'query' => Meeting::find(),
            'sort' => ['defaultOrder' => ['start_at' => SORT_DESC]],
            'pagination' => ['pageSize' => 20],
        ]);

        return $this->render('index', [
            'dataProvider' => $dataProvider,
            'used' => JaasService::usedThisMonth(),
            'limit' => JaasService::mauLimit(),
            'configured' => JaasService::isConfigured(),
            'provider' => MeetingConfig::provider(),
        ]);
    }

    public function actionView($id)
    {
        $model = $this->findModel($id);
        $participants = JaasUsage::find()
            ->where(['meeting_id' => $model->id])
            ->orderBy(['created_at' => SORT_ASC])
            ->all();

        return $this->render('view', [
            'model' => $model,
            'participants' => $participants,
            'used' => JaasService::usedThisMonth(),
            'limit' => JaasService::mauLimit(),
            'provider' => MeetingConfig::provider(),
        ]);
    }

    public function actionCreate()
    {
        $model = new Meeting(['allow_guest' => true]);

        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Rapat berhasil dibuat. Bagikan link undangan ke peserta.');
            $this->prepareMeet($model);
            return $this->redirect(['view', 'id' => $model->id]);
        }

        return $this->render('create', ['model' => $model]);
    }

    public function actionUpdate($id)
    {
        $model = $this->findModel($id);

        $oldRecorder = $model->recorder_email;
        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Rapat berhasil diperbarui.');
            $this->prepareMeet($model, $oldRecorder);
            return $this->redirect(['view', 'id' => $model->id]);
        }

        return $this->render('update', ['model' => $model]);
    }

    public function actionDelete($id)
    {
        $this->findModel($id)->delete();
        Yii::$app->session->setFlash('success', 'Rapat berhasil dihapus.');
        return $this->redirect(['index']);
    }

    /** Buat kode undangan baru (link lama otomatis tidak berlaku). */
    public function actionResetInvite($id)
    {
        if (!$this->request->isPost) {
            return $this->redirect(['view', 'id' => $id]);
        }
        $model = $this->findModel($id);
        $model->invite_code = Meeting::generateCode();
        $model->save(false, ['invite_code', 'updated_at']);
        Yii::$app->session->setFlash('success', 'Link undangan baru dibuat. Link lama sudah tidak berlaku.');
        return $this->redirect(['view', 'id' => $model->id]);
    }

    /** Masuk room sebagai moderator. */
    public function actionJoin($id)
    {
        $model = $this->findModel($id);

        if (MeetingConfig::isMeet()) {
            /** @var User $user */
            $user = Yii::$app->user->identity;
            return $this->redirectToMeet($model, $user, ['view', 'id' => $model->id]);
        }

        if (!JaasService::isConfigured()) {
            Yii::$app->session->setFlash('error', 'JaaS belum dikonfigurasi di server (.env). Hubungi admin sistem.');
            return $this->redirect(['view', 'id' => $model->id]);
        }

        /** @var User $user */
        $user = Yii::$app->user->identity;
        $name = $user->username;
        $userKey = JaasService::keyForDevice();

        if (!JaasService::claimSlot($userKey, $name, $model->id, (int) $user->id)) {
            Yii::$app->session->setFlash('error', 'Kuota rapat online bulan ini sudah penuh (' . JaasService::mauLimit() . ' perangkat). '
                . 'Ganti layanan ke Google Meet di menu Konfigurasi Rapat Online.');
            return $this->redirect(['view', 'id' => $model->id]);
        }

        $jwt = JaasService::createToken(
            $model,
            $userKey,
            $name,
            (string) ($user->email ?? ''),
            true,
            JaasService::tokenExpiry($model)
        );

        $this->layout = 'blank';
        return $this->render('join', [
            'model' => $model,
            'jwt' => $jwt,
            'displayName' => $name,
        ]);
    }

    /**
     * "Gabung dengan Akun" dari halaman tamu /r/<kode>: masuk rapat memakai akun yapendikra.
     * Belum login → AccessControl mengarahkan ke login lalu kembali ke sini.
     * Pemegang izin Rapat Online masuk sebagai moderator, akun lain sebagai peserta.
     */
    public function actionJoinInvite($code)
    {
        $model = Meeting::findOne(['invite_code' => (string) $code, 'allow_guest' => true]);
        if ($model === null) {
            throw new NotFoundHttpException('Link undangan tidak ditemukan atau sudah tidak berlaku.');
        }

        // Status belum/sudah selesai atau JaaS belum siap: halaman tamu yang menampilkan pesannya.
        if ($model->getStatus() !== Meeting::STATUS_OPEN || (!MeetingConfig::isMeet() && !JaasService::isConfigured())) {
            return $this->redirect($model->getInviteUrl());
        }

        /** @var User $user */
        $user = Yii::$app->user->identity;
        if (MeetingConfig::isMeet()) {
            return $this->redirectToMeet($model, $user, $model->getInviteUrl());
        }

        $name = $user->username;
        $userKey = JaasService::keyForDevice();
        $isModerator = $user->canAccess(User::PERM_MEETING);

        if (!JaasService::claimSlot($userKey, $name, $model->id, (int) $user->id)) {
            return $this->redirect($model->getInviteUrl() . '?penuh=1');
        }

        $jwt = JaasService::createToken(
            $model,
            $userKey,
            $name,
            (string) ($user->email ?? ''),
            $isModerator,
            JaasService::tokenExpiry($model)
        );

        $this->layout = 'blank';
        return $this->render('@common/views/meeting/_room', [
            'model' => $model,
            'jwt' => $jwt,
            'displayName' => $name,
            'leaveUrl' => $isModerator ? Url::to(['view', 'id' => $model->id]) : $model->getInviteUrl(),
            'moderator' => $isModerator,
        ]);
    }

    /** Mode Google Meet: siapkan link Meet sejak rapat dibuat/diubah (gagal = dicoba lagi saat masuk). */
    private function prepareMeet(Meeting $model, ?string $oldRecorder = null): void
    {
        if (!MeetingConfig::isMeet()) {
            return;
        }
        try {
            $hadUrl = !empty($model->meet_url);
            \common\components\GoogleMeetService::$lastRecorderError = null;
            $url = $model->ensureMeetUrl();
            // Ruang lama: siapkan perekam bila email perekam baru diisi/diganti.
            if ($hadUrl && MeetingConfig::recordingEnabled() && $model->recorder_email && $model->recorder_email !== $oldRecorder) {
                \common\components\GoogleMeetService::setupRecorder($url, $model->recorder_email);
            }
            if (\common\components\GoogleMeetService::$lastRecorderError) {
                Yii::$app->session->setFlash('warning', \common\components\GoogleMeetService::$lastRecorderError);
            }
        } catch (\Throwable $e) {
            Yii::error('Gagal membuat link Google Meet: ' . $e->getMessage(), __METHOD__);
            Yii::$app->session->setFlash('warning', 'Link Google Meet belum bisa dibuat: ' . $e->getMessage());
        }
    }

    /**
     * Mode Google Meet: catat peserta lalu arahkan ke link Meet.
     * @param array|string $backUrl tujuan bila link Meet gagal dibuat
     */
    private function redirectToMeet(Meeting $model, User $user, $backUrl)
    {
        try {
            $url = $model->ensureMeetUrl();
        } catch (\Throwable $e) {
            Yii::error('Gagal membuat link Google Meet: ' . $e->getMessage(), __METHOD__);
            if (is_array($backUrl)) {
                Yii::$app->session->setFlash('error', 'Link Google Meet belum bisa dibuat: ' . $e->getMessage());
                return $this->redirect($backUrl);
            }
            throw new \yii\web\ServerErrorHttpException('Ruang rapat online sedang tidak tersedia. Hubungi panitia rapat.');
        }
        JaasService::recordMeetParticipant((int) $model->id, (string) $user->username, (int) $user->id);
        return $this->redirect($url);
    }

    protected function findModel($id): Meeting
    {
        if (($model = Meeting::findOne((int) $id)) !== null) {
            return $model;
        }
        throw new NotFoundHttpException('Rapat tidak ditemukan.');
    }
}
