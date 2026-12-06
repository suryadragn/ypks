<?php

use yii\db\Migration;

/**
 * Modul Rapat Online (JaaS / Jitsi as a Service).
 *
 * - `meeting`    : jadwal rapat + kode undangan tamu.
 * - `jaas_usage` : pencatat pengguna unik per bulan, dipakai untuk mengunci
 *                  kuota agar tidak melewati batas paket gratis JaaS (25 MAU).
 * - izin `meeting` di master_permissions.
 */
class m261206_000001_create_meeting_tables extends Migration
{
    public function safeUp()
    {
        $tableOptions = null;
        if ($this->db->driverName === 'mysql') {
            $tableOptions = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB';
        }

        $this->createTable('{{%meeting}}', [
            'id' => $this->primaryKey(),
            'title' => $this->string(200)->notNull(),
            'description' => $this->text(),
            'start_at' => $this->dateTime()->notNull(),
            'end_at' => $this->dateTime()->notNull(),
            'room_name' => $this->string(64)->notNull()->unique(),
            'invite_code' => $this->string(32)->notNull()->unique(),
            'allow_guest' => $this->boolean()->notNull()->defaultValue(true),
            'fallback_url' => $this->string(255),
            'created_by' => $this->integer(),
            'created_at' => $this->integer()->notNull(),
            'updated_at' => $this->integer()->notNull(),
        ], $tableOptions);

        $this->createIndex('idx-meeting-start_at', '{{%meeting}}', 'start_at');

        $this->createTable('{{%jaas_usage}}', [
            'id' => $this->primaryKey(),
            'period' => $this->char(7)->notNull(),          // YYYY-MM (UTC)
            'user_key' => $this->string(80)->notNull(),     // u:<id user> atau g:<hash email>
            'display_name' => $this->string(150),
            'meeting_id' => $this->integer(),
            'created_at' => $this->integer()->notNull(),
        ], $tableOptions);

        $this->createIndex('ux-jaas_usage-period-user_key', '{{%jaas_usage}}', ['period', 'user_key'], true);

        $this->addForeignKey(
            'fk-jaas_usage-meeting_id',
            '{{%jaas_usage}}',
            'meeting_id',
            '{{%meeting}}',
            'id',
            'SET NULL',
            'CASCADE'
        );

        $this->insert('{{%master_permissions}}', [
            'name' => 'Rapat Online',
            'code' => 'meeting',
            'description' => 'Akses untuk membuat jadwal rapat online dan masuk sebagai moderator.',
        ]);
    }

    public function safeDown()
    {
        $this->delete('{{%master_permissions}}', ['code' => 'meeting']);
        $this->dropForeignKey('fk-jaas_usage-meeting_id', '{{%jaas_usage}}');
        $this->dropTable('{{%jaas_usage}}');
        $this->dropTable('{{%meeting}}');
    }
}
