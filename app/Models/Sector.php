<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Sector extends Model
{
    use HasFactory;

    protected $table = 'sectors';

    protected $primaryKey = 'sector_id';

    protected $fillable = [
        'name',
        'description',
    ];

    /**
     * الموظفون التابعون للقطاع
     */
    public function users()
    {
        return $this->hasMany(
            User::class,
            'sector_id',
         );
    }

    /**
     * الشكاوى التابعة للقطاع
     */
    public function complaints()
    {
        return $this->hasMany(
            Complaint::class,
            'sector_id',
            'sector_id'
        );
    }
}