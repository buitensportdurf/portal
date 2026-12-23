<?php

namespace App\Conscribo;

/**
 * How alike two names are, best first.
 */
enum NameMatch: int
{
    /** The same words, perhaps in another order or with other accents */
    case Same = 1;
    /** Every word of the shorter name is in the longer one: a middle name left out */
    case Contained = 2;
    /** Alike apart from a small typo or an initial */
    case Close = 3;
}
