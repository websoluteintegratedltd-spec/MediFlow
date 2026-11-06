<?php
declare(strict_types=1);

namespace MediFlow\Portal;

/** Field-level validation errors from a service, shown next to the matching form fields. */
final class ValidationFailed extends \RuntimeException
{
    public function __construct(public readonly array $errors)
    {
        parent::__construct(reset($errors) ?: 'Please correct the highlighted fields.');
    }
}
