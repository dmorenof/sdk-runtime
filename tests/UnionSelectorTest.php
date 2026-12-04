<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests;

use SDKGenerator\Runtime\AnyOf;
use SDKGenerator\Runtime\DTO;
use SDKGenerator\Runtime\OneOf;
use PHPUnit\Framework\TestCase;

class SelectorCustomer extends DTO
{
    public const array REQUIRED_FIELDS = ['id', 'object', 'created'];
    public string $id;
    public string $object;
    public int $created;
    public ?string $email;
}

class SelectorDeletedCustomer extends DTO
{
    public const array REQUIRED_FIELDS = ['id', 'object', 'deleted'];
    public string $id;
    public string $object;
    public bool $deleted;
}

class SelectorExpandableCustomer extends AnyOf
{
    protected const array TYPES = ['string', SelectorCustomer::class, SelectorDeletedCustomer::class];
    protected const array SELECTOR = [
        ['json' => ['string'], 'rules' => ['maxLength' => 10]],
        ['json' => ['object'], 'required' => ['created', 'id', 'object'], 'enum' => ['object' => ['customer']]],
        ['json' => ['object'], 'required' => ['deleted', 'id', 'object'], 'enum' => ['deleted' => [true], 'object' => ['customer']]],
    ];
}

class SelectorPet extends DTO
{
    public const array REQUIRED_FIELDS = ['name'];
    public string $name;
}

class SelectorCat extends SelectorPet
{
    public ?bool $hunts;
}

class SelectorDog extends SelectorPet
{
    public ?int $packSize;
}

/** Cat and Dog differ in no member they require: a value that fits both is built as the Pet they share. */
class SelectorPetChoice extends OneOf
{
    protected const array TYPES = [SelectorCat::class, SelectorDog::class];
    protected const array SELECTOR = [
        ['json' => ['object'], 'required' => ['name'], 'members' => ['hunts', 'name']],
        ['json' => ['object'], 'required' => ['name'], 'members' => ['name', 'packSize']],
    ];
    protected const string FALLBACK = SelectorPet::class;
}

class SelectorTaggedPetChoice extends OneOf
{
    protected const array TYPES = [SelectorCat::class, SelectorDog::class];
    protected const array SELECTOR = [
        ['json' => ['object'], 'required' => ['name'], 'members' => ['hunts', 'name']],
        ['json' => ['object'], 'required' => ['name'], 'members' => ['name', 'packSize']],
    ];
    protected const string FALLBACK = SelectorPet::class;
    protected const string DISCRIMINATOR_PROPERTY = 'kind';
    protected const array DISCRIMINATOR_MAPPING = ['cat' => SelectorCat::class, 'dog' => SelectorDog::class];
}

class SelectorUnrelatedChoice extends OneOf
{
    protected const array TYPES = [SelectorCat::class, SelectorDog::class];
    protected const array SELECTOR = [
        ['json' => ['object'], 'required' => ['name'], 'members' => ['hunts', 'name']],
        ['json' => ['object'], 'required' => ['name'], 'members' => ['name', 'packSize']],
    ];
}

/** Pet and Cat: one declares all the other does and more. */
class SelectorNestedChoice extends OneOf
{
    protected const array TYPES = [SelectorCat::class, SelectorPet::class];
    protected const array SELECTOR = [
        ['json' => ['object'], 'required' => ['name'], 'members' => ['hunts', 'name']],
        ['json' => ['object'], 'required' => ['name'], 'members' => ['name']],
    ];
}

class SelectorNumberOrNull extends OneOf
{
    protected const array TYPES = ['float', 'null'];
    protected const array SELECTOR = [['json' => ['number']], ['json' => ['null']]];
}

class SelectorCharge extends DTO
{
    public ?SelectorExpandableCustomer $customer;
}

final class UnionSelectorTest extends TestCase
{
    public function testANullableUnionPropertyTakesNullWithoutANullBranch(): void
    {
        $charge = DTO::readingResponse(static fn () => new SelectorCharge((object) ['customer' => null]));
        self::assertNull($charge->customer);
    }

    public function testTheJsonTypeAloneChoosesTheBranch(): void
    {
        $union = SelectorExpandableCustomer::fromValue('cus_1');
        self::assertSame(['cus_1'], $union->matchedVariants());
        self::assertSame(3.0, SelectorNumberOrNull::fromValue(3)->matchedVariants()[0]);
        self::assertSame([null], SelectorNumberOrNull::fromValue(null)->matchedVariants());
    }

