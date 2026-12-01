<?php

namespace App\Models\Wealth;

use Illuminate\Database\Eloquent\Model;

class SourceDeposit extends Model
{
    protected $table = 'wealth_source_deposits';
    protected $guarded = ['id'];

    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
        ];
    }
}
