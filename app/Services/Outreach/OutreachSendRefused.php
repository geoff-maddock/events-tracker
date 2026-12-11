<?php

namespace App\Services\Outreach;

use RuntimeException;

/**
 * An outreach email the app did not send. The message is shown to the admin.
 */
class OutreachSendRefused extends RuntimeException
{
}
