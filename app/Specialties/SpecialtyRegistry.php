<?php

namespace App\Specialties;

use App\Models\Tenant\StaffProfile;
use App\Models\Tenant\User;

/**
 * Discovers specialty modules in app/Specialties/Modules.
 */
final class SpecialtyRegistry
{
    /** @var array<string, SpecialtyModule>|null */
    private static ?array $modules = null;

    /** @return array<string, SpecialtyModule> keyed by module key, sorted by name */
    public static function all(): array
    {
        if (self::$modules === null) {
            $mods = [];
            foreach (glob(__DIR__ . '/Modules/*.php') as $file) {
                $class = __NAMESPACE__ . '\\Modules\\' . basename($file, '.php');
                if (class_exists($class) && is_subclass_of($class, SpecialtyModule::class)) {
                    $m = new $class();
                    $mods[$m->key()] = $m;
                }
            }
            uasort($mods, fn ($a, $b) => strcmp($a->name(), $b->name()));
            self::$modules = $mods;
        }
        return self::$modules;
    }

    public static function find(?string $key): ?SpecialtyModule
    {
        return $key ? (self::all()[$key] ?? null) : null;
    }

    /** Module serving a Settings → Specialties name, if any. */
    public static function forSpecialtyName(string $name): ?SpecialtyModule
    {
        $needle = mb_strtolower(trim($name));
        foreach (self::all() as $m) {
            foreach ($m->specialties() as $s) {
                if (mb_strtolower($s) === $needle) return $m;
            }
        }
        return null;
    }

    /** @return array<string, SpecialtyModule> modules enabled for this user (doctors only). */
    /**
     * The paediatric assessment forms belong to the Pediatrics module (growth charts and
     * milestones). They are shown inside that module, never as a separate specialty panel or tab.
     */
    public const PEDIATRICS = 'paediatrics';

    public static function forUser(?User $user): array
    {
        if (!$user || !self::isDoctor($user)) return [];
        $keys = array_diff((array) ($user->specialty_modules ?? []), [self::PEDIATRICS]);
        if (self::hasPediatrics($user)) $keys[] = self::PEDIATRICS;
        return array_intersect_key(self::all(), array_flip($keys));
    }

    /** Modules shown as their own panel/tab (everything except Pediatrics, which has its own). */
    public static function standaloneForUser(?User $user): array
    {
        return array_diff_key(self::forUser($user), [self::PEDIATRICS => true]);
    }

    /** One switch: the Pediatrics module (older accounts may only have the specialty tick). */
    public static function hasPediatrics(?User $user): bool
    {
        return $user && ($user->pediatric_module_enabled || in_array(self::PEDIATRICS, (array) ($user->specialty_modules ?? []), true));
    }

    public static function userHasModule(?User $user, string $key): bool
    {
        return isset(self::forUser($user)[$key]);
    }

    public static function isDoctor(User $user): bool
    {
        return StaffProfile::on('tenant')->where('user_id', $user->id)->whereHas('doctor')->exists();
    }

    /** Who may read specialty records (clinical content). */
    public static function canView(?User $user): bool
    {
        return $user && $user->is_active
            && $user->hasPermission('patients.view')
            && ($user->hasPermission('patients.medical_history') || self::isDoctor($user));
    }
}
