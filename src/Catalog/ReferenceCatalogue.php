<?php

declare(strict_types=1);

namespace App\Catalog;

/**
 * Brands and models commonly sold in Tunisia: the starting reference list.
 *
 * Used to seed the database and to fill the car form.
 */
final class ReferenceCatalogue
{
    public const BODY_TYPES = [
        'sedan' => 'Berline',
        'hatchback' => 'Citadine',
        'suv' => 'SUV',
        'coupe' => 'Coupé',
        'convertible' => 'Cabriolet',
        'station_wagon' => 'Break',
        'minivan' => 'Monospace',
        'pickup' => 'Pick-up',
        'van' => 'Utilitaire',
    ];

    public const FUEL_TYPES = [
        'petrol' => 'Essence',
        'diesel' => 'Diesel',
        'hybrid' => 'Hybride',
        'plug_in_hybrid' => 'Hybride rechargeable',
        'electric' => 'Électrique',
        'lpg' => 'GPL',
    ];

    public const TRANSMISSIONS = [
        'manual' => 'Manuelle',
        'automatic' => 'Automatique',
    ];

    public const CONDITIONS = [
        'new' => 'Neuf',
        'used' => 'Occasion',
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

}
