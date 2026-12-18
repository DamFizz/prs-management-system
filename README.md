# PRS Management System

A web app for running a student organisation's programme: members, GPS attendance with ponteng (absence) detection, the event schedule, and fee/merchandise payments with online banking, DuitNow QR and receipt verification. Built for phones first and installable as an app (PWA).

**Stack:** Laravel 13 · PHP 8.4+ · Blade · Tailwind CSS 4 · Alpine.js · Vite · spatie/laravel-permission · PostgreSQL or SQLite

## Overview

| Area | What it covers |
|---|---|
| Members | Self-registration, approval, suspension, roles (Admin, Teacher, MT, Facilitator), password resets, permanent deletion |
| Roles & permissions | Every feature is a permission; roles get sensible defaults and the admin can change them per role or per person |
| Punch card | Clock in/out inside a geofence (a circle or a drawn hall outline) with a selfie, live attendance monitor and live map for teachers, roll calls, ponteng alerts, attendance reports; nobody is tracked before clock-in or after clock-out |
| Tentative | Programme schedule with a day-by-day timeline and Now/Next highlight |
| Payments | Payment categories with options (e.g. shirt type and size), online payment via ToyyibPay or Billplz, DuitNow QR, manual QR with receipt upload, verification, payment lists and collection totals; admins and teachers can remind the reviewers about waiting payments |
| Notifications | Real-time in-app alerts, phone push notifications, Telegram and WhatsApp (free, through CallMeBot); one-tap WhatsApp reminders and announcement sharing |
| Settings | Outside services (payments, Telegram, email, push, scheduled checks) are connected from the Settings page, with keys stored encrypted |
| Maintenance | Close one part of the system (or all of it) with an expected-back time and what to do meanwhile; admins still get in, and bank callbacks and sign-in never close |

## Design notes

- **Attendance:** GPS readings are judged with their accuracy in mind, absences add up over a session before an alert is raised, and silence from a sleeping phone is treated as lost signal, never as ponteng. Suspicious readings (impossible speed, frozen coordinates) are flagged for review.
- **Payments:** an online payment is only approved after the bill is re-read from the payment provider, never from a callback alone.
- **Privacy:** receipts and QR images are stored privately and only served to authorised users. Deleting something removes it and its files permanently.
- **Interface:** its own look built on the PRS crest: Figtree type, a violet-to-magenta palette, a floating bottom bar on phones, smooth page transitions and a light theme by default (dark theme available). Wide tables turn into cards on small screens, so pages never scroll sideways, and slow phones get a lighter mode automatically.
- **Offline:** with no internet, people see a friendly offline page that reopens by itself when they're back online; real pages are never cached.
- **Free hosting friendly:** the database is left to sleep when nobody is using the system, and the site still starts if the database is unreachable.
