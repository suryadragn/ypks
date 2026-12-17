<?php

namespace common\components;

use Yii;
use yii\base\Exception;

/**
 * Google Meet lewat API resmi (OAuth 2.0 + Meet REST API v2), tanpa library tambahan.
 *
 * Alur:
 *  1. Admin klik "Login Google" di Konfigurasi Rapat Online → izin scope meetings.space.created.
 *  2. Refresh token disimpan di meeting_setting (akun Google One/AI Pro sebagai host rapat).
 *  3. Saat rapat dibuat/dimasuki, sistem membuat ruang Meet (spaces.create) dan menyimpan link-nya.
 *
 * Konfigurasi (.env): GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET.
 * Redirect URI yang didaftarkan di Google Cloud: <MEETING_PUBLIC_URL>/admin/meeting-config/callback
 */
class GoogleMeetService
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';
    private const SPACES_URL = 'https://meet.googleapis.com/v2/spaces';
    private const SCOPES = 'openid email https://www.googleapis.com/auth/meetings.space.created'
        . ' https://www.googleapis.com/auth/meetings.space.settings';
    private const SCOPE_SETTINGS = 'meetings.space.settings';

    /** Pesan kegagalan terakhir saat menyiapkan perekam (null bila berhasil). */
    public static $lastRecorderError;
    private const CACHE_ACCESS_TOKEN = 'google-meet-access-token';

    public static function clientId(): string
    {
        return (string) (Yii::$app->params['google.clientId'] ?? '');
    }

    private static function clientSecret(): string
    {
        return (string) (Yii::$app->params['google.clientSecret'] ?? '');
    }

    /** Client OAuth sudah diisi di .env. */
    public static function isConfigured(): bool
    {
        return self::clientId() !== '' && self::clientSecret() !== '';
    }

    /** Akun Google sudah dihubungkan (ada refresh token). */
    public static function isConnected(): bool
    {
        return self::isConfigured() && (string) MeetingConfig::get(MeetingConfig::KEY_GOOGLE_REFRESH_TOKEN, '') !== '';
    }

    public static function connectedEmail(): ?string
    {
        return MeetingConfig::get(MeetingConfig::KEY_GOOGLE_EMAIL);
    }

    public static function redirectUri(): string
    {
        return Yii::$app->params['meeting.publicBaseUrl'] . '/admin/meeting-config/callback';
    }

    public static function authUrl(string $state): string
    {
        return self::AUTH_URL . '?' . http_build_query([
            'client_id' => self::clientId(),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPES,
            'access_type' => 'offline',
            'prompt' => 'consent', // selalu minta refresh token baru
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);
    }

    /**
     * Tukar kode dari Google dengan token, lalu simpan refresh token + email akun.
     * @throws Exception
     */
    public static function connect(string $code): string
    {
        $res = self::request('POST', self::TOKEN_URL, [
            'code' => $code,
            'client_id' => self::clientId(),
            'client_secret' => self::clientSecret(),
            'redirect_uri' => self::redirectUri(),
            'grant_type' => 'authorization_code',
        ]);
        $refresh = (string) ($res['refresh_token'] ?? '');
        if ($refresh === '') {
            throw new Exception('Google tidak mengirim refresh token. Coba putuskan lalu login ulang.');
        }
        $scope = ' ' . (string) ($res['scope'] ?? '') . ' ';
        if (strpos($scope, 'meetings.space.created') === false) {
            throw new Exception('Izin membuat rapat Google Meet tidak dicentang saat login. Ulangi dan centang izinnya.');
        }

        $email = self::emailFromIdToken((string) ($res['id_token'] ?? ''));
        MeetingConfig::set(MeetingConfig::KEY_GOOGLE_REFRESH_TOKEN, $refresh);
        MeetingConfig::set(MeetingConfig::KEY_GOOGLE_EMAIL, $email);
        MeetingConfig::set(MeetingConfig::KEY_GOOGLE_CONNECTED_AT, (string) time());
        MeetingConfig::set(MeetingConfig::KEY_GOOGLE_SCOPE, trim($scope));

        if (!empty($res['access_token'])) {
            Yii::$app->cache->set(self::CACHE_ACCESS_TOKEN, $res['access_token'], max(60, (int) ($res['expires_in'] ?? 3600) - 120));
        }
        return $email;
    }

    /** Putuskan akun Google: cabut token di Google (bila bisa) dan hapus dari database. */
    public static function disconnect(): void
    {
        $refresh = (string) MeetingConfig::get(MeetingConfig::KEY_GOOGLE_REFRESH_TOKEN, '');
        if ($refresh !== '') {
            try {
                self::request('POST', self::REVOKE_URL, ['token' => $refresh]);
            } catch (\Throwable $e) {
                Yii::warning('Gagal mencabut token Google: ' . $e->getMessage(), __METHOD__);
            }
        }
        Yii::$app->cache->delete(self::CACHE_ACCESS_TOKEN);
        MeetingConfig::delete(MeetingConfig::KEY_GOOGLE_REFRESH_TOKEN);
        MeetingConfig::delete(MeetingConfig::KEY_GOOGLE_EMAIL);
        MeetingConfig::delete(MeetingConfig::KEY_GOOGLE_CONNECTED_AT);
        MeetingConfig::delete(MeetingConfig::KEY_GOOGLE_SCOPE);
        if (MeetingConfig::get(MeetingConfig::KEY_PROVIDER) === MeetingConfig::PROVIDER_MEET) {
            MeetingConfig::set(MeetingConfig::KEY_PROVIDER, MeetingConfig::PROVIDER_JAAS);
        }
    }

    /**
     * Buat ruang Google Meet baru. Mengembalikan link (https://meet.google.com/xxx-xxxx-xxx).
     * Dicoba dengan akses "terbuka" (tamu tidak perlu menunggu disetujui) dan, bila diaktifkan di
     * Konfigurasi, rekam otomatis. Bila akun menolak pengaturan itu, dicoba bertahap sampai
     * pengaturan bawaan akun.
     * @throws Exception
     */
    public static function createSpace(?string $recorderEmail = null): string
    {
        $token = self::accessToken();
        $configs = [];
        if (MeetingConfig::meetAutoRecord() || $recorderEmail) {
            $configs[] = ['config' => [
                'accessType' => 'OPEN',
                'artifactConfig' => ['recordingConfig' => ['autoRecordingGeneration' => 'ON']],
            ]];
        }
        $configs[] = ['config' => ['accessType' => 'OPEN']];
        $configs[] = new \stdClass();

        $res = null;
        foreach ($configs as $i => $body) {
            try {
                $res = self::request('POST', self::SPACES_URL, $body, $token, true);
                break;
            } catch (Exception $e) {
                if ($i === count($configs) - 1) {
                    throw $e;
                }
                Yii::warning('spaces.create gagal (percobaan ' . ($i + 1) . '), coba pengaturan lebih sederhana: ' . $e->getMessage(), __METHOD__);
            }
        }
        $uri = (string) ($res['meetingUri'] ?? '');
        if ($uri === '') {
            throw new Exception('Google Meet tidak mengembalikan link rapat.');
        }
        self::$lastRecorderError = null;
        if ($recorderEmail) {
            self::addCohost((string) ($res['name'] ?? ''), $recorderEmail, $token);
        }
        return $uri;
    }

    /** Izin mengatur co-host sudah diberikan saat login Google. */
    public static function canManageCohosts(): bool
    {
        return strpos(' ' . (string) MeetingConfig::get(MeetingConfig::KEY_GOOGLE_SCOPE, '') . ' ', self::SCOPE_SETTINGS) !== false;
    }

    /**
     * Siapkan perekam untuk ruang Meet yang sudah ada (mis. rapat diedit dan email perekam diisi):
     * nyalakan rekam otomatis lalu jadikan email itu co-host. Kegagalan dicatat di $lastRecorderError.
     */
    public static function setupRecorder(string $meetUrl, string $email): void
    {
        self::$lastRecorderError = null;
        try {
            $token = self::accessToken();
            $code = trim((string) parse_url($meetUrl, PHP_URL_PATH), '/');
            $space = self::request('GET', self::SPACES_URL . '/' . rawurlencode($code), [], $token, true);
            $name = (string) ($space['name'] ?? '');
            self::request('PATCH', 'https://meet.googleapis.com/v2/' . $name
                . '?updateMask=config.artifactConfig.recordingConfig.autoRecordingGeneration',
                ['config' => ['artifactConfig' => ['recordingConfig' => ['autoRecordingGeneration' => 'ON']]]], $token, true);
            self::addCohost($name, $email, $token);
        } catch (Exception $e) {
            Yii::warning('Gagal menyiapkan perekam: ' . $e->getMessage(), __METHOD__);
            self::$lastRecorderError = 'Rekam otomatis belum bisa disiapkan: ' . $e->getMessage();
        }
    }

    /** Jadikan email co-host ruang Meet (spaces.members). Sudah terdaftar = dianggap berhasil. */
    private static function addCohost(string $spaceName, string $email, string $token): void
    {
        if ($spaceName === '') {
            return;
        }
        try {
            self::request('POST', 'https://meet.googleapis.com/v2/' . $spaceName . '/members',
                ['email' => $email, 'role' => 'COHOST'], $token, true);
        } catch (Exception $e) {
            if (strpos($e->getMessage(), 'Google API 409') === 0) {
                return;
            }
            Yii::warning('Gagal menambah co-host ' . $email . ': ' . $e->getMessage(), __METHOD__);
            self::$lastRecorderError = 'Email perekam ' . $email . ' belum bisa dijadikan co-host: ' . $e->getMessage();
        }
    }

    /** @throws Exception */
    private static function accessToken(): string
    {
        $cached = Yii::$app->cache->get(self::CACHE_ACCESS_TOKEN);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $refresh = (string) MeetingConfig::get(MeetingConfig::KEY_GOOGLE_REFRESH_TOKEN, '');
        if ($refresh === '' || !self::isConfigured()) {
            throw new Exception('Akun Google belum dihubungkan di Konfigurasi Rapat Online.');
        }
        $res = self::request('POST', self::TOKEN_URL, [
            'client_id' => self::clientId(),
            'client_secret' => self::clientSecret(),
            'refresh_token' => $refresh,
            'grant_type' => 'refresh_token',
        ]);
        $token = (string) ($res['access_token'] ?? '');
        if ($token === '') {
            throw new Exception('Gagal memperbarui akses Google. Login ulang di Konfigurasi Rapat Online.');
        }
        Yii::$app->cache->set(self::CACHE_ACCESS_TOKEN, $token, max(60, (int) ($res['expires_in'] ?? 3600) - 120));
        return $token;
    }

    private static function emailFromIdToken(string $idToken): string
    {
        // id_token diterima langsung dari endpoint token Google lewat HTTPS, cukup dibaca isinya.
        $parts = explode('.', $idToken);
        if (count($parts) < 2) {
            return '';
        }
        $payload = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true);
        return is_array($payload) ? (string) ($payload['email'] ?? '') : '';
    }

    /**
     * @param array|object $body
     * @throws Exception
     */
    private static function request(string $method, string $url, $body, ?string $bearer = null, bool $json = false): array
    {
        $headers = ['Accept: application/json'];
        if ($bearer !== null) {
            $headers[] = 'Authorization: Bearer ' . $bearer;
        }
        if ($json) {
            $headers[] = 'Content-Type: application/json';
            $payload = json_encode($body);
        } else {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $payload = http_build_query((array) $body);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        if ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new Exception('Tidak bisa menghubungi Google: ' . $err);
        }
        $data = json_decode((string) $raw, true);
        if ($status >= 400) {
            $error = is_array($data) ? ($data['error'] ?? null) : null;
            if (is_array($error)) {          // Meet API: {"error": {"message": ...}}
                $msg = (string) ($error['message'] ?? $raw);
            } elseif (is_string($error)) {   // OAuth: {"error": "...", "error_description": ...}
                $msg = (string) ($data['error_description'] ?? $error);
            } else {
                $msg = (string) $raw;
            }
            if ($status === 400 && is_array($data) && ($data['error'] ?? '') === 'invalid_grant') {
                $msg = 'Izin Google sudah tidak berlaku (dicabut atau kedaluwarsa). Login ulang di Konfigurasi Rapat Online.';
            }
            throw new Exception('Google API ' . $status . ': ' . mb_substr($msg, 0, 300));
        }
        return is_array($data) ? $data : [];
    }
}
