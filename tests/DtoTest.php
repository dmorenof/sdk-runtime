<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests;

use SDKGenerator\Runtime\Hydrator;
use SDKGenerator\Runtime\Tests\Fixtures\Role;
use SDKGenerator\Runtime\Tests\Fixtures\Scores;
use SDKGenerator\Runtime\Tests\Fixtures\StringOrAddress;
use SDKGenerator\Runtime\Tests\Fixtures\User;
use SDKGenerator\Runtime\Tests\Fixtures\Users;
use PHPUnit\Framework\TestCase;

final class DtoTest extends TestCase
{
    public function testHydratesNestedEnumAndCollectionValues(): void
    {
        $user = new User((object) [
            'id' => 7,
            'name' => 'Grace',
            'role' => 'admin',
            'address' => (object) ['city' => 'Madrid'],
            'tags' => ['a', 'b'],
        ]);

        self::assertSame(Role::Admin, $user->role);
        self::assertSame('Madrid', $user->address->city);
        self::assertSame(['a', 'b'], $user->tags->getArrayCopy());
    }

    public function testRejectsUnknownProperties(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new User((object) ['name' => 'Grace', 'nope' => 1]);
    }

    public function testRejectsMissingRequiredField(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        new User((object) ['age' => 3]);
    }

    public function testRejectsWrongScalarType(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        new User((object) ['name' => 'Grace', 'age' => 'old']);
    }

    public function testValidateIsExplicitAndJsonEncodeDoesNotRevalidate(): void
    {
        $user = new User((object) ['name' => 'Grace']);
        $user->age = -1;

        self::assertStringContainsString('"age":-1', json_encode($user, JSON_THROW_ON_ERROR));
        $this->expectException(\UnexpectedValueException::class);
        $user->validate();
    }

    public function testRequestSerializationOmitsReadOnlyFields(): void
    {
        $user = new User((object) ['id' => 7, 'name' => 'Grace', 'role' => 'member']);

        self::assertSame('{"name":"Grace","role":"member"}', json_encode($user->jsonSerializeForRequest()));
        self::assertStringContainsString('"id":7', json_encode($user->jsonSerializeForResponse()));
    }

    public function testCollectionsOfModelsHydrate(): void
    {
        $users = Hydrator::hydrate([(object) ['name' => 'A'], (object) ['name' => 'B']], Users::class, false, 'test');

        self::assertCount(2, $users);
        self::assertSame('B', $users[1]->name);
    }

    public function testMapValidatesValueTypes(): void
    {
        $scores = new Scores((object) ['a' => 1, 'b' => 2]);
        self::assertCount(2, $scores);
        self::assertSame('{"a":1,"b":2}', json_encode($scores));

        $this->expectException(\UnexpectedValueException::class);
        new Scores((object) ['a' => 'x']);
    }

    public function testOneOfRequiresExactlyOneMatch(): void
    {
        self::assertSame('plain', StringOrAddress::fromValue('plain')->matchedVariants()[0]);
        self::assertSame('Madrid', StringOrAddress::fromValue((object) ['city' => 'Madrid'])->matchedVariants()[0]->city);

        $this->expectException(\UnexpectedValueException::class);
        StringOrAddress::fromValue(12);
    }
    public function testOneDtoClassWorksInRequestsAndResponsesWithDirectionalRequirements(): void
    {
        $body = new \SDKGenerator\Runtime\Tests\Fixtures\DirectionalUser((object) [
            'name' => 'Ada',
            'password' => 'secret',
        ]);
        self::assertSame(
            '{"name":"Ada","password":"secret"}',
            json_encode($body->jsonSerializeForRequest(), JSON_THROW_ON_ERROR),
        );

        $response = \SDKGenerator\Runtime\JsonHydrator::decode(
            '{"id":7,"name":"Ada"}',
            \SDKGenerator\Runtime\Tests\Fixtures\DirectionalUser::class,
        );
        self::assertSame(7, $response->id);
        self::assertSame('{"id":7,"name":"Ada"}',
            json_encode($response->jsonSerializeForResponse(), JSON_THROW_ON_ERROR));

        $nested = \SDKGenerator\Runtime\JsonHydrator::decode(
            '{"result":true,"user":{"id":7,"name":"Ada"}}',
            \SDKGenerator\Runtime\Tests\Fixtures\DirectionalEnvelope::class,
        );
        self::assertSame(7, $nested->user->id);
        self::assertTrue($nested->result);

        // Reading an answer checks each model as it is built, not the wire direction: a readOnly field
        // that is absent is caught only by an explicit check.
        $partial = \SDKGenerator\Runtime\JsonHydrator::decode(
            '{"result":true,"user":{"name":"Ada"}}',
            \SDKGenerator\Runtime\Tests\Fixtures\DirectionalEnvelope::class,
        );
        $this->expectException(\UnexpectedValueException::class);
        $partial->validateForResponse();
    }

    public function testRequestDirectionRequiresWriteOnlyFieldEvenOnNeutralDto(): void
    {
        $body = new \SDKGenerator\Runtime\Tests\Fixtures\DirectionalUser((object) ['name' => 'Ada']);
        $this->expectException(\UnexpectedValueException::class);
        $body->validateForRequest();
    }

}
