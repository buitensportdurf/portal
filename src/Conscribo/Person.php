<?php

namespace App\Conscribo;

/**
 * Someone in Conscribo, as far as the user activation page shows them.
 */
final readonly class Person
{
    public function __construct(
        public string     $name,
        public string     $email,
        public Membership $membership,
    ) {}
}
