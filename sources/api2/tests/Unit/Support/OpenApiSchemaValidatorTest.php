<?php

namespace App\Tests\Unit\Support;

use App\Tests\Support\OpenApiSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * Le validateur des tests de contrat OpenAPI : s'il laissait tout passer, le contrat ne protégerait rien.
 */
final class OpenApiSchemaValidatorTest extends TestCase
{
    private const DOCUMENT = [
        'components' => [
            'schemas' => [
                'Team' => [
                    'type' => 'object',
                    'required' => ['id', 'label'],
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'label' => ['type' => 'string'],
                        'logo' => ['type' => ['string', 'null']],
                        'status' => ['type' => 'string', 'enum' => ['ATT', 'ON', 'END']],
                    ],
                ],
            ],
        ],
    ];

    private OpenApiSchemaValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new OpenApiSchemaValidator(self::DOCUMENT);
    }

    /** @return list<string> */
    private function errors(string $json, array $schema): array
    {
        return $this->validator->validate(json_decode($json, false, 512, JSON_THROW_ON_ERROR), $schema);
    }

    public function testAValueMatchingTheReferencedSchemaIsValid(): void
    {
        self::assertSame([], $this->errors(
            '[{"id": 1, "label": "Acigné", "logo": null, "status": "ON", "extra": true}]',
            ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Team']],
        ));
    }

    public function testAMissingRequiredPropertyIsReportedWithItsPath(): void
    {
        self::assertSame(
            ['$[0]: missing required property "label"'],
            $this->errors('[{"id": 1}]', ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Team']]),
        );
    }

    public function testAWrongTypeIsReported(): void
    {
        self::assertSame(
            ['$.id: expected integer, got string'],
            $this->errors('{"id": "1", "label": "A"}', ['$ref' => '#/components/schemas/Team']),
        );
    }

    public function testNullIsOnlyAcceptedWhereTheSchemaAllowsIt(): void
    {
        self::assertSame([], $this->errors('{"id": 1, "label": "A", "logo": null}', ['$ref' => '#/components/schemas/Team']));
        self::assertSame(
            ['$.label: null is not allowed'],
            $this->errors('{"id": 1, "label": null}', ['$ref' => '#/components/schemas/Team']),
        );
        self::assertSame([], $this->errors('null', ['anyOf' => [['$ref' => '#/components/schemas/Team'], ['type' => 'null']]]));
    }

    public function testAValueOutsideTheEnumIsReported(): void
    {
        self::assertSame(
            ['$.status: "LIVE" is not one of ["ATT","ON","END"]'],
            $this->errors('{"id": 1, "label": "A", "status": "LIVE"}', ['$ref' => '#/components/schemas/Team']),
        );
    }

    public function testAnEmptyJsonArrayIsNotAnObject(): void
    {
        self::assertSame(['$: expected object, got array'], $this->errors('[]', ['type' => 'object']));
        self::assertSame([], $this->errors('{}', ['type' => 'object']));
    }

    public function testAnIntegralFloatIsAnInteger(): void
    {
        self::assertSame([], $this->errors('1.0', ['type' => 'integer']));
        self::assertSame(['$: expected integer, got float'], $this->errors('1.5', ['type' => 'integer']));
    }

    public function testAllOfAppliesEveryPart(): void
    {
        $schema = ['allOf' => [
            ['$ref' => '#/components/schemas/Team'],
            ['type' => 'object', 'required' => ['ranking'], 'properties' => ['ranking' => ['type' => 'array']]],
        ]];

        self::assertSame([], $this->errors('{"id": 1, "label": "A", "ranking": []}', $schema));
        self::assertSame(['$: missing required property "ranking"'], $this->errors('{"id": 1, "label": "A"}', $schema));
    }

    public function testUndocumentedPropertiesAreRejectedOnlyWhenTheSchemaClosesTheObject(): void
    {
        self::assertSame(
            ['$.extra: property not documented'],
            $this->errors('{"extra": 1}', ['type' => 'object', 'additionalProperties' => false]),
        );
        self::assertSame(
            ['$.a: expected integer, got string'],
            $this->errors('{"a": "x"}', ['type' => 'object', 'additionalProperties' => ['type' => 'integer']]),
        );
    }

    /** Un mot-clé non lu ferait passer n'importe quelle réponse : il est signalé, pas ignoré. */
    public function testAnUnsupportedKeywordIsReportedRatherThanIgnored(): void
    {
        self::assertSame(
            ['$: unsupported schema keyword(s) minimum'],
            $this->errors('0', ['type' => 'integer', 'minimum' => 1]),
        );
    }
}
