<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

/**
 * Shared runtime for OpenAPI anyOf/oneOf generated wrappers.
 * Generated subclasses provide only their permitted PHP types.
 */
class AnyOf implements \JsonSerializable
{
    /** @var list<string> Class names, enum names or the scalar kinds 'string', 'int', 'float', 'bool', 'null'. */
    protected const array TYPES = [];

    /** @var list<array<string, mixed>> Original branch descriptors, independent of PHP types. */
    protected const array BRANCH_SCHEMAS = [];
    /** @var array<string, array<string, mixed>> */
    protected const array SCHEMA_DEFINITIONS = [];
    /**
     * How each branch is recognized, computed when the SDK is generated: the JSON types it accepts (`json`), the members
     * an object must carry (`required`), the members limited to a few values (`enum`) and the rules of a scalar (`rules`);
     * where those do not tell branches apart, the marks of members' values (`deep`, and `items` for a list's items) and,
     * for oneOf branches still alike, the members each declares (`members`), which the value's own
     * members then decide between (see explainingBranch()).
     * A value is offered only to the branches whose marks it carries, so no schema is walked while reading.
     *
     * @var list<array{json?: list<string>, required?: list<string>, enum?: array<string, list<scalar>>, rules?: array<string, mixed>, deep?: array<string, array<string, mixed>>, items?: array<string, mixed>, members?: list<string>}>
     */
    protected const array SELECTOR = [];
    /** The model every branch extends, built when a value's members do not decide between oneOf branches. */
    protected const string FALLBACK = '';
    protected const string DISCRIMINATOR_PROPERTY = '';
    /** @var array<string, class-string> */
    protected const array DISCRIMINATOR_MAPPING = [];

    /** @param list<mixed> $matches */
    final protected function __construct(
        private readonly mixed $original,
        private readonly array $matches,
    ) {}

    public static function fromValue(mixed $value): static
    {
        $original = SchemaValidator::snapshot($value);
        if (static::SELECTOR !== []) {
            return self::fromSelectedValue($original);
        }
        if (static::BRANCH_SCHEMAS !== []) {
            return self::fromSchemaValue($original);
        }
        $matches = [];
        $failures = [];
        foreach (static::TYPES as $type) {
            try {
                $matches[] = Hydrator::hydrate($value, $type, false, static::class);
            } catch (\UnexpectedValueException|\InvalidArgumentException|\ValueError|\TypeError $exception) {
                $failures[] = $type . ': ' . $exception->getMessage();
            }
        }

        if ($matches === []) {
            try {
                static::assertMatchCount(0);
            } catch (\UnexpectedValueException $exception) {
                throw new \UnexpectedValueException(
                    $exception->getMessage() . ' ' . implode(' | ', $failures),
                    0,
                    $exception,
                );
            }
        }
        static::assertMatchCount(count($matches));
        return new static($original, $matches);
    }

    /**
     * The branch a value belongs to, without walking any schema: the declared discriminator when the value carries a
     * known tag, otherwise each branch whose marks (JSON type, required members, fixed values) the value carries and
     * whose type accepts it. A value that fits several branches of a oneOf is built as the type they share, if any.
     */
    private static function fromSelectedValue(mixed $original): static
    {
        if (static::DISCRIMINATOR_PROPERTY !== '' && $original instanceof \stdClass) {
            $tag = $original->{static::DISCRIMINATOR_PROPERTY} ?? null;
            if (is_string($tag) && isset(static::DISCRIMINATOR_MAPPING[$tag])) {
                $selected = static::DISCRIMINATOR_MAPPING[$tag];
                if (!in_array($selected, static::TYPES, true)) {
                    throw new \UnexpectedValueException('Discriminator target is not a branch of ' . static::class . '.');
                }
                return new static($original, [Hydrator::hydrate($original, $selected, false, static::class)]);
            }
        }
        $matches = [];
        $failures = [];
        $fits = [];
        foreach (static::SELECTOR as $index => $signature) {
            if (!self::carries($original, $signature, 'neutral')) {
                continue;
            }
            try {
                $matches[$index] = Hydrator::hydrate($original, static::TYPES[$index], false, static::class);
                $fits[$index] = self::declaredMembers($original, $signature);
            } catch (\UnexpectedValueException|\InvalidArgumentException|\ValueError|\TypeError $exception) {
                $failures[] = static::TYPES[$index] . ': ' . $exception->getMessage();
            }
        }
        if (count($matches) > 1 && $fits !== [] && is_a(static::class, OneOf::class, true) && !in_array(null, $fits, true)
            && $original instanceof \stdClass) {
            $matches = self::explainingBranch($original, $matches);
        }
        $matches = array_values($matches);
        if ($matches === [] && $failures !== []) {
            try {
                static::assertMatchCount(0);
            } catch (\UnexpectedValueException $exception) {
                throw new \UnexpectedValueException($exception->getMessage() . ' ' . implode(' | ', $failures), 0, $exception);
            }
        }
        static::assertMatchCount(count($matches));
        return new static($original, $matches);
    }

