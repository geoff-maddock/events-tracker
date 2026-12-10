<?php

namespace App\Services\Outreach;

/**
 * A claim link was used up (or expired) between the check and the confirm.
 */
class ClaimLinkUsedException extends \RuntimeException
{
}
