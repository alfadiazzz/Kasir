<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Penomoran extends Model
{
    protected $table = 'penomoran';

    public $timestamps = false;

    protected $guarded = ['id'];
}
