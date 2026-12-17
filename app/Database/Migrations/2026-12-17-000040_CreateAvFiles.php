<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * 품번 관리 (/avcode): one row per video found under the scan folders (the 중복 검색 folder lists). Replaced whole
 * by each scan. What is known about a code stays in av_codes, shared with 품번 검색.
 */
class CreateAvFiles extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'   => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 30],
            'part' => ['type' => 'VARCHAR', 'constraint' => 4, 'default' => ''],
            'path' => ['type' => 'TEXT'],
            'size' => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('code');
        $this->forge->createTable('av_files');
    }

    public function down()
    {
        $this->forge->dropTable('av_files');
    }
}
