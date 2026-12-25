<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** The YouTube subtitle page and the keyword tree were removed (2026-12-25): their tables and waiting jobs go. No way back. */
class DropYoutubeKeywords extends Migration
{
    public function up()
    {
        foreach (['yt_videos', 'keywords'] as $t) $this->forge->dropTable($t, true);
        $this->db->table('jobs')->where('type', 'youtube')->delete();
    }

    public function down()
    {
    }
}
