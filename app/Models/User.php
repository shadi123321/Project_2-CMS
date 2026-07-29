<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;
class User extends Authenticatable implements JWTSubject
{
    use HasFactory, Notifiable, HasRoles;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'name',
        'email',
        'university_id',
        'password',

        'Role_status',
        'is_active',
        'manager_rating',

        'academic_year',
        'specialization',

        'sector_id',
            'fcm_token',  
    ];

    /**
     * The attributes that should be hidden.
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Attribute type casting.
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'           => 'hashed',
            'is_active'          => 'boolean',
            'manager_rating'     => 'integer',
            'academic_year'      => 'integer',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | JWT Authentication
    |--------------------------------------------------------------------------
    */

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [];
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    /**
     * Sector assigned to the employee.
     */
    public function sector()
    {
        return $this->belongsTo(
            Sector::class,
            'sector_id',
            'sector_id'
        );
    }

    /**
     * Complaints submitted by this user.
     */
    public function complaints()
    {
        return $this->hasMany(
            Complaint::class,
            'user_id',
            'id'
        );
    }

    /**
     * Complaints currently locked by this employee.
     */
    public function lockedComplaints()
    {
        return $this->hasMany(
            Complaint::class,
            'locked_by',
            'id'
        );
    }
}