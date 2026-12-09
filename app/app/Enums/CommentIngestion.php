<?php

namespace App\Enums;

enum CommentIngestion: string
{
    /**
     * The platform pushes new comments to an inbound webhook. The read-axis
     * capability marker for a driver: a non-null value means the platform can
     * surface comments into the inbox. Reconciliation polling backstops it.
     */
    case Webhook = 'webhook';
}
