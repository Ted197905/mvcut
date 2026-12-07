<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** The editor's asset library: overlay pictures and clips (png, gif, webp, mp4 ...) a user uploads to put on layers. */
class CreateAssets extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'    => ['type' => 'INT', 'unsigned' => true],
            'name'       => ['type' => 'VARCHAR', 'constraint' => 190],
            'ext'        => ['type' => 'VARCHAR', 'constraint' => 8],
            'kind'       => ['type' => 'VARCHAR', 'constraint' => 8],   // image | gif | video
            'width'      => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'height'     => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'duration'   => ['type' => 'DECIMAL', 'constraint' => '8,3', 'null' => true],
            'size'       => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('user_id');
        $this->forge->createTable('assets');
    }

    public function down()
    {
        $this->forge->dropTable('assets');
    }
}
