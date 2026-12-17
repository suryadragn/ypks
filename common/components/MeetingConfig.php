<?php

namespace common\components;

use common\models\MeetingSetting;
use Yii;

/**
 * Konfigurasi Rapat Online (menu admin "Konfigurasi Rapat Online").
 *
 * Layanan aktif:
 *  - jaas : JaaS 8x8 paket gratis (ruang rapat tertanam di halaman, kuota per perangkat).
 *  - meet : Google Meet dari akun Google One/AI Pro yang dihubungkan lewat login Google.
 */
class MeetingConfig
{
    public const PROVIDER_JAAS = 'jaas';
    public const PROVIDER_MEET = 'meet';

    public const KEY_PROVIDER = 'provider';
    public const KEY_GOOGLE_REFRESH_TOKEN = 'google.refresh_token';
    public const KEY_GOOGLE_EMAIL = 'google.email';
    public const KEY_GOOGLE_CONNECTED_AT = 'google.connected_at';
    public const KEY_MEET_AUTO_RECORD = 'meet.auto_record';
    public const KEY_MEET_RECORDING_FOLDER = 'meet.recording_folder';
    public const KEY_GOOGLE_SCOPE = 'google.scope';

    /** @var array<string, string|null>|null */
    private static $cache;

    public static function providers(): array
    {
        return [
            self::PROVIDER_JAAS => 'JaaS (Free tier)',
            self::PROVIDER_MEET => 'Google Meet (Google One)',
        ];
    }

    public static function get(string $name, ?string $default = null): ?string
    {
        if (self::$cache === null) {
            self::$cache = [];
            try {
                foreach (MeetingSetting::find()->asArray()->all() as $row) {
                    self::$cache[$row['name']] = $row['value'];
                }
            } catch (\Throwable $e) {
                // Tabel belum ada (migrasi belum jalan): pakai nilai bawaan.
                Yii::warning('meeting_setting tidak terbaca: ' . $e->getMessage(), __METHOD__);
            }
        }
        return array_key_exists($name, self::$cache) ? self::$cache[$name] : $default;
    }

    public static function set(string $name, ?string $value): void
    {
        $row = MeetingSetting::findOne($name) ?? new MeetingSetting(['name' => $name]);
        $row->value = $value;
        $row->updated_at = time();
        $row->save(false);
        if (self::$cache !== null) {
            self::$cache[$name] = $value;
        }
    }

    public static function delete(string $name): void
    {
        MeetingSetting::deleteAll(['name' => $name]);
        if (self::$cache !== null) {
            unset(self::$cache[$name]);
        }
    }

    /** Layanan yang dipakai saat ini. Google Meet hanya berlaku bila akun Google sudah terhubung. */
    public static function provider(): string
    {
        $p = self::get(self::KEY_PROVIDER, self::PROVIDER_JAAS);
        if ($p === self::PROVIDER_MEET && !GoogleMeetService::isConnected()) {
            return self::PROVIDER_JAAS;
        }
        return $p === self::PROVIDER_MEET ? self::PROVIDER_MEET : self::PROVIDER_JAAS;
    }

    public static function isMeet(): bool
    {
        return self::provider() === self::PROVIDER_MEET;
    }

    /** Ruang Google Meet baru dibuat dengan rekam otomatis (rekaman masuk Google Drive akun host). */
    /** Fitur rekaman Google Meet ditampilkan (params meeting.recordingFeature). */
    public static function recordingEnabled(): bool
    {
        return (bool) (Yii::$app->params['meeting.recordingFeature'] ?? false);
    }

    public static function meetAutoRecord(): bool
    {
        return self::recordingEnabled() && self::get(self::KEY_MEET_AUTO_RECORD, '0') === '1';
    }

    /** Link folder Google Drive tempat rekaman (dibagikan admin), atau null. */
    public static function recordingFolderUrl(): ?string
    {
        if (!self::recordingEnabled()) {
            return null;
        }
        $url = trim((string) self::get(self::KEY_MEET_RECORDING_FOLDER, ''));
        return $url !== '' ? $url : null;
    }

    /** Hanya link Google Drive https yang diterima sebagai folder rekaman. */
    public static function isValidRecordingFolderUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return strncmp($url, 'https://', 8) === 0 && in_array($host, ['drive.google.com', 'docs.google.com'], true);
    }
}
