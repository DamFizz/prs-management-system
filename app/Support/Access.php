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
            'users.view' => 'See the member list',
            'users.manage' => 'Add, edit, approve and delete accounts',
            'roles.manage' => 'Change what each role can do',
        ],
        'Attendance' => [
            'attendance.punch' => 'Clock in and out (for facilitators)',
            'attendance.toggle' => 'Start and end the punch card',
            'attendance.monitor' => 'Watch live attendance and see records',
            'attendance.map' => 'See where clocked-in people are on the live map (and their selfies)',
            'attendance.incidents.review' => 'Confirm or dismiss ponteng alerts',
            'attendance.locations.manage' => 'Set the clock-in locations',
        ],
        'Program' => [
            'tentative.view' => 'See the tentative',
            'tentative.manage' => 'Edit the tentative',
            'announcements.manage' => 'Post announcements',
        ],
        'Payments' => [
            'payments.submit' => 'Pay for their own items',
            'payments.view' => 'See payments and receipts',
            'payments.verify' => 'Approve or reject payments',
            'payments.manage' => 'Set up payment categories, prices and QR',
            'payments.remind' => 'Remind the finance team to check waiting payments',
            'telegram.link' => 'Link their own Telegram / WhatsApp for alerts',
        ],
        'Reports & system' => [
            'reports.attendance' => 'Attendance reports',
            'reports.finance' => 'Money reports',
            'settings.manage' => 'Change settings and connect Billplz / Telegram',
            'audit.view' => 'See the activity log',
        ],
    ];

    /**
     * Permissions that can hurt the whole system if given to the wrong person. Only an admin
     * gets them by default; the role editor marks them with a warning.
     */
    public const DANGEROUS = ['roles.manage', 'settings.manage', 'users.manage'];

    /** Permissions that belong only to the people doing the activity, never to admins by default. */
    public const PARTICIPANT_ONLY = ['attendance.punch', 'payments.submit'];

    /** Extra permissions granted directly to the MT finance team. */
    public const FINANCE_TEAM = ['payments.view', 'payments.verify', 'payments.manage', 'telegram.link', 'reports.finance'];

    /**
     * @return array<string, list<string>>
     */
    public static function roleDefaults(): array
    {
        // Teachers can do almost everything an admin can, settings included. Only changing what
        // each role may do stays with the admin. Rank still stops anyone overriding a higher rank.
        $teacher = array_values(array_diff(self::allPermissions(), self::PARTICIPANT_ONLY, self::ADMIN_ONLY));

        // MT run the program day to day, without the system settings. They are students too, so
        // they can pay for program items (shirts etc.).
        $mt = [...array_values(array_diff($teacher, ['settings.manage', 'payments.remind', 'attendance.map'])), 'payments.submit'];

        return [
            self::ADMIN => array_values(array_diff(self::allPermissions(), self::PARTICIPANT_ONLY)),
            self::TEACHER => $teacher,
            self::MT => $mt,
            'bendahari' => $mt,
            'media' => $mt,
            self::FACILITATOR => ['attendance.punch', 'tentative.view', 'payments.submit', 'telegram.link'],
        ];
    }

    /** Only the admin decides what each role can do. */
    public const ADMIN_ONLY = ['roles.manage'];

    /**
     * Bumped whenever the defaults above grow, so existing roles receive the new permissions once
     * on the next deploy (additive only: nothing an admin switched off is switched back on later).
     */
    public const DEFAULTS_VERSION = 3;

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
