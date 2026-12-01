<?php

namespace App\Tests\Unit\Pdf;

use App\Pdf\PdfLabels;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Card column headers of the scoresheet and of the card follow-up (FEATURE_CARTON_NOIR.md § 4.4, CN-05). */
final class CardLabelsTest extends TestCase
{
    private const LABELS_FILE = __DIR__ . '/../../../config/pdf/labels.yaml';

    /** @return iterable<string, array{string, string, list<string>}> */
    public static function cardColumns(): iterable
    {
        yield 'scoresheet fr' => ['fr', 'scoresheet.card_', ['V', 'J', 'R', 'N']];
        yield 'scoresheet en' => ['en', 'scoresheet.card_', ['G', 'Y', 'R', 'B']];
        yield 'card follow-up fr' => ['fr', 'cards.', ['V', 'J', 'R', 'N']];
        yield 'card follow-up en' => ['en', 'cards.', ['G', 'Y', 'R', 'B']];
    }

    /** @param list<string> $expected */
    #[DataProvider('cardColumns')]
    public function testCardColumnsAreGreenYellowRedBlack(string $lang, string $prefix, array $expected): void
    {
        $labels = (new PdfLabels(self::LABELS_FILE))->forLanguage($lang);

        self::assertSame($expected, array_map(
            static fn (string $card): string => $labels[$prefix . $card],
            ['green', 'yellow', 'red', 'black'],
        ));
    }
}
