<?php

use yii\db\Migration;

/**
 * Email akun Google perekam per rapat (dijadikan co-host + rekam otomatis di Google Meet).
 */
class m261217_000002_add_recorder_email_to_meeting extends Migration
{
    public function safeUp()
    {
        $this->addColumn('{{%meeting}}', 'recorder_email', $this->string(255)->null()->after('meet_url'));
    }

    public function safeDown()
    {
        $this->dropColumn('{{%meeting}}', 'recorder_email');
    }
}
