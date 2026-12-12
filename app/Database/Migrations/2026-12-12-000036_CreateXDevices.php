<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * One row per browser the extension is installed in: its own key and which of the extension's actions are on there
 * (XWatch::FEATURES). The single per-user token of x_watch becomes that user's first, main device.
 */
class CreateXDevices extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'      => ['type' => 'INT', 'unsigned' => true],
            'name'         => ['type' => 'VARCHAR', 'constraint' => 60],
            'token_hash'   => ['type' => 'CHAR', 'constraint' => 64],
            'features'     => ['type' => 'TEXT', 'null' => true],       // {"posts":1,"queue":0,...}; a key that is missing is on
            'is_main'      => ['type' => 'TINYINT', 'default' => 0],    // may switch the actions of every device from its options page
            'version'      => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'last_seen_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('token_hash');
        $this->forge->addKey('user_id');
        $this->forge->createTable('x_devices');
        $this->db->query("INSERT INTO x_devices (user_id, name, token_hash, is_main, created_at) "
                         . "SELECT user_id, '기본 브라우저', token_hash, 1, UTC_TIMESTAMP() FROM x_watch WHERE token_hash IS NOT NULL AND token_hash <> ''");
    }

    public function down()
    {
        $this->forge->dropTable('x_devices');
    }
}
