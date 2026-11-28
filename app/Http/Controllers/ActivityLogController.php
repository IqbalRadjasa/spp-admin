<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    public function index()
    {
        $activityLogs = ActivityLog::select('user_id', 'action', 'created_at')
            ->with([
                'user' => function ($q) {
                    $q->select(['id', 'name']);
                }
            ])
            ->latest()
            ->paginate(5)
            ->withQueryString();

        return view('activity-logs', compact('activityLogs'));
    }
}
