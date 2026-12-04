<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests\Fixtures;

use SDKGenerator\Runtime\DTO;

final class DirectionalEnvelope extends DTO
{
    public const array REQUIRED_FIELDS = ['result', 'user'];

    public bool $result;
    public DirectionalUser $user;
}
