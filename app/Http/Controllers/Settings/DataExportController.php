<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Jobs\ExportMemberData;
use App\Members\DataExportStatus;
use App\Models\DataExport;
use App\Models\Member;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataExportController extends Controller
{
    /**
     * Start an export, or keep waiting for the one already under way.
     */
    public function store(Request $request): RedirectResponse
    {
        /** @var Member $member */
        $member = $request->user();

        $pending = DataExport::query()->where('member_id', $member->id)->where('status', DataExportStatus::Pending)->exists();

        if (! $pending) {
            $export = new DataExport;
            $export->member_id = $member->id;
            $export->status = DataExportStatus::Pending;
            $export->save();

            ExportMemberData::dispatch($export->id);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('members.export.started')]);

        return back();
    }

    /**
     * The file, through a short-lived signed link, and only for its Member.
     */
    public function show(Request $request, DataExport $export): StreamedResponse
    {
        abort_unless($export->member_id === $request->user()?->getAuthIdentifier(), 404);
        abort_unless($export->status === DataExportStatus::Ready && $export->path !== null, 404);

        /** @var Member $member */
        $member = $request->user();
        $name = 'chat-export-'.$member->username.'-'.$export->completed_at?->format('Y-m-d').'.json';

        return Storage::disk(DataExport::DISK)->download($export->path, $name, ['Content-Type' => 'application/json']);
    }
}
