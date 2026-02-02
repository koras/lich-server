<?php

namespace App\Models;

use App\Contracts\Models\GameSessionsInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GameSessions  extends Model implements GameSessionsInterface
{
    use HasFactory;

    protected $table = 'game_sessions';

    protected $with = [];

    protected $attributes = [];

    protected $fillable = [
        'game',
        'user_id',
        'ended_at',
        'started_at',
        'status',
        'total_damage',
        'build',
        'level_id',
    ];

    protected $hidden = [
    ];

    public function send(array $params)
    {
        return self::create($params);
    }
}