    /**
     * Whether a JSON value carries the marks of one branch.
     *
     * @param array{json?: list<string>, required?: list<string>, enum?: array<string, list<scalar>>, rules?: array<string, mixed>, deep?: array<string, array<string, mixed>>, items?: array<string, mixed>} $signature
     */
    private static function carries(mixed $value, array $signature, string $mode): bool
    {
        if (isset($signature['json']) && !self::hasJsonType($value, $signature['json'])) {
            return false;
        }
        if ($value instanceof \stdClass) {
            foreach ($signature['required'] ?? [] as $name) {
                if (!property_exists($value, $name)) {
                    return false;
                }
            }
            foreach ($signature['enum'] ?? [] as $name => $allowed) {
                if (property_exists($value, $name) && !in_array($value->{$name}, $allowed, true)
                    && !(is_float($value->{$name}) && in_array((int) $value->{$name}, $allowed, true) && floor($value->{$name}) === $value->{$name})) {
                    return false;
                }
            }
            foreach ($signature['deep'] ?? [] as $name => $marks) {
                /** @var array{json?: list<string>, required?: list<string>, enum?: array<string, list<scalar>>, rules?: array<string, mixed>, deep?: array<string, array<string, mixed>>, items?: array<string, mixed>} $marks */
                if (property_exists($value, $name) && $value->{$name} !== null && !self::carries($value->{$name}, $marks, $mode)) {
                    return false;
                }
            }
        }
        if (isset($signature['items']) && is_array($value)) {
            /** @var array{json?: list<string>, required?: list<string>, enum?: array<string, list<scalar>>, rules?: array<string, mixed>, deep?: array<string, array<string, mixed>>, items?: array<string, mixed>} $items */
            $items = $signature['items'];
            foreach ($value as $item) {
                if (!self::carries($item, $items, $mode)) {
                    return false;
                }
            }
        }
        if (isset($signature['rules']) && $value !== null) {
            try {
                Constraints::validate($value, $signature['rules'], 'composition', $mode);
            } catch (\UnexpectedValueException) {
                return false;
            }
        }
        return true;
    }

    /**
     * Whether a branch keeps the list of the members it declares (only branches whose marks cannot tell them apart do).
     *
     * @param array<string, mixed> $signature
     */
    private static function declaredMembers(mixed $value, array $signature): ?bool
    {
        return isset($signature['members']) && is_array($signature['members']) && $value instanceof \stdClass ? true : null;
    }

    /**
     * Among oneOf branches that no mark tells apart, the one the value's members show it is: of the branches that declare every
     * member the value has (of those any branch declares), the one whose members all the others also declare, the narrowest
     * reading that explains the value. When the value says nothing that decides (it fits branches none of which contains the other), the model they extend is built;
     * with none, the value is refused: neither the contract nor the value say which object it is.
     *
     * @param array<int, mixed> $matches Built branches, by index.
     * @return list<mixed>
     */
    private static function explainingBranch(\stdClass $value, array $matches): array
    {
        $members = [];
        foreach (array_keys($matches) as $index) {
            /** @var list<string> $declared */
            $declared = static::SELECTOR[$index]['members'] ?? [];
            $members[$index] = $declared;
        }
        $known = array_intersect(array_keys(get_object_vars($value)), array_merge(...array_values($members)));
        $covering = array_filter($members, static fn (array $declared): bool => array_diff($known, $declared) === []);
        foreach ($covering as $index => $declared) {
            $narrowest = true;
            foreach ($covering as $otherIndex => $other) {
                // Strictly narrower than every other: two branches that declare the same members are not told apart by them.
                $narrowest = $narrowest && ($otherIndex === $index
                    || (array_diff($declared, $other) === [] && array_diff($other, $declared) !== []));
            }
            if ($narrowest) {
                return [$matches[$index]];
            }
        }
        if (static::FALLBACK !== '') {
            return [Hydrator::hydrate($value, static::FALLBACK, false, static::class)];
        }
        $names = array_map(static fn (int $index): string => static::TYPES[$index], array_keys($covering === [] ? $members : $covering));
        throw new \UnexpectedValueException('The value of ' . static::class . ' does not show which of ' . implode(', ', $names)
            . ' it is: it carries none of the members that tell them apart, and the contract declares no discriminator.');
    }

    /** @param list<string> $types */
    private static function hasJsonType(mixed $value, array $types): bool
    {
        $type = match (true) {
            $value === null => 'null',
            is_string($value) => 'string',
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => is_finite($value) && floor($value) === $value ? 'integer' : 'number',
            $value instanceof \stdClass => 'object',
            is_array($value) && array_is_list($value) => 'array',
            default => '',
        };
        return in_array($type, $types, true) || ($type === 'integer' && in_array('number', $types, true));
    }

