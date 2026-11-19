<?php

namespace IndustryManager\Sde;

/** An import that stopped on purpose: bad data, a missing file, a busy lock. */
class SdeException extends \RuntimeException
{
}
