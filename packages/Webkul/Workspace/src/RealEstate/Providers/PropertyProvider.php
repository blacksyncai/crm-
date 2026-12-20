<?php

namespace Webkul\Workspace\RealEstate\Providers;

/** A property data source. Each method returns normalised arrays (see RentCast for the shape) or null when unknown. */
interface PropertyProvider
{
    public function key(): string;

    /** What this provider can supply: facts, ownership, sale_history, valuation, rent, comps, listings, parcels, area_search. */
    public function capabilities(): array;

    public function configured(): bool;

    public function lookup(string $address): ?array;

    public function valuation(array $property): ?array;

    public function listing(array $property): ?array;
}
