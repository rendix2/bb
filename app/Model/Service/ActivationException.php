<?php declare(strict_types=1);

namespace App\Model\Service;

use Exception;

/**
 * The link of the activation is not one of ours, or it has expired.
 */
class ActivationException extends Exception
{
}
