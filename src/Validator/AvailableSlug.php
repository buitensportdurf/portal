<?php

namespace App\Validator;

use Attribute;
use Symfony\Component\Validator\Constraint;

/**
 * The slug of an event or series must be well-formed, no page of the site and not in use by
 * another event or series.
 */
#[Attribute(Attribute::TARGET_CLASS)]
class AvailableSlug extends Constraint
{
    public string $malformedMessage = 'A link can only have lowercase letters, digits and hyphens, with at least one letter.';
    public string $reservedMessage = 'This link is already a page of the site.';
    public string $takenMessage = 'Another event already uses this link.';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
