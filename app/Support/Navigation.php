<?php

namespace App\Support;

use App\Models\AttendanceSession;
use App\Models\User;

/**
 * The sidebar for a user, built from permissions (not role names) so a permission granted to
 * one person — e.g. finance access for an MT member — shows up automatically.
 */
final class Navigation
{
    /**
     * The punch card only appears while a session has been activated; otherwise it's hidden.
     */
    private static function punchCardActive(User $user): bool
    {
        $session = AttendanceSession::current();

        return $session !== null && $session->isOnDuty($user);
    }

    /**
     * @return array<string, list<array{label: string, route: string, active: string, icon: string, badge?: string}>>
     */
    public static function for(User $user): array
    {
        $groups = [];

        $main = [['label' => 'Dashboard', 'route' => 'dashboard', 'active' => 'dashboard', 'icon' => 'home']];

        if ($user->can('attendance.punch') && self::punchCardActive($user)) {
            $main[] = ['label' => 'Punch Card', 'route' => 'attendance.index', 'active' => 'attendance.index', 'icon' => 'fingerprint'];
        }

        if ($user->can('tentative.view') || $user->can('tentative.manage')) {
            $main[] = ['label' => 'Tentative', 'route' => 'tentative.index', 'active' => 'tentative.*', 'icon' => 'calendar'];
        }

        if ($user->can('payments.submit')) {
            $main[] = ['label' => 'Payments', 'route' => 'payments.index', 'active' => 'payments.*', 'icon' => 'wallet'];
        }

        $main[] = ['label' => 'Announcements', 'route' => 'announcements.index', 'active' => 'announcements.*', 'icon' => 'megaphone'];

        if ($user->can('telegram.link')) {
            $main[] = ['label' => 'Telegram', 'route' => 'telegram.show', 'active' => 'telegram.*', 'icon' => 'send'];
            $main[] = ['label' => 'WhatsApp', 'route' => 'whatsapp.show', 'active' => 'whatsapp.*', 'icon' => 'chat'];
        }
        $groups[''] = $main;

        $attendance = [];
        if ($user->can('attendance.monitor')) {
            $attendance[] = ['label' => 'Attendance Live Monitor', 'route' => 'attendance.monitor', 'active' => 'attendance.monitor', 'icon' => 'radar'];
            $attendance[] = ['label' => 'Ponteng Alerts', 'route' => 'attendance.incidents.index', 'active' => 'attendance.incidents.*', 'icon' => 'alert', 'badge' => 'incidents'];
            $attendance[] = ['label' => 'Sessions & Records', 'route' => 'attendance.sessions.index', 'active' => 'attendance.sessions.*|attendance.records.*', 'icon' => 'list'];
        }
        if ($user->can('attendance.locations.manage')) {
            $attendance[] = ['label' => 'Locations', 'route' => 'attendance.locations.index', 'active' => 'attendance.locations.*', 'icon' => 'pin'];
        }
        if ($attendance) {
            $groups['Attendance'] = $attendance;
        }

        $finance = [];
        if ($user->can('payments.view')) {
            $finance[] = ['label' => 'Payment Verification', 'route' => 'finance.index', 'active' => 'finance.index|finance.submissions.*', 'icon' => 'check', 'badge' => 'payments'];
        }
        if ($user->can('payments.manage')) {
            $finance[] = ['label' => 'Payment Categories', 'route' => 'finance.categories.index', 'active' => 'finance.categories.*', 'icon' => 'tag'];
        }
        if ($finance) {
            $groups['Finance'] = $finance;
        }

        $manage = [];
        if ($user->can('users.view') || $user->can('users.manage')) {
            $manage[] = ['label' => 'Members', 'route' => 'members.index', 'active' => 'members.*', 'icon' => 'users'];
        }
        if ($user->can('reports.attendance') || $user->can('reports.finance')) {
            $manage[] = ['label' => 'Reports', 'route' => 'reports.index', 'active' => 'reports.*', 'icon' => 'chart'];
        }
        if ($user->can('roles.manage')) {
            $manage[] = ['label' => 'Roles & Permissions', 'route' => 'admin.roles.index', 'active' => 'admin.roles.*', 'icon' => 'shield'];
        }
        if ($user->can('settings.manage')) {
            $manage[] = ['label' => 'Settings', 'route' => 'admin.settings.index', 'active' => 'admin.settings.*', 'icon' => 'settings'];
        }
        if ($user->can('audit.view')) {
            $manage[] = ['label' => 'Audit Log', 'route' => 'admin.audit-logs.index', 'active' => 'admin.audit-logs.*', 'icon' => 'history'];
        }
        if ($manage) {
            $groups['Management'] = $manage;
        }

        return $groups;
    }

    /**
     * Up to four primary destinations for the phone's bottom bar.
     *
     * @return list<array{label: string, route: string, active: string, icon: string}>
     */
    public static function mobileBar(User $user): array
    {
        $items = [['label' => 'Home', 'route' => 'dashboard', 'active' => 'dashboard', 'icon' => 'home']];

        if ($user->can('attendance.punch') && self::punchCardActive($user)) {
            $items[] = ['label' => 'Punch', 'route' => 'attendance.index', 'active' => 'attendance.index', 'icon' => 'fingerprint'];
        } elseif ($user->can('attendance.monitor')) {
            $items[] = ['label' => 'Monitor', 'route' => 'attendance.monitor', 'active' => 'attendance.monitor', 'icon' => 'radar'];
        }

        if ($user->can('tentative.view') || $user->can('tentative.manage')) {
            $items[] = ['label' => 'Tentative', 'route' => 'tentative.index', 'active' => 'tentative.*', 'icon' => 'calendar'];
        }

        if ($user->can('payments.submit')) {
            $items[] = ['label' => 'Pay', 'route' => 'payments.index', 'active' => 'payments.*', 'icon' => 'wallet'];
        } elseif ($user->can('payments.view')) {
            $items[] = ['label' => 'Finance', 'route' => 'finance.index', 'active' => 'finance.*', 'icon' => 'check'];
        }

        return array_slice($items, 0, 4);
    }
}
