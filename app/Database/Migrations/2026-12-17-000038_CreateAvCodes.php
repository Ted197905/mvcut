<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * 품번 검색 (/avcode): one row per product code searched, so a code looked up before is shown again without asking the
 * sites. data = what the search gave (r18.dev, and missav / avdbs as the extension read them), ko = the translations
 * made ({gemma: {ko, skipped}, tg: {...}}). The covers are files: writable/avcovers/<CODE>-auto.<ext> (r18.dev's) and
 * <CODE>-up.<ext> (uploaded by hand).
 */
class CreateAvCodes extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'code'       => ['type' => 'VARCHAR', 'constraint' => 30],
            'data'       => ['type' => 'MEDIUMTEXT', 'null' => true],
            'ko'         => ['type' => 'MEDIUMTEXT', 'null' => true],
            'cover_auto' => ['type' => 'VARCHAR', 'constraint' => 5, 'default' => ''],
            'cover_up'   => ['type' => 'VARCHAR', 'constraint' => 5, 'default' => ''],
            'searches'   => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('code');
        $this->forge->createTable('av_codes');
    }

    public function down()
    {
        $this->forge->dropTable('av_codes');
    }
}
