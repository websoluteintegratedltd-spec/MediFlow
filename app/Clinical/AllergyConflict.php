<?php
declare(strict_types=1);

namespace MediFlow\Clinical;

/** Raised when a prescription matches a recorded allergy and the prescriber has not given an override reason. */
final class AllergyConflict extends \RuntimeException
{
    public function __construct(public readonly array $matches)
    {
        parent::__construct('This prescription matches a recorded allergy.');
    }
}
