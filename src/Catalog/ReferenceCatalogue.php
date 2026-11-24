<?php

declare(strict_types=1);

namespace App\Catalog;

/**
 * Brands and models commonly sold in Tunisia: the starting reference list.
 *
 * Used to seed the database (AppFixtures) and, until the catalogue reads from the database
 * (Phase 6), to fill the brand selector of the homepage search. Administrators manage the real
 * list in the Brand / CarModel tables from Phase 5 on.
 */
final class ReferenceCatalogue
{
    /** Budget ceilings offered by the search forms, in TND. */
    public const BUDGET_STEPS = [75000, 150000, 250000, 400000, 700000];

    /**
     * The colours offered on the form of a listing (the name is what is stored and shown), with the colour of its
     * swatch. Most common first.
     *
     * @var array<string, string> name => hexadecimal colour
     */
    public const COLORS = [
        'Blanc' => '#f4f4f2',
        'Noir' => '#111113',
        'Gris' => '#7d7f84',
        'Argent' => '#c3c6cb',
        'Bleu' => '#2149b8',
        'Rouge' => '#c8202f',
        'Vert' => '#2f7d4f',
        'Jaune' => '#e8c21a',
        'Orange' => '#e87d1e',
        'Marron' => '#6b4423',
        'Beige' => '#d9c7a3',
        'Bordeaux' => '#6d1a2a',
        'Violet' => '#6a3fa0',
        'Or' => '#c9a227',
    ];

    /** The 24 governorates of Tunisia, offered as the region of a listing. */
    public const GOVERNORATES = [
        'Ariana', 'Béja', 'Ben Arous', 'Bizerte', 'Gabès', 'Gafsa', 'Jendouba', 'Kairouan',
        'Kasserine', 'Kébili', 'Le Kef', 'Mahdia', 'La Manouba', 'Médenine', 'Monastir', 'Nabeul',
        'Sfax', 'Sidi Bouzid', 'Siliana', 'Sousse', 'Tataouine', 'Tozeur', 'Tunis', 'Zaghouan',
    ];

    /** @var array<string, list<string>> brand => models */
    public const BRANDS = [
        'Peugeot' => ['208', '308', '2008', '3008', 'Partner'],
        'Renault' => ['Clio', 'Symbol', 'Megane', 'Captur', 'Kadjar'],
        'Volkswagen' => ['Polo', 'Golf', 'Tiguan', 'Passat', 'Caddy'],
        'Kia' => ['Picanto', 'Rio', 'Sportage', 'Sorento', 'Stonic'],
        'Hyundai' => ['i10', 'i20', 'Accent', 'Tucson', 'Creta'],
        'Toyota' => ['Yaris', 'Corolla', 'Hilux', 'RAV4', 'Yaris Cross'],
        'Mercedes-Benz' => ['Classe A', 'Classe C', 'Classe E', 'Classe S', 'GLC'],
        'BMW' => ['Série 1', 'Série 3', 'X1', 'X3', 'X5'],
        'Audi' => ['A3', 'A4', 'Q3', 'Q5', 'Q8'],
        'Porsche' => ['911', '718 Cayman', 'Macan', 'Cayenne'],
        'Aston Martin' => ['DB11'],
        'Lamborghini' => ['Huracán'],
        'Fiat' => ['500', 'Tipo', 'Panda'],
        'Citroën' => ['C3', 'C4', 'C3 Aircross', 'Berlingo'],
        'Seat' => ['Ibiza', 'Leon', 'Arona'],
        'Suzuki' => ['Swift', 'Celerio', 'Vitara'],
        'MG' => ['ZS', 'MG5', 'HS'],
        'Chery' => ['Tiggo 7 Pro', 'Tiggo 4 Pro', 'Arrizo 5'],
    ];

    /**
     * @return list<string> brand names, alphabetical (French collation)
     */
    public static function brandNames(): array
    {
        $names = array_keys(self::BRANDS);
        $collator = new \Collator('fr_FR');
        $collator->sort($names);

        return $names;
    }
}
