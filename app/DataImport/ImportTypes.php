<?php

namespace App\DataImport;

use App\DataImport\Types;
use App\Models\Tenant\User;

/** Every spreadsheet import TTMed offers, in the order a new centre should load them. */
class ImportTypes
{
    public const CLASSES = [
        Types\InsuranceProvidersType::class,
        Types\PatientsType::class,
        Types\AllergiesType::class,
        Types\ConditionsType::class,
        Types\MedicationsType::class,
        Types\SurgeriesType::class,
        Types\FamilyHistoryType::class,
        Types\VitalsType::class,
        Types\VisitsType::class,
        Types\ImmunisationsType::class,
        Types\LabResultsType::class,
        Types\SuppliersType::class,
        Types\InventoryItemsType::class,
        Types\OpeningStockType::class,
        Types\ServicesType::class,
    ];

    private static array $made = [];

    /** @return array<string, ImportType> */
    public static function all(): array
    {
        $out = [];
        foreach (self::CLASSES as $c) {
            $t = self::$made[$c] ??= new $c();
            $out[$t->key()] = $t;
        }
        return $out;
    }

    public static function has(string $key): bool
    {
        return isset(self::all()[$key]);
    }

    public static function get(string $key): ImportType
    {
        return self::all()[$key] ?? throw new ImportException('Unknown import type.');
    }

    public static function allowed(User $user, ImportType $t): bool
    {
        if (!$user->hasPermission('data.import')) return false;
        foreach ($t->permissions() as $p) if (!$user->hasPermission($p)) return false;
        return true;
    }

    /** @return array<string, array<string, ImportType>> grouped, only the ones this user may run */
    public static function forUser(User $user): array
    {
        $out = [];
        foreach (self::all() as $k => $t) if (self::allowed($user, $t)) $out[$t->group()][$k] = $t;
        return $out;
    }
}
