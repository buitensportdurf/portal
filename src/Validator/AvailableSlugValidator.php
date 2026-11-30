<?php

namespace App\Validator;

use App\Entity\Event\BaseEvent;
use App\Slug\ReservedSlugs;
use App\Slug\SlugAvailability;
use App\Slug\SlugGenerator;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

class AvailableSlugValidator extends ConstraintValidator
{
    public function __construct(
        private readonly SlugAvailability $availability,
        private readonly ReservedSlugs    $reserved,
    ) {}

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof AvailableSlug) {
            throw new UnexpectedTypeException($constraint, AvailableSlug::class);
        }
        if (!$value instanceof BaseEvent) {
            throw new UnexpectedValueException($value, BaseEvent::class);
        }
        if ($value->slug === null) {
            return;
        }

        $message = match (true) {
            !SlugGenerator::isWellFormed($value->slug) => $constraint->malformedMessage,
            $this->reserved->contains($value->slug) => $constraint->reservedMessage,
            !$this->availability->isAvailable($value->slug, $value) => $constraint->takenMessage,
            default => null,
        };
        if ($message !== null) {
            $this->context->buildViolation($message)->atPath('slug')->addViolation();
        }
    }
}
