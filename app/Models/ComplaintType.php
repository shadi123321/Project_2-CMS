<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ComplaintType extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
    ];

    /**
     * الشكاوى التابعة لهذا النوع
     */
    public function complaints()
    {
        return $this->hasMany(Complaint::class);
    }
 
}