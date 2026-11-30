# PRS Management System

A web app for running a student organisation's programme: members, GPS attendance with ponteng (absence) detection, the event schedule, and fee/merchandise payments with online banking, DuitNow QR and receipt verification. Built for phones first and installable as an app (PWA).

**Stack:** Laravel 13 · PHP 8.4+ · Blade · Tailwind CSS 4 · Alpine.js · Vite · spatie/laravel-permission · PostgreSQL or SQLite

## Overview

| Area | What it covers |
|---|---|
| Members | Self-registration, approval, suspension, roles (Admin, Teacher, MT, Facilitator), password resets, permanent deletion |
| Roles & permissions | Every feature is a permission; roles get sensible defaults and the admin can change them per role or per person |
| Punch card | Clock in/out inside a geofence (a circle or a drawn hall outline), live attendance monitor, roll calls, ponteng alerts, attendance reports |
| Tentative | Programme schedule with a day-by-day timeline and Now/Next highlight |
| Payments | Payment categories with options (e.g. shirt type and size), online payment via ToyyibPay or Billplz, DuitNow QR, manual QR with receipt upload, verification, payment lists and collection totals |
| Notifications | Real-time in-app alerts, phone push notifications and Telegram |
| Settings | Outside services (payments, Telegram, email, push, scheduled checks) are connected from the Settings page, with keys stored encrypted |

## Design notes

- **Attendance:** GPS readings are judged with their accuracy in mind, absences add up over a session before an alert is raised, and silence from a sleeping phone is treated as lost signal, never as ponteng. Suspicious readings (impossible speed, frozen coordinates) are flagged for review.
- **Payments:** an online payment is only approved after the bill is re-read from the payment provider, never from a callback alone.
- **Privacy:** receipts and QR images are stored privately and only served to authorised users. Deleting something removes it and its files permanently.
- **Interface:** an iOS-style look with a floating bottom bar on phones and a light theme by default (dark theme available). Wide tables turn into cards on small screens, so pages never scroll sideways.
