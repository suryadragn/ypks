<?php

namespace common\components;

use common\models\JaasUsage;
use common\models\Meeting;
use Yii;
use yii\base\InvalidConfigException;
use yii\db\IntegrityException;

/**
 * Integrasi JaaS (Jitsi as a Service by 8x8):
 *  - membuat token JWT (RS256) untuk masuk room,
 *  - mengunci kuota pengguna unik per bulan agar tidak lewat paket gratis.
 *
 * JaaS menghitung MAU per perangkat/browser (penanda di local storage), bukan per akun:
 * satu orang yang masuk dari laptop dan HP terhitung 2. Karena itu kuota di sini juga dicatat
 * per (identitas, browser) memakai cookie penanda browser yang tahan lama.
 *
 * Konfigurasi di common/config/params.php (nilai dari .env):
 *  JAAS_APP_ID, JAAS_API_KEY_ID, JAAS_PRIVATE_KEY_PATH, JAAS_MAU_LIMIT.
 */
class JaasService
{
    public const DOMAIN = '8x8.vc';

    public static function appId(): string
    {
        return (string) (Yii::$app->params['jaas.appId'] ?? '');
    }

    public static function mauLimit(): int
    {
        return max(0, (int) (Yii::$app->params['jaas.mauLimit'] ?? 20));
    }

    public static function isConfigured(): bool
    {
        $path = (string) (Yii::$app->params['jaas.privateKeyPath'] ?? '');
        return self::appId() !== ''
            && (string) (Yii::$app->params['jaas.apiKeyId'] ?? '') !== ''
            && $path !== '' && is_readable(Yii::getAlias($path));
    }

    /** Periode MAU, dihitung per bulan kalender UTC. */
    public static function currentPeriod(): string
    {
        return gmdate('Y-m');
    }

    public static function usedThisMonth(): int
    {
        return (int) JaasUsage::find()
            ->where(['period' => self::currentPeriod()])
            ->andWhere(['not like', 'user_key', self::MEET_PREFIX . '%', false])
            ->count();
    }

    public const DEVICE_COOKIE = 'ypks_rapat_perangkat';
    private const DEVICE_COOKIE_DAYS = 400;

