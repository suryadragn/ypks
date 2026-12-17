<?php

namespace backend\controllers;

use common\components\JaasService;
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
            'accountKeys' => JaasService::accountKeys(),
            'used' => JaasService::usedThisMonth(),
            'limit' => JaasService::mauLimit(),
        ]);
    }

    public function actionCreate()
    {
        $model = new Meeting(['allow_guest' => true]);

        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Rapat berhasil dibuat. Bagikan link undangan ke peserta.');
            return $this->redirect(['view', 'id' => $model->id]);
        }

        return $this->render('create', ['model' => $model]);
    }

    public function actionUpdate($id)
    {
        $model = $this->findModel($id);

        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Rapat berhasil diperbarui.');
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

        if (!JaasService::isConfigured()) {
            Yii::$app->session->setFlash('error', 'JaaS belum dikonfigurasi di server (.env). Hubungi admin sistem.');
            return $this->redirect(['view', 'id' => $model->id]);
        }

        /** @var User $user */
        $user = Yii::$app->user->identity;
        $name = $user->username;
        $userKey = JaasService::keyForAccount($user);

        if (!JaasService::claimSlot($userKey, $name, $model->id)) {
            Yii::$app->session->setFlash('error', 'Kuota rapat online bulan ini sudah penuh (' . JaasService::mauLimit() . ' perangkat). '
                . ($model->fallback_url ? 'Gunakan link cadangan rapat ini.' : 'Isi link cadangan (Google Meet) pada rapat ini.'));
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
        if ($model->getStatus() !== Meeting::STATUS_OPEN || !JaasService::isConfigured()) {
            return $this->redirect($model->getInviteUrl());
        }

        /** @var User $user */
        $user = Yii::$app->user->identity;
        $name = $user->username;
        $userKey = JaasService::keyForAccount($user);
        $isModerator = $user->canAccess(User::PERM_MEETING);

        if (!JaasService::claimSlot($userKey, $name, $model->id)) {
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

    protected function findModel($id): Meeting
    {
        if (($model = Meeting::findOne((int) $id)) !== null) {
            return $model;
        }
        throw new NotFoundHttpException('Rapat tidak ditemukan.');
    }
}
