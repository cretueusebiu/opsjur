<?php

declare(strict_types=1);

namespace App\Enums;

enum AnalysisType: string
{
    case DailyDigest = 'daily_digest';
    case AnomalyAlert = 'anomaly_alert';
}
