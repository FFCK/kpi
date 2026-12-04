<?php

namespace App\Cms;

/**
 * Images de la médiathèque dans le corps public d'un article ou d'une page (FEATURE_CMS.md § 3.2, CMS-16, CMS-17) :
 * la fiche du média reste la source du texte alternatif et du crédit. À la lecture, chaque image dont l'adresse est
 * celle d'un média reçoit le texte alternatif de la fiche dans la langue demandée et, s'il y en a un, son crédit
 * dessous. Le HTML enregistré n'est jamais modifié.
 */
final class BodyMedia
{
    private const CREDIT_CLASS = 'kpi-media-credit';
    private const INLINE_FIGURE_CLASS = 'kpi-figure';
    private const COPYRIGHT = '©';
    /** Éléments qui peuvent contenir une figure : ailleurs (paragraphe, titre…), le crédit suit l'image en ligne. */
    private const FLOW_CONTAINERS = ['div', 'td', 'th', 'li', 'blockquote'];
    private const ROOT_ID = 'kpi-root';

    public function __construct(private readonly MediaRepository $media)
    {
    }

    public function complete(string $html, string $language): string
    {
        $paths = self::imagePaths($html);

        return $paths === [] ? $html : self::completeWith($html, $this->media->findByPaths($paths), $language);
    }

    /** @return list<string> chemins (relatifs à content/) des images de la médiathèque citées par le HTML */
    public static function imagePaths(string $html): array
    {
        preg_match_all('~<img\b[^>]*\ssrc="([^"]*)"~i', $html, $matches);

        return array_values(array_unique(array_filter(array_map(self::path(...), $matches[1]))));
    }

    /** @param array<string, array<string, mixed>> $mediaByPath fiches kp_cms_media par chemin */
    public static function completeWith(string $html, array $mediaByPath, string $language): string
    {
        if ($mediaByPath === [] || trim($html) === '') {
            return $html;
        }

        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><body><div id="' . self::ROOT_ID . '">' . $html . '</div></body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $document->getElementById(self::ROOT_ID);
        if ($root === null) {
            return $html;
        }

        foreach (iterator_to_array($document->getElementsByTagName('img')) as $image) {
            $media = $mediaByPath[self::path($image->getAttribute('src'))] ?? null;
            if ($media === null) {
                continue;
            }
            $alt = CmsRules::localized($media, 'alt', $language);
            if ($alt !== '') {
                $image->setAttribute('alt', $alt);
            }
            $credit = self::credit((string) ($media['credit'] ?? ''));
            if ($credit !== '') {
                self::addCredit($image, $credit);
            }
        }

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $document->saveHTML($child);
        }

        return $output;
    }

    /** Chemin relatif à content/ d'une adresse de média (`?v=` ignoré), ou '' pour une autre adresse. */
    private static function path(string $src): string
    {
        if (!str_starts_with($src, MediaUrls::PUBLIC_PREFIX)) {
            return '';
        }

        return rawurldecode((string) strtok(substr($src, strlen(MediaUrls::PUBLIC_PREFIX)), '?#'));
    }

    private static function credit(string $credit): string
    {
        $credit = trim($credit);

        return $credit === '' || str_starts_with($credit, self::COPYRIGHT) ? $credit : self::COPYRIGHT . ' ' . $credit;
    }

    private static function addCredit(\DOMElement $image, string $credit): void
    {
        $document = $image->ownerDocument;
        $image->setAttribute('data-credit', $credit);
        $creditElement = $document->createElement('span');
        $creditElement->setAttribute('class', self::CREDIT_CLASS);
        $creditElement->appendChild($document->createTextNode($credit));

        // The link that holds only the image moves with it.
        $block = self::soleContentOf($image, 'a') ?? $image;
        $parent = $block->parentNode;
        if ($parent instanceof \DOMElement && $parent->tagName === 'figure') {
            self::caption($parent)->appendChild($creditElement);

            return;
        }
        $paragraph = self::soleContentOf($block, 'p');
        if ($paragraph !== null || ($parent instanceof \DOMElement && in_array($parent->tagName, self::FLOW_CONTAINERS, true))) {
            $figure = $document->createElement('figure');
            ($paragraph ?? $block)->parentNode?->replaceChild($figure, $paragraph ?? $block);
            $figure->appendChild($block);
            self::caption($figure)->appendChild($creditElement);

            return;
        }
        // Within a text: no figure inside a paragraph, the credit follows the image in an inline wrapper.
        $wrapper = $document->createElement('span');
        $wrapper->setAttribute('class', self::INLINE_FIGURE_CLASS);
        $parent?->replaceChild($wrapper, $block);
        $wrapper->appendChild($block);
        $wrapper->appendChild($creditElement);
    }

    /** Parent de l'élément s'il est de ce type et ne contient rien d'autre (hormis des espaces). */
    private static function soleContentOf(\DOMElement $element, string $tag): ?\DOMElement
    {
        $parent = $element->parentNode;
        if (!$parent instanceof \DOMElement || $parent->tagName !== $tag) {
            return null;
        }
        foreach ($parent->childNodes as $child) {
            if ($child !== $element && !($child instanceof \DOMText && trim($child->textContent) === '')) {
                return null;
            }
        }

        return $parent;
    }

    private static function caption(\DOMElement $figure): \DOMElement
    {
        foreach ($figure->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->tagName === 'figcaption') {
                return $child;
            }
        }

        $caption = $figure->ownerDocument->createElement('figcaption');
        $figure->appendChild($caption);

        return $caption;
    }
}
