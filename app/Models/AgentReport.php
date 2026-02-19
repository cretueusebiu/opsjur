<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'server_id',
        'data',
        'reported_at',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'reported_at' => 'datetime',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
