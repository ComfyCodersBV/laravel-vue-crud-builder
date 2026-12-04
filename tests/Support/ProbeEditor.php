<?php

declare(strict_types=1);

namespace TranquilTools\CrudBuilder\Tests\Support;

use Illuminate\Database\Eloquent\Model;

class ProbeEditor extends Model
{
    protected $table = 'probe_editors';

    public $timestamps = false;

    protected $guarded = [];
}
