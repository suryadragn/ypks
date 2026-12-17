<?php

namespace backend\controllers;

use common\components\GoogleMeetService;
use common\components\JaasService;
use common\components\MeetingConfig;
use common\models\User;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\Controller;

/**
 * Konfigurasi Rapat Online: pilih layanan (JaaS / Google Meet) dan hubungkan akun Google.
 */
class MeetingConfigController extends Controller
{
    private const SESSION_STATE = 'meeting-google-oauth-state';

    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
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
                'actions' => ['disconnect' => ['POST']],
            ],
        ];
    }

    public function actionIndex()
    {
        if ($this->request->isPost && $this->request->post('form') === 'recording' && MeetingConfig::recordingEnabled()) {
            $folder = trim((string) $this->request->post('recording_folder', ''));
            if ($folder !== '' && !MeetingConfig::isValidRecordingFolderUrl($folder)) {
                Yii::$app->session->setFlash('error', 'Link folder rekaman harus link Google Drive (https://drive.google.com/...).');
            } else {
                MeetingConfig::set(MeetingConfig::KEY_MEET_AUTO_RECORD, $this->request->post('auto_record') ? '1' : '0');
                MeetingConfig::set(MeetingConfig::KEY_MEET_RECORDING_FOLDER, $folder !== '' ? $folder : null);
                Yii::$app->session->setFlash('success', 'Pengaturan rekaman disimpan. Rekam otomatis berlaku untuk rapat yang dibuat setelah ini.');
            }
            return $this->redirect(['index']);
        }

        if ($this->request->isPost) {
            $provider = (string) $this->request->post('provider');
            if (!array_key_exists($provider, MeetingConfig::providers())) {
                Yii::$app->session->setFlash('error', 'Pilihan layanan tidak dikenal.');
            } elseif ($provider === MeetingConfig::PROVIDER_MEET && !GoogleMeetService::isConnected()) {
                Yii::$app->session->setFlash('error', 'Hubungkan akun Google dulu sebelum memilih Google Meet.');
            } else {
                MeetingConfig::set(MeetingConfig::KEY_PROVIDER, $provider);
                Yii::$app->session->setFlash('success', 'Layanan rapat online sekarang: ' . MeetingConfig::providers()[$provider] . '.');
            }
            return $this->redirect(['index']);
        }

        return $this->render('index', [
            'provider' => MeetingConfig::provider(),
            'googleConfigured' => GoogleMeetService::isConfigured(),
            'googleConnected' => GoogleMeetService::isConnected(),
            'googleEmail' => GoogleMeetService::connectedEmail(),
            'googleConnectedAt' => (int) MeetingConfig::get(MeetingConfig::KEY_GOOGLE_CONNECTED_AT, '0'),
            'redirectUri' => GoogleMeetService::redirectUri(),
            'jaasConfigured' => JaasService::isConfigured(),
            'used' => JaasService::usedThisMonth(),
            'limit' => JaasService::mauLimit(),
            'recordingEnabled' => MeetingConfig::recordingEnabled(),
            'autoRecord' => MeetingConfig::meetAutoRecord(),
            'recordingFolder' => MeetingConfig::recordingFolderUrl(),
            'canManageCohosts' => GoogleMeetService::canManageCohosts(),
        ]);
    }

    /** Arahkan ke halaman login Google. Dijalankan di host rapat supaya callback memakai sesi yang sama. */
    public function actionConnect()
    {
        if (!GoogleMeetService::isConfigured()) {
            Yii::$app->session->setFlash('error', 'GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET belum diisi di server.');
            return $this->redirect(['index']);
        }
        $callbackHost = strtolower((string) parse_url(GoogleMeetService::redirectUri(), PHP_URL_HOST));
        if (strtolower((string) $this->request->hostName) !== $callbackHost) {
            return $this->redirect(Yii::$app->params['meeting.publicBaseUrl'] . '/admin/meeting-config/connect');
        }

        $state = Yii::$app->security->generateRandomString(32);
        Yii::$app->session->set(self::SESSION_STATE, $state);
        return $this->redirect(GoogleMeetService::authUrl($state));
    }

    public function actionCallback()
    {
        $expected = (string) Yii::$app->session->get(self::SESSION_STATE, '');
        Yii::$app->session->remove(self::SESSION_STATE);
        $state = (string) $this->request->get('state', '');

        if ($this->request->get('error')) {
            Yii::$app->session->setFlash('error', 'Login Google dibatalkan (' . $this->request->get('error') . ').');
        } elseif ($expected === '' || !hash_equals($expected, $state)) {
            Yii::$app->session->setFlash('error', 'Sesi login Google tidak cocok. Ulangi dari tombol Login Google.');
        } else {
            try {
                $email = GoogleMeetService::connect((string) $this->request->get('code', ''));
                Yii::$app->session->setFlash('success', 'Akun Google ' . ($email ?: '') . ' terhubung. Sekarang Google Meet bisa dipilih.');
            } catch (\Throwable $e) {
                Yii::error('Login Google gagal: ' . $e->getMessage(), __METHOD__);
                Yii::$app->session->setFlash('error', 'Login Google gagal: ' . $e->getMessage());
            }
        }
        return $this->redirect(['index']);
    }

    public function actionDisconnect()
    {
        GoogleMeetService::disconnect();
        Yii::$app->session->setFlash('success', 'Akun Google diputus. Layanan rapat kembali ke JaaS.');
        return $this->redirect(['index']);
    }
}
