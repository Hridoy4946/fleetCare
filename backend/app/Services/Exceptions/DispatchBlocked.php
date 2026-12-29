<?php

namespace App\Services\Exceptions;

use DomainException;

class DispatchBlocked extends DomainException
{
    /** @param list<string> $reasons */
    public function __construct(public readonly array $reasons)
    {
        parent::__construct(implode(' ', $reasons));
    }
}
