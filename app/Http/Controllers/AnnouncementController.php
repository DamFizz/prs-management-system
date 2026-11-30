<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function index(Request $request): View
    {
        return view('announcements.index', [
            'announcements' => Announcement::with('author')->orderByDesc('is_pinned')->latest()->paginate(15),
            'canManage' => $request->user()->can('announcements.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:3000'],
            'is_pinned' => ['nullable', 'boolean'],
        ]);

        $announcement = Announcement::create($data + ['is_pinned' => $request->boolean('is_pinned'), 'created_by' => $request->user()->id]);
        AuditLog::record('announcement_posted', 'announcements', "Posted \"{$announcement->title}\"");

        return back()->with('success', 'Announcement posted.');
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        $announcement->delete();
        AuditLog::record('announcement_deleted', 'announcements', "Deleted \"{$announcement->title}\"");

        return back()->with('success', 'Announcement deleted.');
    }
}
