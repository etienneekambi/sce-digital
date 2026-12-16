<?php
declare(strict_types=1);
namespace App\Enum;
enum AbsenceRequestType: string {
    case HOURS = 'hours';
    case DAYS = 'days';
}
