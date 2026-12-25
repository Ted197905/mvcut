<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * X 관리 was removed (2026-12-25): the posting history, the restriction checks and the 게시물 정리 runs go with it.
 * x_watch and x_devices stay (the extension's keys, the posting-slot settings Slots reads). No way back.
 */
class DropXWatchData extends Migration
{
    public function up()
    {
        foreach (['x_check_diffs', 'x_checks', 'x_posts', 'x_purges'] as $t) $this->forge->dropTable($t, true);
    }

    public function down()
    {
    }
}
