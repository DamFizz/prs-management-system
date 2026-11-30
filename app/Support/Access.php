<?php

namespace App\Support;

use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Single source of truth for roles, their rank and the permissions the system knows about.
 * Roles and per-role permissions are stored in the database (spatie/laravel-permission) and can be
 * changed by an admin at runtime; this class only provides the catalogue and the initial defaults.
 */
final class Access
{
    public const ADMIN = 'admin';

    public const TEACHER = 'teacher';

    public const MT = 'mt';

    public const FACILITATOR = 'facilitator';

    /** @var array<string, array{label: string, level: int}> */
    public const ROLES = [
        self::ADMIN => ['label' => 'Admin', 'level' => 100],
        self::TEACHER => ['label' => 'Teacher', 'level' => 80],
        self::MT => ['label' => 'Majlis Tertinggi', 'level' => 50],
        'bendahari' => ['label' => 'Bendahari', 'level' => 50],
        'media' => ['label' => 'Media', 'level' => 50],
        self::FACILITATOR => ['label' => 'Facilitator', 'level' => 10],
    ];

    /** @var array<string, array<string, string>> group => [permission => description] */
    public const PERMISSIONS = [
        'Members' => [
            'users.view' => 'View member information',
            'users.manage' => 'Create, edit, approve, suspend and deactivate accounts',
            'roles.manage' => 'Change role permissions',
        ],
        'Attendance' => [
            'attendance.punch' => 'Clock in / clock out (facilitators)',
            'attendance.toggle' => 'Activate and end the punch card',
            'attendance.monitor' => 'Monitor live attendance and view records',
            'attendance.incidents.review' => 'Confirm or dismiss attendance incidents',
            'attendance.locations.manage' => 'Set attendance locations and geofence',
        ],
        'Orientation' => [
            'tentative.view' => 'View the program tentative',
            'tentative.manage' => 'Create, edit, reorder and delete tentative activities',
            'announcements.manage' => 'Post and delete announcements',
        ],
        'Finance' => [
            'payments.submit' => 'Submit own payments',
            'payments.view' => 'View payment records and proofs',
            'payments.verify' => 'Approve or reject payments',
            'payments.manage' => 'Manage categories, amounts, QR codes and exports',
            'telegram.link' => 'Connect Telegram to receive their own notifications',
        ],
        'Reports & System' => [
            'reports.attendance' => 'Attendance and program reports',
            'reports.finance' => 'Financial reports and summaries',
            'settings.manage' => 'Manage system settings',
            'audit.view' => 'View audit logs',
        ],
    ];

    /** Permissions that belong only to the people doing the activity, never to admins by default. */
    public const PARTICIPANT_ONLY = ['attendance.punch', 'payments.submit'];

    /** Extra permissions granted directly to the MT finance team (Afrina, Adam, Nizarif). */
    public const FINANCE_TEAM = ['payments.view', 'payments.verify', 'payments.manage', 'telegram.link', 'reports.finance'];

    /**
     * @return array<string, list<string>>
     */
    public static function roleDefaults(): array
    {
        // Teachers and MT lead the program, so they get everything except the two system screens
        // (role permissions and system settings). Rank still stops MT from overriding a teacher.
        $leaders = array_values(array_diff(self::allPermissions(), self::PARTICIPANT_ONLY, self::ADMIN_ONLY));

        // MT members are students too, so they can pay for program items (shirts etc.).
        $mt = [...$leaders, 'payments.submit'];

        return [
            self::ADMIN => array_values(array_diff(self::allPermissions(), self::PARTICIPANT_ONLY)),
            self::TEACHER => $leaders,
            self::MT => $mt,
            'bendahari' => $mt,
            'media' => $mt,
            self::FACILITATOR => ['attendance.punch', 'tentative.view', 'payments.submit', 'telegram.link'],
        ];
    }

    /** Only the admin manages the system itself. */
    public const ADMIN_ONLY = ['roles.manage', 'settings.manage'];

    /**
     * Bumped whenever the defaults above grow, so existing roles receive the new permissions once
     * on the next deploy (additive only: nothing an admin switched off is switched back on later).
     */
    public const DEFAULTS_VERSION = 2;

    /**
     * @return list<string>
     */
    public static function allPermissions(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::PERMISSIONS)));
    }

    /** Built-in roles that cannot be deleted. */
    public const CORE = [self::ADMIN, self::TEACHER, self::MT, self::FACILITATOR];

    /** @var array<string, array{label: string, level: int}>|null */
    private static ?array $cache = null;

    /**
     * All roles (built-in and admin-created) with their label and rank, highest rank first.
     *
     * @return array<string, array{label: string, level: int}>
     */
    public static function roles(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        try {
            $roles = Role::query()->orderByDesc('level')->orderBy('name')->get(['name', 'label', 'level'])
                ->mapWithKeys(fn ($r) => [$r->name => [
                    'label' => $r->label ?: (self::ROLES[$r->name]['label'] ?? ucfirst($r->name)),
                    'level' => (int) ($r->level ?: (self::ROLES[$r->name]['level'] ?? 10)),
                ]])->all();
        } catch (\Throwable) {
            $roles = [];
        }

        return self::$cache = $roles ?: self::ROLES;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    public static function roleLabel(?string $role): string
    {
        return self::roles()[$role]['label'] ?? 'No role';
    }

    public static function level(?User $user): int
    {
        if (! $user) {
            return 0;
        }

        return max([0, ...$user->getRoleNames()->map(fn (string $role) => self::roles()[$role]['level'] ?? 0)->all()]);
    }
}
