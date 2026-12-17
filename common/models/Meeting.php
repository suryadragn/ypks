<?php

namespace common\models;

use DateTimeImmutable;
use DateTimeZone;
use Yii;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

/**
 * Jadwal rapat online (JaaS atau Google Meet, lihat Konfigurasi Rapat Online).
 *
 * @property int $id
 * @property string $title
 * @property string|null $description
 * @property string $start_at   Y-m-d H:i:s, zona waktu params['meeting.timezone']
 * @property string $end_at     Y-m-d H:i:s, zona waktu params['meeting.timezone']
 * @property string $room_name
 * @property string $invite_code
 * @property bool $allow_guest
 * @property string|null $fallback_url  (lama, tidak dipakai lagi) link cadangan manual
 * @property string|null $meet_url  link Google Meet yang dibuat otomatis (mode Google Meet)
 * @property string|null $recorder_email  akun Google yang dijadikan co-host perekam (mode Google Meet)
 * @property int|null $created_by
 * @property int $created_at
 * @property int $updated_at
 */
class Meeting extends ActiveRecord
{
    public const STATUS_UPCOMING = 'upcoming';
    public const STATUS_OPEN = 'open';
    public const STATUS_FINISHED = 'finished';

    public static function tableName()
    {
        return '{{%meeting}}';
    }

    public function behaviors()
    {
        return [TimestampBehavior::class];
    }

    public function rules()
    {
        return [
            [['title', 'start_at', 'end_at'], 'required'],
            [['description'], 'string'],
            [['title'], 'string', 'max' => 200],
            [['start_at', 'end_at'], 'filter', 'filter' => [$this, 'normalizeDateTime']],
            [['start_at', 'end_at'], 'datetime', 'format' => 'php:Y-m-d H:i:s'],
            ['end_at', 'validateEndAfterStart'],
            [['allow_guest'], 'boolean'],
            [['allow_guest'], 'default', 'value' => true],
            [['recorder_email'], 'filter', 'filter' => fn($v) => $v === null ? null : (strtolower(trim((string) $v)) ?: null)],
            [['recorder_email'], 'email'],
            [['recorder_email'], 'string', 'max' => 255],
        ];
    }

    public function attributeLabels()
    {
        return [
            'title' => 'Judul Rapat',
            'description' => 'Keterangan / Agenda',
            'start_at' => 'Mulai',
            'end_at' => 'Selesai',
            'room_name' => 'Nama Room',
            'invite_code' => 'Kode Undangan',
            'allow_guest' => 'Izinkan tamu lewat link undangan',
            'recorder_email' => 'Email perekam (akun Google)',
        ];
    }

    /** Terima format input datetime-local (Y-m-d\TH:i) maupun Y-m-d H:i:s. */
    public function normalizeDateTime($value)
    {
        if (!is_string($value) || $value === '') {
            return $value;
        }
        $value = str_replace('T', ' ', trim($value));
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) {
            $value .= ':00';
        }
        return $value;
    }

    public function validateEndAfterStart($attribute)
    {
        if ($this->hasErrors('start_at') || $this->hasErrors('end_at')) {
            return;
        }
        if (strtotime($this->end_at) <= strtotime($this->start_at)) {
            $this->addError($attribute, 'Waktu selesai harus setelah waktu mulai.');
        }
    }

    public function beforeSave($insert)
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }
        if ($insert) {
            $this->room_name = $this->room_name ?: 'ypks-' . strtolower(Yii::$app->security->generateRandomString(16));
            $this->invite_code = $this->invite_code ?: self::generateCode();
            if ($this->created_by === null && Yii::$app->has('user') && !Yii::$app->user->isGuest) {
                $this->created_by = Yii::$app->user->id;
            }
        }
        // Room name hanya boleh huruf kecil, angka, dan tanda minus.
        $this->room_name = preg_replace('/[^a-z0-9\-]/', '', strtolower($this->room_name));
        return true;
    }

    public static function generateCode(): string
    {
        // Tanpa huruf ambigu (0/O, 1/l/I) supaya gampang dibacakan.
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $code = '';
        $bytes = random_bytes(10);
        for ($i = 0; $i < 10; $i++) {
            $code .= $alphabet[ord($bytes[$i]) % strlen($alphabet)];
        }
        return $code;
    }

    public static function timezone(): DateTimeZone
    {
        return new DateTimeZone(Yii::$app->params['meeting.timezone'] ?? 'Asia/Jakarta');
    }

    public function getStartTimestamp(): int
    {
        return (new DateTimeImmutable($this->start_at, self::timezone()))->getTimestamp();
    }

    public function getEndTimestamp(): int
    {
        return (new DateTimeImmutable($this->end_at, self::timezone()))->getTimestamp();
    }

    /** Status rapat relatif terhadap sekarang (memperhitungkan buka lebih awal). */
    public function getStatus(?int $now = null): string
    {
        $now = $now ?? time();
        $openBefore = (int) (Yii::$app->params['meeting.openBeforeMinutes'] ?? 30) * 60;
        if ($now < $this->getStartTimestamp() - $openBefore) {
            return self::STATUS_UPCOMING;
        }
        if ($now > $this->getEndTimestamp()) {
            return self::STATUS_FINISHED;
        }
        return self::STATUS_OPEN;
    }

    /**
     * Link Google Meet rapat ini; dibuat lewat Google Meet API bila belum ada.
     * @throws \yii\base\Exception bila akun Google belum terhubung atau API gagal
     */
    public function ensureMeetUrl(): string
    {
        if (!empty($this->meet_url)) {
            return (string) $this->meet_url;
        }
        $url = \common\components\GoogleMeetService::createSpace(
            \common\components\MeetingConfig::recordingEnabled() ? ($this->recorder_email ?: null) : null
        );
        $this->updateAttributes(['meet_url' => $url]);
        return $url;
    }

    public function getInviteUrl(): string
    {
        return Yii::$app->params['meeting.publicBaseUrl'] . '/r/' . $this->invite_code;
    }

    public function getCreator()
    {
        return $this->hasOne(User::class, ['id' => 'created_by']);
    }

    public function formatRange(): string
    {
        $tz = self::timezone();
        $start = new DateTimeImmutable($this->start_at, $tz);
        $end = new DateTimeImmutable($this->end_at, $tz);
        $sameDay = $start->format('Ymd') === $end->format('Ymd');
        $text = $start->format('d M Y, H:i') . ' – ' . $end->format($sameDay ? 'H:i' : 'd M Y, H:i');
        return $text . ($tz->getName() === 'Asia/Jakarta' ? ' WIB' : ' (' . $tz->getName() . ')');
    }
}