    /**
     * Penanda browser (32 heksa) dari cookie; dibuat baru bila belum ada/tidak valid.
     * Cookie mentah (bukan cookie Yii) supaya terbaca sama oleh frontend (/r/...) dan backend (/admin).
     */
    public static function deviceId(): string
    {
        $id = (string) ($_COOKIE[self::DEVICE_COOKIE] ?? '');
        if (preg_match('/^[a-f0-9]{32}$/', $id)) {
            return $id;
        }
        $id = bin2hex(random_bytes(16));
        $request = Yii::$app->request;
        $secure = ($request instanceof \yii\web\Request && $request->isSecureConnection)
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        if (!headers_sent()) {
            setcookie(self::DEVICE_COOKIE, $id, [
                'expires' => time() + self::DEVICE_COOKIE_DAYS * 86400,
                'path' => '/',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        $_COOKIE[self::DEVICE_COOKIE] = $id;
        return $id;
    }

    /**
     * Kunci kuota: per browser/perangkat saja, sama seperti JaaS menghitung MAU.
     * Masuk lewat akun maupun form umum dari browser yang sama = 1 kunci.
     */
    public static function keyForDevice(): string
    {
        return 'd:' . substr(self::deviceId(), 0, 24);
    }

    /** Awalan baris peserta Google Meet di jaas_usage (tidak dihitung kuota JaaS). */
    public const MEET_PREFIX = 'm:';

    /**
     * Catat peserta rapat Google Meet di daftar "Peserta tercatat" (tanpa kuota).
     * Satu baris per rapat per nama per browser per bulan.
     */
    public static function recordMeetParticipant(int $meetingId, string $displayName, ?int $userId = null): void
    {
        $who = $userId !== null ? 'u' . $userId : substr(hash('sha256', mb_strtolower(trim($displayName))), 0, 16);
        $key = self::MEET_PREFIX . $meetingId . ':' . $who . ':' . substr(self::deviceId(), 0, 12);
        try {
            $exists = JaasUsage::find()->where(['period' => self::currentPeriod(), 'user_key' => $key])->exists();
            if (!$exists) {
                (new JaasUsage([
                    'period' => self::currentPeriod(),
                    'user_key' => mb_substr($key, 0, 80),
                    'display_name' => mb_substr($displayName, 0, 150),
                    'meeting_id' => $meetingId,
                    'user_id' => $userId,
                    'created_at' => time(),
                ]))->save(false);
            }
        } catch (\Throwable $e) {
            Yii::warning('Gagal mencatat peserta Meet: ' . $e->getMessage(), __METHOD__);
        }
    }

    /**
     * Klaim satu slot kuota bulan ini untuk $userKey.
     * Mengembalikan true bila kunci ini (identitas + browser) sudah tercatat bulan ini atau slot masih tersedia.
     */
    public static function claimSlot(string $userKey, string $displayName, ?int $meetingId, ?int $userId = null): bool
    {
        $period = self::currentPeriod();
        $db = JaasUsage::getDb();
        $tx = $db->beginTransaction();
        try {
            $existing = JaasUsage::find()->where(['period' => $period, 'user_key' => $userKey])->one();
            if ($existing !== null) {
                // Browser yang sama dipakai login akun: tandai sebagai pengurus.
                if ($userId !== null && $existing->user_id === null) {
                    $existing->updateAttributes(['user_id' => $userId]);
                }
                $tx->commit();
                return true;
            }

            // Kunci baris periode ini supaya dua orang yang masuk bersamaan tidak sama-sama lolos.
            $sql = 'SELECT id FROM ' . $db->quoteTableName(JaasUsage::tableName())
                . " WHERE period = :p AND user_key NOT LIKE '" . self::MEET_PREFIX . "%'";
            if (in_array($db->driverName, ['mysql', 'pgsql'], true)) {
                $sql .= ' FOR UPDATE';
            }
            $used = count($db->createCommand($sql, [':p' => $period])->queryColumn());
            if ($used >= self::mauLimit()) {
                $tx->rollBack();
                return false;
            }

            $row = new JaasUsage([
                'period' => $period,
                'user_key' => $userKey,
                'display_name' => mb_substr($displayName, 0, 150),
                'meeting_id' => $meetingId,
                'user_id' => $userId,
                'created_at' => time(),
            ]);
            $row->save(false);
            $tx->commit();
            return true;
        } catch (IntegrityException $e) {
            // Duplikat (period, user_key) dari request paralel: orangnya sudah tercatat.
            $tx->rollBack();
            return true;
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
    }

    /**
     * Buat JWT JaaS untuk satu room.
     *
     * @param string $userId    id stabil (dipakai JaaS untuk menghitung MAU)
     * @param int    $expiresAt unix timestamp kedaluwarsa token
     */
    public static function createToken(Meeting $meeting, string $userId, string $name, string $email, bool $moderator, int $expiresAt): string
    {
        if (!self::isConfigured()) {
            throw new InvalidConfigException('JaaS belum dikonfigurasi (JAAS_APP_ID / JAAS_API_KEY_ID / JAAS_PRIVATE_KEY_PATH).');
        }

        $appId = self::appId();
        $keyId = (string) Yii::$app->params['jaas.apiKeyId'];
        // Dashboard JaaS kadang menampilkan Key ID lengkap "vpaas-magic-cookie-xxx/abc123".
        $kid = strpos($keyId, '/') !== false ? $keyId : $appId . '/' . $keyId;

        $now = time();
        $header = ['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $kid];
        $payload = [
            'aud' => 'jitsi',
            'iss' => 'chat',
            'sub' => $appId,
            'room' => $meeting->room_name,
            'iat' => $now,
            'nbf' => $now - 10,
            'exp' => $expiresAt,
            'context' => [
                'user' => [
                    'id' => $userId,
                    'name' => $name,
                    'email' => $email,
                    'avatar' => '',
                    'moderator' => $moderator ? 'true' : 'false',
                ],
                'features' => [
                    'livestreaming' => 'false',
                    'recording' => 'false',
                    'transcription' => 'false',
                    'outbound-call' => 'false',
                ],
            ],
        ];

        $segments = [
            self::b64url(json_encode($header, JSON_UNESCAPED_SLASHES)),
            self::b64url(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
        ];
        $input = implode('.', $segments);

        $pem = file_get_contents(Yii::getAlias((string) Yii::$app->params['jaas.privateKeyPath']));
        $key = openssl_pkey_get_private($pem);
        if ($key === false) {
            throw new InvalidConfigException('Private key JaaS tidak valid.');
        }
        $signature = '';
        if (!openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new InvalidConfigException('Gagal menandatangani token JaaS.');
        }

        return $input . '.' . self::b64url($signature);
    }

    /** Batas waktu token: sampai rapat selesai + 1 jam, minimal 2 jam dari sekarang. */
    public static function tokenExpiry(Meeting $meeting): int
    {
        return max($meeting->getEndTimestamp() + 3600, time() + 7200);
    }

    private static function b64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /** Baris peserta milik akun YPKS (label "Pengurus")? */
    public static function isAccountRow(JaasUsage $row): bool
    {
        return $row->user_id !== null || strpos((string) $row->user_key, 'u:') === 0;
    }
}
