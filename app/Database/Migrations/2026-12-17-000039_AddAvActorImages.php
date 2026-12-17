<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * An actor's photo is kept once per source: writable/actors/<id>-avdbs.<ext>, <id>-dmm.<ext>, <id>-manual.<ext> (uploaded
 * by hand). img_pick = the source the user chose ('' = the order manual, avdbs, dmm); img_gone = the sources whose site no
 * longer showed the photo at the last look (the kept copy is then all there is). The single <id>.<ext> files from before
 * become "dmm" when they are DMM's 125 x 125 picture and "manual" otherwise.
 */
class AddAvActorImages extends Migration
{
    public function up()
    {
        $col = static fn (int $n) => ['type' => 'VARCHAR', 'constraint' => $n, 'default' => ''];
        $this->forge->addColumn('av_actors', ['img_avdbs' => $col(5), 'img_dmm' => $col(5), 'img_manual' => $col(5), 'img_pick' => $col(8), 'img_gone' => $col(20)]);
        foreach ($this->db->table('av_actors')->where('image_ext !=', '')->get()->getResultArray() as $a) {
            $old = WRITEPATH . 'actors/' . $a['id'] . '.' . $a['image_ext'];
            if (! is_file($old)) continue;
            $s = @getimagesize($old);
            $src = $s && $s[0] === 125 && $s[1] === 125 ? 'dmm' : 'manual';
            if (@rename($old, WRITEPATH . 'actors/' . $a['id'] . '-' . $src . '.' . $a['image_ext'])) {
                $this->db->table('av_actors')->where('id', $a['id'])->update(['img_' . $src => $a['image_ext']]);
            }
        }
    }

    public function down()
    {
        $this->forge->dropColumn('av_actors', ['img_avdbs', 'img_dmm', 'img_manual', 'img_pick', 'img_gone']);
    }
}
