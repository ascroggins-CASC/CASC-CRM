<?php
declare(strict_types=1);
namespace App\Modules\Users;
require_once __DIR__ . '/StaffUsers.php';

/** Keeps fictional fixtures separate from persistent authenticated accounts. */
final class UserDirectory
{
    public static function real(): bool { return StaffUsers::enabled(); }
    public static function seed(): void { if (self::real()) { StaffUsers::all(); } else { DemoUsers::seed(); } }
    public static function all(): array { return self::real() ? StaffUsers::all() : DemoUsers::all(); }
    public static function get(string $id): ?array { return self::real() ? StaffUsers::get($id) : DemoUsers::get($id); }
    public static function save(string $id, array $input, int $revision): string { return self::real() ? StaffUsers::save($id, $input, $revision) : DemoUsers::save($id, $input, $revision); }
    public static function setActive(string $id, bool $active, int $revision): void { if (self::real()) { StaffUsers::setActive($id, $active, $revision); } else { DemoUsers::setActive($id, $active, $revision); } }
}
