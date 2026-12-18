<?php

namespace App\Commands;

use App\Controllers\Avcode;
use CodeIgniter\CLI\BaseCommand;

/** Run by a finished 병합/변환 job (품번 관리): closes it and starts the next one waiting. */
class AvMergeNext extends BaseCommand
{
    protected $group       = 'mvcut';
    protected $name        = 'avcode:mergenext';
    protected $description = 'Start the next queued merge/convert job.';

    public function run(array $params)
    {
        Avcode::mergeNext();
    }
}
