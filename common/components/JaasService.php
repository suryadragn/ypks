<?php

namespace common\components;

use common\models\JaasUsage;
use common\models\Meeting;
use common\models\User;
use Yii;
use yii\base\InvalidConfigException;
use yii\db\IntegrityException;

/**
 * Integrasi JaaS (Jitsi as a Service by 8x8):
 *  - membuat token JWT (RS256) untuk masuk room,
 *  - mengunci kuota pengguna unik per bulan agar tidak lewat paket gratis.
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
        return max(0, (int) (Yii::$app->params['jaas.mauLimit'] ?? 22));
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
        return (int) JaasUsage::find()->where(['period' => self::currentPeriod()])->count();
    }

    /** Kunci identitas untuk user admin YPKS. */
    public static function keyForUser(int $userId): string
    {
        return 'u:' . $userId;
    }

    /** Kunci identitas untuk tamu: berdasarkan email, supaya orang yang sama tidak dihitung dua kali. */
    public static function keyForGuest(string $email): string
    {
        return 'g:' . substr(hash('sha256', strtolower(trim($email))), 0, 40);
    }

    /**
     * Klaim satu slot kuota bulan ini untuk $userKey.
     * Mengembalikan true bila orang ini sudah tercatat bulan ini atau slot masih tersedia.
     */
    public static function claimSlot(string $userKey, string $displayName, ?int $meetingId): bool
    {
        $period = self::currentPeriod();
        $db = JaasUsage::getDb();
        $tx = $db->beginTransaction();
        try {
            $exists = JaasUsage::find()->where(['period' => $period, 'user_key' => $userKey])->exists();
            if ($exists) {
                $tx->commit();
                return true;
            }

            // Kunci baris periode ini supaya dua orang yang masuk bersamaan tidak sama-sama lolos.
            $sql = 'SELECT id FROM ' . $db->quoteTableName(JaasUsage::tableName()) . ' WHERE period = :p';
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

    /**
     * Kunci kuota untuk akun YPKS: memakai email akun, sama persis dengan kunci tamu,
     * supaya orang yang masuk lewat akun maupun form umum dengan email yang sama hanya terhitung sekali.
     * Akun tanpa email tetap per id user.
     */
    public static function keyForAccount(User $user): string
    {
        $email = trim((string) ($user->email ?? ''));
        return $email !== '' ? self::keyForGuest($email) : self::keyForUser((int) $user->id);
    }

    /**
     * Kunci kuota milik akun-akun YPKS (untuk label "Pengurus" di daftar peserta).
     * @return array<string, true>
     */
    public static function accountKeys(): array
    {
        $keys = [];
        foreach (User::find()->select(['id', 'email'])->all() as $user) {
            $keys[self::keyForAccount($user)] = true;
        }
        return $keys;
    }
}