    private static function fromSchemaValue(mixed $original): static
    {
        $indexes = self::matchingIndexes($original, 'neutral');
        static::assertMatchCount(count($indexes));
        $types = [];
        foreach ($indexes as $index) {
            $types[] = static::TYPES[$index];
        }
        if (static::DISCRIMINATOR_PROPERTY !== '') {
            $selected = Discriminator::select($original, static::DISCRIMINATOR_PROPERTY, static::DISCRIMINATOR_MAPPING, static::class);
            if (!in_array($selected, $types, true)) {
                throw new \UnexpectedValueException('Discriminator target does not match the original schema at ' . static::class . '.');
            }
            $types = [$selected];
        }
        $matches = [];
        foreach ($types as $type) {
            $matches[] = Hydrator::hydrate($original, $type, false, static::class);
        }
        return new static($original, $matches);
    }

    /** @return list<int> */
    private static function matchingIndexes(mixed $value, string $mode): array
    {
        $indexes = [];
        foreach (static::BRANCH_SCHEMAS as $index => $schema) {
            if (SchemaValidator::matches($value, $schema, static::SCHEMA_DEFINITIONS, $mode)) {
                $indexes[] = $index;
            }
        }
        return $indexes;
    }

    private function currentValue(string $mode): mixed
    {
        // One selected mutable model is the outbound value. Several matching
        // variants remain alternative views of the original JSON snapshot.
        if ((static::SELECTOR !== [] || static::BRANCH_SCHEMAS !== []) && count($this->matches) === 1) {
            return SchemaValidator::snapshot(Serializer::value($this->matches[0], $mode));
        }
        return SchemaValidator::snapshot($this->original);
    }

    /** The branch a hydrated variant came from, or null when it is the shared fallback type. */
    private static function branchOf(mixed $match): ?int
    {
        foreach (static::TYPES as $index => $type) {
            $fits = match ($type) {
                'null' => $match === null,
                'string' => is_string($match),
                'int' => is_int($match),
                'float' => is_float($match) || is_int($match),
                'bool' => is_bool($match),
                'array' => is_array($match),
                default => is_object($match) && $match instanceof $type,
            };
            if ($fits) {
                return $index;
            }
        }
        return null;
    }

    /** @return list<mixed> All successfully hydrated variants, in schema order. */
    public function matchedVariants(): array
    {
        return $this->matches;
    }

    /** @internal Used by the runtime itself; not covered by the backward-compatibility promise. */
    protected static function assertMatchCount(int $count): void
    {
        if ($count < 1) {
            throw new \UnexpectedValueException('Expected at least one anyOf match for ' . static::class . '.');
        }
    }

    /** @internal Used by the runtime itself; not covered by the backward-compatibility promise. */
    public function validateForMode(string $mode): void
    {
        foreach ($this->matches as $match) {
            DTO::validateNestedValue($match, $mode);
        }
        if (static::SELECTOR !== []) {
            // The chosen branch must still be recognizable in the value as it would now be sent.
            if (count($this->matches) === 1) {
                $value = $this->currentValue($mode);
                $index = self::branchOf($this->matches[0]);
                if ($index !== null && !self::carries($value, static::SELECTOR[$index], $mode)) {
                    throw new \UnexpectedValueException('The value no longer carries the marks of its branch at ' . static::class . '.');
                }
                if (static::DISCRIMINATOR_PROPERTY !== '' && $value instanceof \stdClass && is_object($this->matches[0])) {
                    $tag = $value->{static::DISCRIMINATOR_PROPERTY} ?? null;
                    $selected = is_string($tag) ? (static::DISCRIMINATOR_MAPPING[$tag] ?? null) : null;
                    if ($selected !== null && !$this->matches[0] instanceof $selected) {
                        throw new \UnexpectedValueException('Mutated discriminator disagrees with the hydrated class at ' . static::class . '.');
                    }
                }
            }
            return;
        }
        if (static::BRANCH_SCHEMAS !== []) {
            $value = $this->currentValue($mode);
            $indexes = self::matchingIndexes($value, $mode);
            static::assertMatchCount(count($indexes));
            if (static::DISCRIMINATOR_PROPERTY !== '') {
                $selected = Discriminator::select($value, static::DISCRIMINATOR_PROPERTY, static::DISCRIMINATOR_MAPPING, static::class);
                $match = $this->matches[0];
                if (!is_object($match) || !$match instanceof $selected) {
                    throw new \UnexpectedValueException('Mutated discriminator disagrees with the hydrated class at ' . static::class . '.');
                }
            }
        }
    }

    /** @internal Called after validation by the owning DTO or map. */
    public function serializeValidatedForMode(string $mode): mixed
    {
        return $this->currentValue($mode);
    }

    public function jsonSerialize(): mixed
    {
        $this->validateForMode('neutral');
        return $this->currentValue('neutral');
    }
}