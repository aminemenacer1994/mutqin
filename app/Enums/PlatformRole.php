<?php

namespace App\Enums;

/**
 * Platform operator role. This is not a subscription plan.
 */
enum PlatformRole: string
{
    case Member = 'member';
    case SuperAdmin = 'super_admin';
}
