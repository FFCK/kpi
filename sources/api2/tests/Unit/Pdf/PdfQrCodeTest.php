<?php

namespace App\Tests\Unit\Pdf;

use App\Pdf\PdfQrCode;
use PHPUnit\Framework\TestCase;

/** Campaign of the QR codes printed by KPI (FEATURE_ANALYTICS.md § 6.6). */
final class PdfQrCodeTest extends TestCase
{
    public function testAnEventPosterIsTaggedWithItsEvent(): void
    {
        self::assertSame(
            'https://app.kayak-polo.info/event/77?mtm_campaign=qrcode&mtm_medium=qr&mtm_source=affiche&mtm_content=evt-77',
            PdfQrCode::tracked('https://app.kayak-polo.info/event/77', PdfQrCode::SOURCE_POSTER, 'evt-77'),
            'ANA-19',
        );
    }

    public function testAPublicPdfIsTaggedWithoutContent(): void
    {
        self::assertSame(
            'https://www.kayak-polo.info/competitions/2027/N1H/ranking?mtm_campaign=qrcode&mtm_medium=qr&mtm_source=pdf',
            PdfQrCode::tracked('https://www.kayak-polo.info/competitions/2027/N1H/ranking', PdfQrCode::SOURCE_PDF),
            'ANA-20',
        );
    }

    public function testAnAddressWithAQueryGetsTheCampaignAfterIt(): void
    {
        self::assertSame(
            'https://www.kayak-polo.info/games?event=77&mtm_campaign=qrcode&mtm_medium=qr&mtm_source=pdf',
            PdfQrCode::tracked('https://www.kayak-polo.info/games?event=77', PdfQrCode::SOURCE_PDF),
        );
    }
}
