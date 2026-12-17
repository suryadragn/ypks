<?php

use yii\db\Migration;

/**
 * Konfigurasi Rapat Online.
 *
 * - `meeting_setting`  : pengaturan kunci-nilai (layanan aktif JaaS/Google Meet, token Google).
 * - `meeting.meet_url` : link Google Meet yang dibuat otomatis lewat Google Meet API.
 * - `jaas_usage.user_id`: akun YPKS yang masuk (label Pengurus); kuota kini per browser saja.
 */
class m261217_000001_create_meeting_setting extends Migration
{
    public function safeUp()
    {
        $tableOptions = null;
        if ($this->db->driverName === 'mysql') {
            $tableOptions = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB';
        }

        $this->createTable('{{%meeting_setting}}', [
            'name' => $this->string(64)->notNull(),
            'value' => $this->text(),
            'updated_at' => $this->integer()->notNull(),
            'PRIMARY KEY ([[name]])',
        ], $tableOptions);

        $this->addColumn('{{%meeting}}', 'meet_url', $this->string(255)->null()->after('fallback_url'));
        $this->addColumn('{{%jaas_usage}}', 'user_id', $this->integer()->null()->after('meeting_id'));
    }

    public function safeDown()
    {
        $this->dropColumn('{{%jaas_usage}}', 'user_id');
        $this->dropColumn('{{%meeting}}', 'meet_url');
        $this->dropTable('{{%meeting_setting}}');
    }
}
