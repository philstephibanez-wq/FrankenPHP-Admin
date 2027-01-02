<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Drapeaux UE en SVG inline (24 pays, 20x14) — aucun emoji, rendu garanti.
 */
final class LocaleFlagExtension extends AbstractExtension
{
    /** @var array<string, string> code ISO 3166-1 alpha-2 (min.) -> contenu SVG (sans la balise englobante) */
    private const FLAGS = [
        'at' => '<rect width="20" height="14" fill="#EF3340"/><rect y="4.67" width="20" height="4.66" fill="#fff"/>',
        'be' => '<rect width="20" height="14" fill="#FDDA24"/><rect width="6.67" height="14" fill="#000"/><rect x="13.33" width="6.67" height="14" fill="#EF3340"/>',
        'bg' => '<rect width="20" height="14" fill="#fff"/><rect y="4.67" width="20" height="4.66" fill="#00966E"/><rect y="9.33" width="20" height="4.67" fill="#D62612"/>',
        'hr' => '<rect width="20" height="14" fill="#fff"/><rect y="4.67" width="20" height="4.66" fill="#FF0000"/><rect y="9.33" width="20" height="4.67" fill="#171796"/>',
        'cy' => '<rect width="20" height="14" fill="#fff"/><path d="M5 6 Q10 4 15 6 Q13 8 10 8.5 Q7 8 5 6Z" fill="#D57800"/>',
        'cz' => '<rect width="20" height="14" fill="#fff"/><rect y="7" width="20" height="7" fill="#D7141A"/><path d="M0 0 L10 7 L0 14Z" fill="#11457E"/>',
        'dk' => '<rect width="20" height="14" fill="#C8102E"/><rect x="6" width="2" height="14" fill="#fff"/><rect y="6" width="20" height="2" fill="#fff"/>',
        'ee' => '<rect width="20" height="14" fill="#0072CE"/><rect y="4.67" width="20" height="4.66" fill="#000"/><rect y="9.33" width="20" height="4.67" fill="#fff"/>',
        'fi' => '<rect width="20" height="14" fill="#fff"/><rect x="6" width="3" height="14" fill="#002F6C"/><rect y="5.5" width="20" height="3" fill="#002F6C"/>',
        'fr' => '<rect width="20" height="14" fill="#fff"/><rect width="6.67" height="14" fill="#002654"/><rect x="13.33" width="6.67" height="14" fill="#CE1126"/>',
        'de' => '<rect width="20" height="14" fill="#000"/><rect y="4.67" width="20" height="4.66" fill="#DD0000"/><rect y="9.33" width="20" height="4.67" fill="#FFCE00"/>',
        'gr' => '<rect width="20" height="14" fill="#0D5EAF"/><g fill="#fff"><rect y="1.55" width="20" height="1.56"/><rect y="4.67" width="20" height="1.56"/><rect y="7.78" width="20" height="1.56"/><rect y="10.89" width="20" height="1.56"/></g><rect width="7.78" height="7.78" fill="#0D5EAF"/><rect x="3.11" width="1.56" height="7.78" fill="#fff"/><rect y="3.11" width="7.78" height="1.56" fill="#fff"/>',
        'hu' => '<rect width="20" height="14" fill="#CE2939"/><rect y="4.67" width="20" height="4.66" fill="#fff"/><rect y="9.33" width="20" height="4.67" fill="#477050"/>',
        'ie' => '<rect width="20" height="14" fill="#fff"/><rect width="6.67" height="14" fill="#169B62"/><rect x="13.33" width="6.67" height="14" fill="#FF883E"/>',
        'it' => '<rect width="20" height="14" fill="#fff"/><rect width="6.67" height="14" fill="#009246"/><rect x="13.33" width="6.67" height="14" fill="#CE2B37"/>',
        'lv' => '<rect width="20" height="14" fill="#9E3039"/><rect y="5.6" width="20" height="2.8" fill="#fff"/>',
        'lt' => '<rect width="20" height="14" fill="#FDB913"/><rect y="4.67" width="20" height="4.66" fill="#006A44"/><rect y="9.33" width="20" height="4.67" fill="#C1272D"/>',
        'lu' => '<rect width="20" height="14" fill="#EF3340"/><rect y="4.67" width="20" height="4.66" fill="#fff"/><rect y="9.33" width="20" height="4.67" fill="#00A1DE"/>',
        'mt' => '<rect width="20" height="14" fill="#fff"/><rect x="10" width="10" height="14" fill="#CF142B"/><path d="M2 2 h2 v2 h-2z" fill="#98A4AE"/>',
        'nl' => '<rect width="20" height="14" fill="#21468B"/><rect y="4.67" width="20" height="4.66" fill="#fff"/><rect y="9.33" width="20" height="4.67" fill="#AE1C28"/>',
        'pl' => '<rect width="20" height="14" fill="#DC143C"/><rect width="20" height="7" fill="#fff"/>',
        'pt' => '<rect width="20" height="14" fill="#FF0000"/><rect width="8" height="14" fill="#006600"/>',
        'ro' => '<rect width="20" height="14" fill="#FCD116"/><rect width="6.67" height="14" fill="#002B7F"/><rect x="13.33" width="6.67" height="14" fill="#CE1126"/>',
        'sk' => '<rect width="20" height="14" fill="#fff"/><rect y="4.67" width="20" height="4.66" fill="#0B4EA2"/><rect y="9.33" width="20" height="4.67" fill="#EE1C25"/>',
        'si' => '<rect width="20" height="14" fill="#fff"/><rect y="4.67" width="20" height="4.66" fill="#005DA4"/><rect y="9.33" width="20" height="4.67" fill="#ED1C24"/>',
        'es' => '<rect width="20" height="14" fill="#F1BF00"/><rect width="20" height="3.5" fill="#AA151B"/><rect y="10.5" width="20" height="3.5" fill="#AA151B"/>',
        'se' => '<rect width="20" height="14" fill="#006AA7"/><rect x="6" width="2.5" height="14" fill="#FECC02"/><rect y="5.75" width="20" height="2.5" fill="#FECC02"/>',
        'gb' => '<rect width="20" height="14" fill="#012169"/><path d="M0 0 L20 14 M20 0 L0 14" stroke="#fff" stroke-width="2.8"/><path d="M0 0 L20 14 M20 0 L0 14" stroke="#C8102E" stroke-width="1.2"/><rect x="8.5" width="3" height="14" fill="#fff"/><rect y="5.5" width="20" height="3" fill="#fff"/><rect x="9.25" width="1.5" height="14" fill="#C8102E"/><rect y="6.25" width="20" height="1.5" fill="#C8102E"/>',
    ];

    public function getFilters(): array
    {
        return [
            new TwigFilter('flag_svg', $this->flagSvg(...), ['is_safe' => ['html']]),
        ];
    }

    /**
     * Retourne un <svg> inline 20x14 pour le code pays donné (partie après le tiret de la locale).
     */
    public function flagSvg(string $countryCode): string
    {
        $code = strtolower(substr($countryCode, 0, 2));
        $body = self::FLAGS[$code] ?? '<rect width="20" height="14" fill="#666"/>';

        return '<svg width="18" height="13" viewBox="0 0 20 14" style="border-radius:2px;flex:none;" aria-hidden="true"><g>' . $body . '</g></svg>';
    }
}
