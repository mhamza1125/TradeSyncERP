<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One accounting setting. Read and written through App\Services\Accounting\AccountingSettings. */
class AccountingSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];
}
