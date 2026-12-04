<?php

namespace App\Tests\Unit\Cms;

use App\Cms\BodyMedia;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** CMS-16 / CMS-17 : les images de la médiathèque du corps public portent le texte alternatif et le crédit de leur fiche. */
final class BodyMediaTest extends TestCase
{
    private const MEDIA = [
        '2026/11/a.jpg' => ['alt_fr' => 'Équipe de France', 'alt_en' => 'French team', 'credit' => ''],
        '2026/11/b.jpg' => ['alt_fr' => 'Podium', 'alt_en' => '', 'credit' => 'Jean Dupont'],
        '2026/11/c.jpg' => ['alt_fr' => '', 'alt_en' => '', 'credit' => '© FFCK'],
        '2026/11/d.jpg' => ['alt_fr' => 'D', 'alt_en' => '', 'credit' => '<b>X</b> & Y'],
    ];

    private const CREDIT_B = '<span class="kpi-media-credit">© Jean Dupont</span>';

    /** @return iterable<string, array{string, string, string}> */
    public static function cases(): iterable
    {
        // CMS-16
        yield 'alt of the library replaces the stored copy' => ['<img src="/media/content/2026/11/a.jpg" alt="ancien">', 'fr', '<img src="/media/content/2026/11/a.jpg" alt="Équipe de France">'];
        yield 'english alt in english' => ['<img src="/media/content/2026/11/a.jpg" alt="ancien">', 'en', '<img src="/media/content/2026/11/a.jpg" alt="French team">'];
        yield 'empty library alt keeps the stored one' => ['<p>a</p><img src="/media/content/2026/11/c.jpg" alt="stocké">', 'fr', '<p>a</p><figure><img src="/media/content/2026/11/c.jpg" alt="stocké" data-credit="© FFCK"><figcaption><span class="kpi-media-credit">© FFCK</span></figcaption></figure>'];
        yield 'version query ignored' => ['<img src="/media/content/2026/11/a.jpg?v=12ab" alt="">', 'fr', '<img src="/media/content/2026/11/a.jpg?v=12ab" alt="Équipe de France">'];
        yield 'image outside the library untouched' => ['<p><img src="https://example.org/x.jpg" alt="x"></p>', 'fr', '<p><img src="https://example.org/x.jpg" alt="x"></p>'];
        yield 'unknown media untouched' => ['<img src="/media/content/2026/11/zz.jpg" alt="z">', 'fr', '<img src="/media/content/2026/11/zz.jpg" alt="z">'];
        // CMS-17
        yield 'english alt falls back to french, credit under a lone image' => ['<img src="/media/content/2026/11/b.jpg" alt="">', 'en', '<figure><img src="/media/content/2026/11/b.jpg" alt="Podium" data-credit="© Jean Dupont"><figcaption>' . self::CREDIT_B . '</figcaption></figure>'];
        yield 'image alone in its link: the link goes in the figure' => ['<a href="/news/x"><img src="/media/content/2026/11/b.jpg" alt=""></a>', 'fr', '<figure><a href="/news/x"><img src="/media/content/2026/11/b.jpg" alt="Podium" data-credit="© Jean Dupont"></a><figcaption>' . self::CREDIT_B . '</figcaption></figure>'];
        yield 'paragraph holding only the image becomes the figure' => ['<p> <a href="/x"><img src="/media/content/2026/11/b.jpg" alt=""></a> </p>', 'fr', '<figure><a href="/x"><img src="/media/content/2026/11/b.jpg" alt="Podium" data-credit="© Jean Dupont"></a><figcaption>' . self::CREDIT_B . '</figcaption></figure>'];
        yield 'caption of an existing figure followed by the credit' => ['<figure><img src="/media/content/2026/11/b.jpg" alt=""><figcaption>Finale</figcaption></figure>', 'fr', '<figure><img src="/media/content/2026/11/b.jpg" alt="Podium" data-credit="© Jean Dupont"><figcaption>Finale' . self::CREDIT_B . '</figcaption></figure>'];
        yield 'existing figure without caption gets one' => ['<figure><img src="/media/content/2026/11/b.jpg" alt=""></figure>', 'fr', '<figure><img src="/media/content/2026/11/b.jpg" alt="Podium" data-credit="© Jean Dupont"><figcaption>' . self::CREDIT_B . '</figcaption></figure>'];
        yield 'image in a cell' => ['<table><tbody><tr><td><img src="/media/content/2026/11/b.jpg" alt=""></td></tr></tbody></table>', 'fr', '<table><tbody><tr><td><figure><img src="/media/content/2026/11/b.jpg" alt="Podium" data-credit="© Jean Dupont"><figcaption>' . self::CREDIT_B . '</figcaption></figure></td></tr></tbody></table>'];
        yield 'image within a text: inline wrapper, no figure in a paragraph' => ['<p>Avant <img src="/media/content/2026/11/b.jpg" alt=""> après</p>', 'fr', '<p>Avant <span class="kpi-figure"><img src="/media/content/2026/11/b.jpg" alt="Podium" data-credit="© Jean Dupont">' . self::CREDIT_B . '</span> après</p>'];
        yield 'credit escaped' => ['<img src="/media/content/2026/11/d.jpg" alt="">', 'fr', '<figure><img src="/media/content/2026/11/d.jpg" alt="D" data-credit="© &lt;b&gt;X&lt;/b&gt; &amp; Y"><figcaption><span class="kpi-media-credit">© &lt;b&gt;X&lt;/b&gt; &amp; Y</span></figcaption></figure>'];
        yield 'empty body' => ['', 'fr', ''];
    }

    #[DataProvider('cases')]
    public function testCompletesLibraryImages(string $html, string $language, string $expected): void
    {
        self::assertSame($expected, BodyMedia::completeWith($html, self::MEDIA, $language));
    }

    public function testPathsOfTheLibraryImages(): void
    {
        self::assertSame(
            ['2026/11/a.jpg', '2026/11/b c.jpg'],
            BodyMedia::imagePaths('<img src="/media/content/2026/11/a.jpg?v=1"><img src="https://x.org/y.jpg"><a href="/media/content/2026/11/doc.pdf">d</a><img src="/media/content/2026/11/b%20c.jpg">'),
        );
    }
}
