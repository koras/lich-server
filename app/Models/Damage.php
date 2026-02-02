<?php

namespace App\Models;

use App\Contracts\Models\DamageInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Damage extends Model implements DamageInterface
{
    use HasFactory;

    protected $table = 'damage';

    protected $with = [];

    protected $attributes = [];

    protected $fillable = [
        'type',
        'user_id',
        'power',
        'session_id',
    ];
    protected $hidden = [
    ];

    // Добавьте связь с пользователем
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
    public function send(array $params)
    {
        return self::create($params);
    }
}