    public function testRequiredMembersAndFixedValuesTellObjectsApart(): void
    {
        $customer = SelectorExpandableCustomer::fromValue((object) ['id' => 'cus_1', 'object' => 'customer', 'created' => 1]);
        self::assertCount(1, $customer->matchedVariants());
        self::assertInstanceOf(SelectorCustomer::class, $customer->matchedVariants()[0]);

        // Read as an API's answer (no required-field check), the tombstone still only carries the deleted marks.
        $deleted = DTO::readingResponse(static fn () => SelectorExpandableCustomer::fromValue(
            (object) ['id' => 'cus_1', 'object' => 'customer', 'deleted' => true],
        ));
        self::assertCount(1, $deleted->matchedVariants());
        self::assertInstanceOf(SelectorDeletedCustomer::class, $deleted->matchedVariants()[0]);
    }

    public function testScalarRulesStillCount(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        SelectorExpandableCustomer::fromValue('a string longer than ten');
    }

    public function testAValueWithNoBranchIsRefused(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Expected at least one anyOf match');
        SelectorExpandableCustomer::fromValue((object) ['id' => 'x', 'object' => 'invoice', 'created' => 1]);
    }

    public function testAmbiguousOneOfBuildsTheSharedType(): void
    {
        $pet = SelectorPetChoice::fromValue((object) ['name' => 'Tom']);
        self::assertCount(1, $pet->matchedVariants());
        self::assertSame(SelectorPet::class, $pet->matchedVariants()[0]::class);
        self::assertSame('{"name":"Tom"}', json_encode($pet, JSON_THROW_ON_ERROR));
    }

    public function testTheBranchThatDeclaresMostOfTheValueIsBuilt(): void
    {
        $cat = DTO::readingResponse(static fn () => SelectorPetChoice::fromValue((object) ['name' => 'Tom', 'hunts' => true]));
        self::assertSame(SelectorCat::class, $cat->matchedVariants()[0]::class);
        $dog = DTO::readingResponse(static fn () => SelectorUnrelatedChoice::fromValue((object) ['name' => 'Rex', 'packSize' => 3]));
        self::assertSame(SelectorDog::class, $dog->matchedVariants()[0]::class);
    }

    public function testAValueThatShowsNothingThatDecidesIsRefusedWithoutASharedModel(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('does not show which of');
        DTO::readingResponse(static fn () => SelectorUnrelatedChoice::fromValue((object) ['name' => 'Rex']));
    }

    public function testTheNarrowestBranchThatExplainsTheValueIsBuilt(): void
    {
        $plain = DTO::readingResponse(static fn () => SelectorNestedChoice::fromValue((object) ['name' => 'Tom']));
        self::assertSame(SelectorPet::class, $plain->matchedVariants()[0]::class);
        $cat = DTO::readingResponse(static fn () => SelectorNestedChoice::fromValue((object) ['name' => 'Tom', 'hunts' => true, 'unknown' => 1]));
        self::assertSame(SelectorCat::class, $cat->matchedVariants()[0]::class);
    }

    public function testDeclaredTagWinsAndAnUntaggedValueFallsBack(): void
    {
        $dog = DTO::readingResponse(static fn () => SelectorTaggedPetChoice::fromValue((object) ['name' => 'Rex', 'kind' => 'dog']));
        self::assertInstanceOf(SelectorDog::class, $dog->matchedVariants()[0]);
        $pet = DTO::readingResponse(static fn () => SelectorTaggedPetChoice::fromValue((object) ['name' => 'Rex']));
        self::assertSame(SelectorPet::class, $pet->matchedVariants()[0]::class);
    }

    public function testAMutationThatErasesTheMarksIsCaughtOnSerialization(): void
    {
        $union = SelectorExpandableCustomer::fromValue((object) ['id' => 'cus_1', 'object' => 'customer', 'created' => 1]);
        $customer = $union->matchedVariants()[0];
        self::assertInstanceOf(SelectorCustomer::class, $customer);
        $customer->object = 'invoice';
        $this->expectException(\UnexpectedValueException::class);
        $union->jsonSerialize();
    }
}
