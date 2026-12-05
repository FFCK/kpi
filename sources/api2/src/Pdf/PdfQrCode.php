<?php

namespace App\Pdf;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\SvgWriter;

/** QR code of a public PDF towards its equivalent page of the public website (§ 8.4, PDF-DESIGN-08). */
final class PdfQrCode
{
    public const FILE = 'qrcode.svg';

    /** Where the QR code is printed: the event posters, or the footer of a public PDF (FEATURE_ANALYTICS.md § 6.6). */
    public const SOURCE_POSTER = 'affiche';
    public const SOURCE_PDF = 'pdf';

    private const SIZE = 240;

    private const CAMPAIGN = ['mtm_campaign' => 'qrcode', 'mtm_medium' => 'qr'];

    /** The address to encode: the printed one, tagged so that Matomo counts the scans (ANA-19, ANA-20). */
    public static function tracked(string $url, string $source, ?string $content = null): string
    {
        $campaign = [...self::CAMPAIGN, 'mtm_source' => $source];
        if ($content !== null) {
            $campaign['mtm_content'] = $content;
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($campaign, '', '&', PHP_QUERY_RFC3986);
    }

    public static function svg(string $url): string
    {
        return (new Builder())->build(
            writer: new SvgWriter(),
            data: $url,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: self::SIZE,
            margin: 0,
        )->getString();
    }
}
