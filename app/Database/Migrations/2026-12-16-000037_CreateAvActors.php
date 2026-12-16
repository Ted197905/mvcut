<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * 품번 검색 (/avcode): the actors written into NFO files. name is the one that goes into the NFO (Korean, as avdbs writes
 * it); the Japanese forms come from r18.dev. The photo is writable/actors/<id>.<image_ext>, served at /actorimg/<id>.jpg.
 */
class CreateAvActors extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 100],
            'name_ja'     => ['type' => 'VARCHAR', 'constraint' => 100, 'default' => ''],
            'name_kana'   => ['type' => 'VARCHAR', 'constraint' => 100, 'default' => ''],
            'name_romaji' => ['type' => 'VARCHAR', 'constraint' => 100, 'default' => ''],
            'image_ext'   => ['type' => 'VARCHAR', 'constraint' => 5, 'default' => ''],   // '' = no photo
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('name');
        $this->forge->addKey('name_ja');
        $this->forge->createTable('av_actors');
    }

    public function down()
    {
        $this->forge->dropTable('av_actors');
    }
}
