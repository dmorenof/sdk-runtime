<?php
declare(strict_types=1);
namespace SDKGenerator\Runtime\Tests\Fixtures;
class ErrorPayloadHttpChoice extends \SDKGenerator\Runtime\OneOf {
    protected const array TYPES = ['int', 'string'];
    protected const array BRANCH_SCHEMAS = [['kind' => 'integer', 'rules' => ['minimum' => 0]], ['kind' => 'string', 'rules' => ['minLength' => 2]]];
}
