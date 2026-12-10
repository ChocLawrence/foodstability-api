<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The mail account itself is unusable (bad credentials, SMTP unreachable):
 * nothing can be sent to anyone, so a newsletter batch stops at once instead
 * of marking every subscriber as failed.
 */
class MailAccountException extends RuntimeException
{
}
