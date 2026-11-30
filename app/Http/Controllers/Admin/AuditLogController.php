<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.audit-logs', [
            'logs' => AuditLog::with('user')
                ->when($request->query('module'), fn ($q, $m) => $q->where('module', $m))
                ->when($request->query('q'), fn ($q, $t) => $q->whereLike('description', "%{$t}%"))
                ->latest('created_at')->latest('id')
                ->paginate(40)
                ->withQueryString(),
            'modules' => AuditLog::query()->distinct()->orderBy('module')->pluck('module'),
        ]);
    }
}
