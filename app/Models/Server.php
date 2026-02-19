<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ServerStatus;
use App\Enums\ServerType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Server extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'name',
        'hostname',
        'ip_address',
        'type',
        'api_key',
        'agent_version',
        'modules',
        'report_frequency',
        'status',
        'last_report_at',
        'registered_at',
    ];

    protected $hidden = [
        'api_key',
    ];

    protected function casts(): array
    {
        return [
            'type' => ServerType::class,
            'status' => ServerStatus::class,
            'modules' => 'array',
            'last_report_at' => 'datetime',
            'registered_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(AgentReport::class);
    }

    public function latestReport(): HasOne
    {
        return $this->hasOne(AgentReport::class)->latestOfMany('reported_at');
    }
}
