<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * Pengguna unik JaaS per bulan (untuk mengunci kuota MAU).
 *
 * @property int $id
 * @property string $period    YYYY-MM (UTC)
 * @property string $user_key  d:<penanda browser> (JaaS, per perangkat), m:<rapat>:<siapa>:<browser> (Google Meet, tidak dihitung kuota); data lama u:/g:
 * @property int|null $user_id  akun YPKS yang masuk (null = tamu)
 * @property string|null $display_name
 * @property int|null $meeting_id
 * @property int $created_at
 */
class JaasUsage extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%jaas_usage}}';
    }

    public function getMeeting()
    {
        return $this->hasOne(Meeting::class, ['id' => 'meeting_id']);
    }
}
