<?php

namespace App\Enums;

enum TransactionStatus: string
{
    case Pending    = 'pending';      // создана, ожидает обработки
    case Confirming = 'confirming';   // появилась в блокчейне, набирает подтверждения
    case Completed  = 'completed';    // зачислена / списана
    case Failed     = 'failed';       // ошибка (отклонена сетью и т.д.)
    case Cancelled  = 'cancelled';    // отменена (риск, ручная отмена)
}
