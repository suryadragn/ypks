<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * Pengaturan Rapat Online (kunci-nilai). Dibaca lewat common\components\MeetingConfig.
 *
 * @property string $name
 * @property string|null $value
 * @property int $updated_at
 */
class MeetingSetting extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%meeting_setting}}';
    }
}
