<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Models\Role;
use App\Models\User;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'role_id',
        'firstname',
        'lastname',
        'email',
        'password',
        'gender',
        'phone'
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    /** Role ids, as seeded in the roles table. */
    public const ROLE_AUTHOR = 1;
    public const ROLE_ADMIN = 2;

    /**
     * Whether this user is an administrator. Compared as integers: Postgres returns
     * role_id as an int, MySQL returned a string, and role 1 is "author", not admin.
     */
    public function isAdmin()
    {
        return (int) $this->role_id === self::ROLE_ADMIN;
    }

    public function hasRole($role)
    {
        $res = Role::where('name', $role)->first();
        $test = User::where('role_id', $res->id)
                    ->where('id', $this->id)->first();         
        if($test){
            return true;
        }else{
            return false;
        }
    }


    public function role()
    {
        return $this->belongsTo('App\Models\Role');
    }
    public function posts()
    {
        return $this->hasMany('App\Models\Post');
    }

    public function scopeAuthors($query)
    {
        return $query->where('role_id', 2);
    }


    public function sendPasswordResetNotification($token)
    {
        $web_url = env("WEB_URL", "https://foodstability.com");
        $url = $web_url.'/password-reset?token=' . $token .'&state=change';

        $this->notify(new ResetPasswordNotification($url));
    }
}
