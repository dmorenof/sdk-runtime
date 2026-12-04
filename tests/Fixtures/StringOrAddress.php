<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests\Fixtures;

use SDKGenerator\Runtime\OneOf;

final class StringOrAddress extends OneOf
{
    protected const array TYPES = ['string', Address::class];
}
