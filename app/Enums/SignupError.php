<?php

declare(strict_types=1);

namespace App\Enums;

enum SignupError: int
{
    case BAD_USERNAME = -1;
    case BAD_PASSWORD = -2;
    case BAD_EMAIL = -3;
    case USERNAME_IN_USE = -4;
    case EMAIL_IN_USE = -5;
    case BAD_INVITE_CODE = -6;
    case SUCCESS = 1;
}
