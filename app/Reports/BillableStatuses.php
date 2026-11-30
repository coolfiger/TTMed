<?php

namespace App\Reports;

/** Invoice statuses that do not count as revenue. */
final class BillableStatuses
{
    public const EXCLUDED = ['draft', 'cancelled', 'void'];
}
